<?php

namespace UrbanoDev\SocratesClient\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Um fato que este sistema ainda não conseguiu contar ao Sócrates.
 * A tabela `socrates_outbox` é criada pelo próprio sistema (já existe em todos);
 * o pacote não traz migration. Ver `UrbanoDev\SocratesClient\OutboxDoSocrates`.
 */
class SocratesOutbox extends Model
{
    use HasUuids;

    protected $table = 'socrates_outbox';

    protected $fillable = ['tipo', 'payload', 'ocorreu_em', 'proxima_tentativa_em'];

    /** Espelha o default da coluna: a linha recém-criada já sabe que não foi tentada. */
    protected $attributes = ['tentativas' => 0];

    protected $casts = [
        'payload' => 'array',
        'ocorreu_em' => 'datetime',
        'proxima_tentativa_em' => 'datetime',
        'descartado_em' => 'datetime',
        'tentativas' => 'integer',
    ];

    /** O `id` viaja como `Idempotency-Key`. v4 em vez do v7 padrão do trait: aleatório, sem a hora embutida. */
    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }
}
