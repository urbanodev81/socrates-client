<?php

namespace UrbanoDev\SocratesClient\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use UrbanoDev\SocratesClient\Http\Middleware\RegistrarPresenca;
use UrbanoDev\SocratesClient\Jobs\PingPresencaJob;
use UrbanoDev\SocratesClient\Tests\TestCase;

class PresencaTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        Route::get('/painel', fn () => 'ok')->middleware(RegistrarPresenca::class);
    }

    public function test_um_ping_por_minuto_por_usuario(): void
    {
        // Bus::fake, e não contar HTTP: no teste os callbacks de "depois da
        // resposta" se acumulam no app e a 2ª requisição roda os da 1ª.
        $this->ligarSocrates();
        Bus::fake();
        $user = new GenericUser(['id' => 7, 'email' => 'pessoa@example.test', 'name' => 'Pessoa']);

        $this->actingAs($user)->get('/painel')->assertOk();
        $this->actingAs($user)->get('/painel')->assertOk();

        Bus::assertDispatchedTimes(PingPresencaJob::class, 1);
    }

    public function test_o_job_pinga_o_socrates(): void
    {
        $this->ligarSocrates();
        Http::fake(['socrates.test/*' => Http::response([], 200)]);

        PingPresencaJob::dispatchSync('pessoa@example.test', 'Pessoa', 'painel');

        Http::assertSent(fn (Request $r) => $r->url() === 'http://socrates.test/api/presence/ping'
            && $r->hasHeader('Authorization', 'Bearer token-de-teste')
            && $r['user_identifier'] === 'pessoa@example.test'
            && $r['page_url'] === 'painel');
    }

    public function test_sem_usuario_ou_desligado_nao_pinga(): void
    {
        Http::fake();

        $this->get('/painel')->assertOk();
        $this->actingAs(new GenericUser(['id' => 1, 'email' => 'a@example.test', 'name' => 'A']))->get('/painel')->assertOk();

        Http::assertNothingSent();
    }
}
