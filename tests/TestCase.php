<?php

namespace UrbanoDev\SocratesClient\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;
use UrbanoDev\SocratesClient\Http\Controllers\ComandoRemotoController;
use UrbanoDev\SocratesClient\SocratesClientServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [SocratesClientServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('services.socrates.webhook_secret', 'segredo-de-teste');
    }

    protected function defineDatabaseMigrations(): void
    {
        // A tabela é do sistema, não do pacote: aqui só a réplica de teste.
        Schema::create('socrates_outbox', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('tipo', 60);
            $table->json('payload');
            $table->timestamp('ocorreu_em');
            $table->unsignedSmallInteger('tentativas')->default(0);
            $table->timestamp('proxima_tentativa_em');
            $table->text('ultimo_erro')->nullable();
            $table->timestamp('descartado_em')->nullable();
            $table->timestamps();
        });
    }

    protected function defineRoutes($router): void
    {
        Route::post('/webhooks/socrates/remote-command', ComandoRemotoController::class);
    }

    /** Liga a integração como num ambiente real. */
    protected function ligarSocrates(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        config([
            'services.synapse.base_url' => 'http://socrates.test',
            'services.synapse.project_token' => 'token-de-teste',
        ]);
    }
}
