<?php

namespace UrbanoDev\SocratesClient\Contratos;

use Illuminate\Http\JsonResponse;

/**
 * O que cada sistema responde a um comando remoto do Sócrates.
 *
 * O pacote confere a assinatura, roda o gancho `antes_do_comando`, responde o
 * `health_check` e chama `tratar()` com o resto. Os handlers (bloquear,
 * listar usuários, chamados...) ficam no sistema porque leem os models e a
 * tenancy de cada um.
 *
 * Devolva:
 *  - array        → resposta `{status: ok} + array`
 *  - JsonResponse → vai como está (as travas de wipe devolvem 422 próprio)
 *  - null         → comando desconhecido: 422
 */
interface TratadorDeComandos
{
    /** @param  array<string, mixed>  $payload */
    public function tratar(string $comando, array $payload): array|JsonResponse|null;
}
