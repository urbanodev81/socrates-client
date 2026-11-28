<?php

namespace UrbanoDev\SocratesClient\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use UrbanoDev\SocratesClient\ClienteDoSocrates;

/**
 * Assíncrono de propósito -- o ping pro Sócrates não pode adicionar latência
 * à request do usuário nem derrubá-la se o Sócrates estiver fora do ar.
 * Era `App\Jobs\Synapse\PingSynapsePresenceJob` nos satélites.
 */
class PingPresencaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(
        public string $userIdentifier,
        public string $userName,
        public ?string $pageUrl,
    ) {}

    public function handle(ClienteDoSocrates $client): void
    {
        $client->ping($this->userIdentifier, $this->userName, $this->pageUrl);
    }
}
