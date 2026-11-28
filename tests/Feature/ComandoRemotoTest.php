<?php

namespace UrbanoDev\SocratesClient\Tests\Feature;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use UrbanoDev\SocratesClient\AssinaturaDoSocrates;
use UrbanoDev\SocratesClient\Contratos\TratadorDeComandos;
use UrbanoDev\SocratesClient\Tests\TestCase;

class TratadorDeTeste implements TratadorDeComandos
{
    public function tratar(string $comando, array $payload): array|JsonResponse|null
    {
        return match ($comando) {
            'eco' => ['eco' => $payload['texto'] ?? null, 'contexto' => app()->bound('contexto_central')],
            'trava' => response()->json(['status' => 'error', 'message' => 'recusado'], 422),
            default => null,
        };
    }
}

class GanchoDeTeste
{
    public function __invoke(Request $request): void
    {
        app()->instance('contexto_central', true);
    }
}

class ComandoRemotoTest extends TestCase
{
    private function enviar(array $corpo, ?int $ts = null, ?string $nonce = null, string $segredo = 'segredo-de-teste')
    {
        $json = json_encode($corpo);
        $ts ??= time();
        $nonce ??= (string) Str::uuid();

        return $this->call('POST', '/webhooks/socrates/remote-command', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SOCRATES_TIMESTAMP' => (string) $ts,
            'HTTP_X_SOCRATES_NONCE' => $nonce,
            'HTTP_X_SOCRATES_SIGNATURE_V2' => AssinaturaDoSocrates::assinar($json, $ts, $nonce, $segredo),
        ], $json);
    }

    public function test_health_check_responde_sem_tratador(): void
    {
        config(['socrates-client.app' => 'synapse', 'app.version' => '1.2']);

        $this->enviar(['command_type' => 'health_check'])
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'app' => 'synapse', 'version' => '1.2']);
    }

    public function test_comando_vai_ao_tratador_depois_do_gancho(): void
    {
        config([
            'socrates-client.tratador' => TratadorDeTeste::class,
            'socrates-client.antes_do_comando' => GanchoDeTeste::class,
        ]);

        $this->enviar(['command_type' => 'eco', 'payload' => ['texto' => 'oi']])
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'eco' => 'oi', 'contexto' => true]);
    }

    public function test_comando_desconhecido_e_422(): void
    {
        config(['socrates-client.tratador' => TratadorDeTeste::class]);

        $this->enviar(['command_type' => 'apagar_tudo'])
            ->assertStatus(422)
            ->assertJson(['status' => 'error', 'message' => 'command_type desconhecido: apagar_tudo']);
    }

    public function test_sem_tratador_so_o_health_check_existe(): void
    {
        $this->enviar(['command_type' => 'list_users'])->assertStatus(422);
    }

    public function test_resposta_propria_do_tratador_passa_como_esta(): void
    {
        config(['socrates-client.tratador' => TratadorDeTeste::class]);

        $this->enviar(['command_type' => 'trava'])->assertStatus(422)->assertJson(['message' => 'recusado']);
    }

    public function test_assinatura_errada_e_401_e_nao_chega_ao_gancho(): void
    {
        config(['socrates-client.antes_do_comando' => GanchoDeTeste::class]);

        $this->enviar(['command_type' => 'health_check'], segredo: 'outro')->assertStatus(401);
        $this->assertFalse(app()->bound('contexto_central'));
    }

    public function test_assinatura_vencida_e_401(): void
    {
        $this->enviar(['command_type' => 'health_check'], ts: time() - 301)->assertStatus(401);
    }

    public function test_numero_unico_repetido_e_401(): void
    {
        $nonce = (string) Str::uuid();

        $this->enviar(['command_type' => 'health_check'], nonce: $nonce)->assertOk();
        $this->enviar(['command_type' => 'health_check'], nonce: $nonce)->assertStatus(401);
    }

    public function test_sem_segredo_configurado_recusa_tudo(): void
    {
        config(['services.socrates.webhook_secret' => null]);

        $this->enviar(['command_type' => 'health_check'])->assertStatus(401);
    }

    public function test_sem_cabecalhos_e_401(): void
    {
        $this->postJson('/webhooks/socrates/remote-command', ['command_type' => 'health_check'])->assertStatus(401);
    }
}
