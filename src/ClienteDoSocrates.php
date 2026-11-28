<?php

namespace UrbanoDev\SocratesClient;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Transporte de tudo que um sistema da casa empurra para o Sócrates.
 *
 * Nasceu das cópias de `App\Services\Synapse\SynapsePresenceClient` em SSB,
 * USI e Synapse (27/11/2026: 373, 267 e 368 linhas, o mesmo HTTP com
 * comentários diferentes). Os sistemas podem estender esta classe para
 * acrescentar o que é só deles; o que está aqui não se copia mais.
 *
 * Contratos do lado de lá (repo do Sócrates):
 *  - `ping()`            POST /api/presence/ping   (PresencePingController)
 *  - `reportarErro()`    POST /api/reports         (ReportController → card no Kanban)
 *  - `heartbeat()`       POST /api/heartbeat/{slug} (dead man's switch do cron)
 *  - `reportarBackup()`  POST /api/backups/report
 *  - feedback de tela e pesquisa de satisfação
 *  - Central de QA       /api/qa/*
 *  - `entregarComChave()` qualquer endpoint da outbox, com Idempotency-Key
 *
 * Tudo com o Bearer do projeto (`services.synapse.project_token`).
 *
 * Silencioso de propósito: `isConfigured()` falso é "recurso desligado", não
 * erro. A exceção é `entregarComChave()`, que devolve a resposta e deixa a
 * rede falhar: quem decide é a outbox.
 */
class ClienteDoSocrates
{
    public function isConfigured(): bool
    {
        // Ver `calar_em_testes` em config/socrates-client.php.
        if (config('socrates-client.calar_em_testes', true) && app()->environment('testing')) {
            return false;
        }

        return filled(config('services.synapse.base_url')) && filled(config('services.synapse.project_token'));
    }

    public function ping(string $userIdentifier, string $userName, ?string $pageUrl = null): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        try {
            $response = $this->http()->timeout(5)->post($this->url('/api/presence/ping'), array_filter([
                'user_identifier' => $userIdentifier,
                'user_name' => $userName,
                'page_url' => $pageUrl,
            ]));

            if ($response->failed()) {
                Log::warning('Falha ao empurrar presença pro Sócrates', [
                    'status' => $response->status(),
                    'user_identifier' => $userIdentifier,
                ]);
            }
        } catch (\Throwable $e) {
            // Sócrates fora do ar não pode derrubar a request daqui -- só loga.
            Log::warning('Erro ao empurrar presença pro Sócrates', ['message' => $e->getMessage()]);
        }
    }

    /**
     * Relato de erro → card de bug no Kanban do Sócrates.
     *
     * SÍNCRONO e devolvendo bool: a pessoa está esperando a resposta na tela.
     * Um "enviado!" que não enviou é pior do que um erro honesto.
     *
     * @param  array<string, mixed>  $dados
     */
    public function reportarErro(array $dados): bool
    {
        if (! $this->isConfigured()) {
            Log::info('Report de erro não enviado: integração com o Sócrates desligada.', [
                'titulo' => $dados['title'] ?? null,
            ]);

            return false;
        }

        try {
            $response = $this->http()->timeout(10)->acceptJson()->post($this->url('/api/reports'), $dados);

            if ($response->failed()) {
                Log::warning('Sócrates recusou o report de erro.', [
                    'status' => $response->status(),
                    'corpo' => $response->body(),
                ]);

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Falha ao enviar report de erro pro Sócrates.', ['erro' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Heartbeat de cron (dead man's switch): se o aviso parar de chegar, o
     * Sócrates alerta. Monitoramento nunca pode quebrar o cron.
     */
    public function heartbeat(string $slug, string $state = 'success', ?int $durationMs = null): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        try {
            $response = $this->http()->timeout(5)->acceptJson()->post($this->url("/api/heartbeat/{$slug}"), array_filter([
                'state' => $state,
                'duration_ms' => $durationMs,
            ]));

            if ($response->failed()) {
                Log::warning('Sócrates recusou o heartbeat de cron.', [
                    'slug' => $slug,
                    'status' => $response->status(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Falha ao enviar heartbeat de cron pro Sócrates.', [
                'slug' => $slug,
                'erro' => $e->getMessage(),
            ]);
        }
    }

    /** @param  array<string, mixed>  $dados */
    public function sendScreenFeedback(array $dados): void
    {
        $this->postFeedback('/api/screen-feedback', $dados, 'feedback de tela');
    }

    /** @param  array<string, mixed>  $dados */
    public function sendSatisfactionSurvey(array $dados): void
    {
        $this->postFeedback('/api/satisfaction-surveys', $dados, 'pesquisa de satisfação');
    }

    /**
     * Conta que o backup rodou. Desde 05/10/2026 quem chama é a outbox; fica
     * aqui para quem ainda relata direto.
     *
     * @param  array<string, mixed>  $dados
     */
    public function reportarBackup(array $dados): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            $response = $this->http()->timeout(10)->acceptJson()->post($this->url('/api/backups/report'), $dados);

            if ($response->failed()) {
                Log::warning('Sócrates recusou o relato de backup.', ['status' => $response->status()]);

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Falha ao relatar backup pro Sócrates.', ['erro' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Entrega um fato da outbox com a chave que deixa o Sócrates reconhecer a
     * reentrega. NÃO é silencioso: engolir a falha aqui faria a outbox marcar
     * como entregue o que não chegou.
     *
     * @param  array<string, mixed>  $dados
     */
    public function entregarComChave(string $path, array $dados, string $chave): Response
    {
        return $this->http()
            ->withHeaders(['Idempotency-Key' => $chave])
            ->timeout(10)
            ->acceptJson()
            ->post($this->url($path), $dados);
    }

    /**
     * Botão 🧪 → Central de QA do Sócrates (POST /api/qa/relatos). Devolve a
     * resposta inteira (o 422 traz os erros por campo) ou null quando
     * desligado ou fora do ar.
     *
     * @param  array<string, mixed>  $dados
     * @param  array<int, UploadedFile>  $prints
     */
    public function qaEnviarRelato(array $dados, array $prints = []): ?Response
    {
        $partes = $this->camposMultipart($dados);
        foreach ($prints as $print) {
            $partes[] = [
                'name' => 'prints[]',
                'contents' => $print->get(),
                'filename' => $print->getClientOriginalName(),
            ];
        }

        return $this->qa(fn (PendingRequest $http, string $base) => $http
            ->timeout(30)
            ->asMultipart()
            ->post("{$base}/api/qa/relatos", $partes));
    }

    public function qaMeusRelatos(string $email): ?Response
    {
        return $this->qa(fn (PendingRequest $http, string $base) => $http
            ->get("{$base}/api/qa/relatos", ['tester_email' => $email]));
    }

    public function qaPedirReteste(string $id, string $email, ?string $observacao = null): ?Response
    {
        return $this->qa(fn (PendingRequest $http, string $base) => $http
            ->post("{$base}/api/qa/relatos/{$id}/reteste", array_filter([
                'tester_email' => $email,
                'observacao' => $observacao,
            ])));
    }

    public function qaBaixarPrint(string $id, string $email): ?Response
    {
        return $this->qa(fn (PendingRequest $http, string $base) => $http
            ->get("{$base}/api/qa/anexos/{$id}", ['tester_email' => $email]));
    }

    /** @param  callable(PendingRequest, string): Response  $chamada */
    protected function qa(callable $chamada): ?Response
    {
        if (! $this->isConfigured()) {
            return null;
        }

        try {
            return $chamada($this->http()->timeout(10)->acceptJson(), $this->base());
        } catch (\Throwable $e) {
            Log::warning('Falha ao falar com a Central de QA do Sócrates.', ['erro' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Multipart não aceita valor em array: `roles` e `context` viram
     * `roles[0]`, `context[clinica]`, que é como o PHP de lá remonta.
     *
     * @param  array<string, mixed>  $dados
     * @return list<array{name: string, contents: string}>
     */
    protected function camposMultipart(array $dados, string $prefixo = ''): array
    {
        $partes = [];
        foreach ($dados as $chave => $valor) {
            $nome = $prefixo === '' ? (string) $chave : "{$prefixo}[{$chave}]";
            if (is_array($valor)) {
                array_push($partes, ...$this->camposMultipart($valor, $nome));
            } elseif ($valor !== null) {
                $partes[] = ['name' => $nome, 'contents' => (string) $valor];
            }
        }

        return $partes;
    }

    /**
     * Feedback e pesquisa: 422 morre logado (retry não conserta payload
     * errado); 429 e 5xx lançam para o job tentar de novo com backoff.
     *
     * @param  array<string, mixed>  $dados
     */
    protected function postFeedback(string $path, array $dados, string $rotulo): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        $response = $this->http()->timeout(10)->acceptJson()->post($this->url($path), $dados);

        if ($response->unprocessableEntity()) {
            Log::warning("Sócrates recusou {$rotulo} (422) — sem retry.", [
                'erros' => $response->json('errors'),
            ]);

            return;
        }

        if ($response->status() === 429 || $response->serverError()) {
            $response->throw();
        }
    }

    protected function http(): PendingRequest
    {
        return Http::withToken((string) config('services.synapse.project_token'));
    }

    protected function base(): string
    {
        return rtrim((string) config('services.synapse.base_url'), '/');
    }

    protected function url(string $path): string
    {
        return $this->base().$path;
    }
}
