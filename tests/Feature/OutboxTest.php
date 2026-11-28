<?php

namespace UrbanoDev\SocratesClient\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use UrbanoDev\SocratesClient\Models\SocratesOutbox;
use UrbanoDev\SocratesClient\OutboxDoSocrates;
use UrbanoDev\SocratesClient\Tests\TestCase;

class OutboxTest extends TestCase
{
    public function test_desligado_em_testes_nao_grava_nem_envia(): void
    {
        config([
            'services.synapse.base_url' => 'http://socrates.test',
            'services.synapse.project_token' => 'token-de-teste',
        ]);
        Http::fake();

        $this->assertNull(app(OutboxDoSocrates::class)->relatarEvento('suporte.chamado_aberto', ['titulo' => 'x']));
        $this->assertSame(0, SocratesOutbox::count());
        Http::assertNothingSent();
    }

    public function test_calar_em_testes_pode_ser_desligado(): void
    {
        config([
            'socrates-client.calar_em_testes' => false,
            'services.synapse.base_url' => 'http://socrates.test',
            'services.synapse.project_token' => 'token-de-teste',
        ]);
        Http::fake(['socrates.test/*' => Http::response(['ok' => true], 201)]);

        app(OutboxDoSocrates::class)->registrar(OutboxDoSocrates::LOGIN_REPORTADO, ['user_identifier' => 'a']);
        app(OutboxDoSocrates::class)->entregarPendentes();

        Http::assertSentCount(1);
    }

    public function test_evento_vai_para_api_eventos_com_chave_e_sai_da_outbox(): void
    {
        $this->ligarSocrates();
        Http::fake(['socrates.test/*' => Http::response(['ok' => true], 201)]);

        app(OutboxDoSocrates::class)->relatarEvento('suporte.chamado_aberto', [
            'titulo' => 'Não consigo emitir boleto',
            'inquilino' => 'clinica-x',
            'severidade' => 'urgente',
            'painel_url' => 'https://socrates.test/suporte',
            'resumo' => null,
        ]);

        // O job vai depois da resposta; aqui roda na mão.
        app(OutboxDoSocrates::class)->entregarPendentes();

        Http::assertSent(fn (Request $r) => $r->url() === 'http://socrates.test/api/eventos'
            && $r->hasHeader('Authorization', 'Bearer token-de-teste')
            && Str::isUuid($r->header('Idempotency-Key')[0])
            && $r['chave'] === 'suporte.chamado_aberto'
            && $r['origem'] === 'cliente'
            && $r['severidade'] === 'urgente'
            && $r['inquilino'] === 'clinica-x'
            && ! array_key_exists('resumo', $r->data())
            && filled($r['ocorreu_em']));

        $this->assertSame(0, SocratesOutbox::count());
    }

    public function test_titulo_longo_e_cortado_no_limite_do_socrates(): void
    {
        $this->ligarSocrates();

        $linha = app(OutboxDoSocrates::class)->registrar(OutboxDoSocrates::EVENTO_RELATADO, ['x' => 1]);
        $this->assertNotNull($linha);

        $linha = app(OutboxDoSocrates::class)->relatarEvento('suporte.chamado_aberto', ['titulo' => str_repeat('a', 300)]);
        $this->assertSame(120, mb_strlen($linha->payload['titulo']));
    }

    public function test_socrates_fora_do_ar_adia_e_guarda_o_erro(): void
    {
        $this->ligarSocrates();
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        app(OutboxDoSocrates::class)->registrar(OutboxDoSocrates::BACKUP_RELATADO, ['status' => 'sucesso']);
        $r = app(OutboxDoSocrates::class)->entregarPendentes();

        $this->assertSame(['entregues' => 0, 'adiadas' => 1, 'descartadas' => 0], $r);
        $linha = SocratesOutbox::sole();
        $this->assertSame(1, $linha->tentativas);
        $this->assertStringContainsString('Connection refused', $linha->ultimo_erro);
        $this->assertTrue($linha->proxima_tentativa_em->isFuture());
    }

    public function test_422_descarta_sem_tentar_de_novo(): void
    {
        $this->ligarSocrates();
        Http::fake(['socrates.test/*' => Http::response(['message' => 'ruim'], 422)]);

        app(OutboxDoSocrates::class)->registrar(OutboxDoSocrates::LOGIN_REPORTADO, ['x' => 1]);
        $r = app(OutboxDoSocrates::class)->entregarPendentes();

        $this->assertSame(1, $r['descartadas']);
        $this->assertNotNull(SocratesOutbox::sole()->descartado_em);
    }

    public function test_tipo_desconhecido_e_recusado(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(OutboxDoSocrates::class)->registrar('qualquer.coisa', []);
    }

    public function test_comando_do_agendador_e_do_backup_existem(): void
    {
        $this->ligarSocrates();
        Http::fake(['socrates.test/*' => Http::response(['ok' => true], 201)]);

        $this->artisan('backup:reportar', ['--status' => 'falha', '--mensagem' => 'falhou'])
            ->expectsOutputToContain('Backup relatado ao Sócrates (falha)')
            ->assertSuccessful();

        $this->artisan('socrates:entregar-outbox')->assertSuccessful();
    }

    public function test_job_com_nome_antigo_ainda_abre(): void
    {
        $this->assertTrue(class_exists('App\\Jobs\\Synapse\\EntregarOutboxDoSocratesJob'));
        $job = unserialize(serialize(new \UrbanoDev\SocratesClient\Jobs\EntregarOutboxDoSocratesJob));
        $this->assertInstanceOf('App\\Jobs\\Synapse\\EntregarOutboxDoSocratesJob', $job);
    }
}
