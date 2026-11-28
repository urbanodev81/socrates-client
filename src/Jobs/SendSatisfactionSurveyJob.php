<?php

namespace UrbanoDev\SocratesClient\Jobs;

use UrbanoDev\SocratesClient\ClienteDoSocrates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Mesmo desenho do SendScreenFeedbackJob: assíncrono, retry com backoff
 * pra 429/5xx, e o 422 morre logado no client sem retry.
 */
class SendSatisfactionSurveyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120];

    /** @param array<string, mixed> $dados */
    public function __construct(public array $dados) {}

    public function handle(ClienteDoSocrates $client): void
    {
        $client->sendSatisfactionSurvey($this->dados);
    }
}
