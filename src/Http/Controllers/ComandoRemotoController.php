<?php

namespace UrbanoDev\SocratesClient\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use UrbanoDev\SocratesClient\AssinaturaDoSocrates;
use UrbanoDev\SocratesClient\Contratos\TratadorDeComandos;

/**
 * `POST /webhooks/socrates/remote-command` — a porta do Admin do Sócrates.
 *
 * Contrato (igual em todos os sistemas): assinatura v2 (ver
 * `AssinaturaDoSocrates`), corpo `{command_type, payload}`, resposta
 * `{status: ok} + resultado`, ou 422 para comando desconhecido. A rota fica
 * no sistema (ela mora em routes/webhooks.php, fora do CSRF e da tenancy);
 * este controller é o que ela chama.
 */
class ComandoRemotoController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        if (! AssinaturaDoSocrates::conferir($request, config('services.socrates.webhook_secret'))) {
            abort(401, 'Comando remoto não autenticado.');
        }

        // Só depois da assinatura: o SSB e o Synapse abrem aqui o contexto
        // central da tenancy. Antes desta linha nenhuma consulta enxerga nada.
        if ($antes = config('socrates-client.antes_do_comando')) {
            app($antes)($request);
        }

        $comando = (string) $request->input('command_type');
        $payload = $request->input('payload', []);
        $payload = is_array($payload) ? $payload : [];

        $resultado = $comando === 'health_check'
            ? $this->saude()
            : $this->tratador()?->tratar($comando, $payload);

        if ($resultado === null) {
            return response()->json(['status' => 'error', 'message' => "command_type desconhecido: {$comando}"], 422);
        }

        if ($resultado instanceof JsonResponse) {
            return $resultado;
        }

        return response()->json(['status' => 'ok'] + $resultado);
    }

    /** @return array<string, string> */
    private function saude(): array
    {
        return [
            'status' => 'ok',
            'app' => (string) (config('socrates-client.app') ?? Str::slug((string) config('app.name'))),
            'version' => (string) config('app.version', 'dev'),
        ];
    }

    private function tratador(): ?TratadorDeComandos
    {
        $classe = config('socrates-client.tratador');

        return $classe ? app($classe) : null;
    }
}
