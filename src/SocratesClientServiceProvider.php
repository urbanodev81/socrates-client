<?php

namespace UrbanoDev\SocratesClient;

use Illuminate\Support\ServiceProvider;
use UrbanoDev\SocratesClient\Console\EntregarOutboxDoSocrates;
use UrbanoDev\SocratesClient\Console\ReportarBackup;

class SocratesClientServiceProvider extends ServiceProvider
{
    /**
     * Nomes que as cópias tinham nos satélites (até 28/11/2026). Um job já
     * serializado na fila com o nome velho continua abrindo. Sai na 0.2.
     */
    public const NOMES_ANTIGOS = [
        'App\\Jobs\\Synapse\\EntregarOutboxDoSocratesJob' => Jobs\EntregarOutboxDoSocratesJob::class,
        'App\\Jobs\\Synapse\\SendScreenFeedbackJob' => Jobs\SendScreenFeedbackJob::class,
        'App\\Jobs\\Synapse\\SendSatisfactionSurveyJob' => Jobs\SendSatisfactionSurveyJob::class,
        'App\\Jobs\\Synapse\\PingSynapsePresenceJob' => Jobs\PingPresencaJob::class,
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/socrates-client.php', 'socrates-client');

        // Lazy: só cria o apelido quando alguém pede o nome velho, e só se o
        // sistema não tiver mais a classe própria com esse nome.
        spl_autoload_register(static function (string $classe): void {
            if (isset(self::NOMES_ANTIGOS[$classe])) {
                class_alias(self::NOMES_ANTIGOS[$classe], $classe);
            }
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/socrates-client.php' => config_path('socrates-client.php'),
        ], 'socrates-client-config');

        if ($this->app->runningInConsole()) {
            $this->commands([EntregarOutboxDoSocrates::class, ReportarBackup::class]);
        }
    }
}
