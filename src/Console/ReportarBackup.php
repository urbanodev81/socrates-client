<?php

namespace UrbanoDev\SocratesClient\Console;

use UrbanoDev\SocratesClient\Models\SocratesOutbox;
use UrbanoDev\SocratesClient\OutboxDoSocrates;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Conta ao Sócrates que o backup deste sistema rodou — 01/09/2026.
 *
 * Substitui o e-mail que este sistema mandava por conta própria. Chegavam
 * cinco "Backup realizado com sucesso" por madrugada, um por sistema; agora
 * quem manda e-mail é só o Sócrates, uma vez por dia, com a linha de todos.
 *
 * Chamado pelos ganchos do schedule (`onSuccess`/`onFailure` do `backup:run`),
 * então ele não decide se deu certo: recebe o veredito e relata. O tamanho sai
 * do .zip mais recente no disco de backup.
 *
 * Nunca falha o comando: relatório de backup que derruba o cron do backup é
 * pior que relatório nenhum.
 *
 * Desde 05/10/2026 o relato passa pela outbox: é gravado primeiro e entregue
 * em seguida. Com o Sócrates fora do ar às 03:00 ele não se perde mais -- o
 * `socrates:entregar-outbox` leva quando o Sócrates voltar, com a hora em que
 * o backup de fato rodou.
 */
class ReportarBackup extends Command
{
    protected $signature = 'backup:reportar {--status=sucesso : sucesso|falha} {--mensagem= : Mensagem curta em caso de falha}';

    protected $description = 'Relata ao Sócrates o resultado do backup deste sistema';

    public function handle(OutboxDoSocrates $outbox): int
    {
        $status = $this->option('status') === 'falha' ? 'falha' : 'sucesso';

        try {
            $registrado = $outbox->registrar(OutboxDoSocrates::BACKUP_RELATADO, array_filter([
                'status' => $status,
                'destino' => config('backup.backup.destination.disks')[0] ?? null,
                'tamanho_bytes' => $status === 'sucesso' ? $this->tamanhoDoUltimoBackup() : null,
                'mensagem' => $this->option('mensagem'),
                'ocorreu_em' => now()->toIso8601String(),
            ], fn ($v) => $v !== null && $v !== ''));

            if ($registrado === null) {
                $this->line('Relato não registrado: integração com o Sócrates desligada.');

                return self::SUCCESS;
            }

            // Tenta já: no dia normal o relato (e o Telegram da falha) chega
            // na hora, como antes. Leva junto o que estiver parado.
            $outbox->entregarPendentes();
            $entregue = SocratesOutbox::query()->whereKey($registrado->id)->doesntExist();

            $this->line($entregue
                ? "Backup relatado ao Sócrates ({$status})."
                : "Sócrates não recebeu agora; o relato ({$status}) ficou na outbox e será reentregue.");
        } catch (\Throwable $e) {
            Log::warning('Falha ao registrar o relato de backup na outbox.', ['erro' => $e->getMessage()]);
            $this->line('Relato de backup não registrado: '.$e->getMessage());
        }

        return self::SUCCESS;
    }

    private function tamanhoDoUltimoBackup(): ?int
    {
        try {
            $disco = config('backup.backup.destination.disks')[0] ?? 'local';
            $pasta = config('backup.backup.name');

            $arquivos = collect(Storage::disk($disco)->files($pasta))
                ->filter(fn (string $f) => str_ends_with($f, '.zip'));

            if ($arquivos->isEmpty()) {
                return null;
            }

            $recente = $arquivos->sortByDesc(fn (string $f) => Storage::disk($disco)->lastModified($f))->first();

            return Storage::disk($disco)->size($recente);
        } catch (\Throwable) {
            // Tamanho é enfeite: sem ele o relato continua valendo.
            return null;
        }
    }
}
