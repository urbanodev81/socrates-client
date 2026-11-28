<?php

namespace UrbanoDev\SocratesClient;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Confere a assinatura v2 de um comando remoto do Sócrates (20/11/2026).
 *
 * A v1 assinava só o corpo: um comando capturado podia ser reenviado para
 * sempre. A v2 amarra ao corpo uma data e um número único:
 *
 *   X-Socrates-Timestamp    unix, em segundos
 *   X-Socrates-Nonce        UUID
 *   X-Socrates-Signature-V2 hash_hmac('sha256', "v2.{ts}.{nonce}.{corpo}", segredo)
 *
 * Vale por 300 s e o número único só passa uma vez. A v1 NÃO é mais aceita:
 * aceitar as duas deixaria a repetição aberta. Emissor:
 * `RemoteCommandDispatcher` do Sócrates.
 *
 * Era arquivo IGUAL em USI, SSB, Synapse e Movana; desde 28/11/2026 mora no
 * pacote `urbanodev/socrates-client` (pendência 272).
 */
final class AssinaturaDoSocrates
{
    public const JANELA_SEGUNDOS = 300;

    public static function conferir(Request $request, ?string $segredo): bool
    {
        $ts = (string) $request->header('X-Socrates-Timestamp', '');
        $nonce = (string) $request->header('X-Socrates-Nonce', '');
        $assinatura = (string) $request->header('X-Socrates-Signature-V2', '');

        if (! $segredo || $assinatura === '' || ! ctype_digit($ts) || ! Str::isUuid($nonce)) {
            return false;
        }

        if (abs(time() - (int) $ts) > self::JANELA_SEGUNDOS) {
            return false;
        }

        if (! hash_equals(self::assinar($request->getContent(), (int) $ts, $nonce, $segredo), $assinatura)) {
            return false;
        }

        // Por último: só assinatura válida gasta o número único (senão
        // qualquer um queimaria nonces à vontade). O registro dura o dobro da
        // janela, então um nonce não volta enquanto o ts ainda vale.
        return Cache::add('socrates:nonce:'.$nonce, true, self::JANELA_SEGUNDOS * 2);
    }

    public static function assinar(string $corpo, int $timestamp, string $nonce, string $segredo): string
    {
        return hash_hmac('sha256', "v2.{$timestamp}.{$nonce}.{$corpo}", $segredo);
    }
}
