<?php

namespace UrbanoDev\SocratesClient\Jobs;

use UrbanoDev\SocratesClient\ClienteDoSocrates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Assíncrono e com retry/backoff de propósito (contrato do handoff de
 * feedback do Sócrates): 429/5xx tentam de novo; depois de 3 tentativas o
 * feedback é perdido — aceitável, erro na cara do usuário não é. 422 não
 * chega aqui (o client loga e desiste sem lançar).
 */
class SendScreenFeedbackJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120];

    /** @param array<string, mixed> $dados */
    public function __construct(public array $dados) {}

    public function handle(ClienteDoSocrates $client): void
    {
        $client->sendScreenFeedback($this->dados);
    }
}
