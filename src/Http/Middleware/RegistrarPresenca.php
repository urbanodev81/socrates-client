<?php

namespace UrbanoDev\SocratesClient\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use UrbanoDev\SocratesClient\ClienteDoSocrates;
use UrbanoDev\SocratesClient\Jobs\PingPresencaJob;

/**
 * Empurra presença pro Sócrates a cada request autenticada, com throttle de
 * 60 s por usuário (um job por minuto, não um por request). No-op quando a
 * integração está desligada. Era `App\Http\Middleware\TrackSynapsePresence`.
 */
class RegistrarPresenca
{
    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly ClienteDoSocrates $client,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $this->client->isConfigured()) {
            // A chave é a mesma das cópias antigas: a troca não zera o throttle.
            $key = "synapse-presence-ping:{$user->id}";

            if ($this->limiter->attempt($key, 1, function () {}, 60)) {
                // afterResponse (não fila): roda no mesmo processo DEPOIS da
                // resposta -- sem latência e sem depender de worker (no Sail
                // local o job ficava preso na fila `database` para sempre).
                PingPresencaJob::dispatchAfterResponse($user->email, $user->name, $request->path());
            }
        }

        return $next($request);
    }
}
