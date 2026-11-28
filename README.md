# urbanodev/socrates-client

Como um sistema da casa fala com o **Sócrates** (o orquestrador). Antes de 28/11/2026 isto era
copiado à mão em SSB, USI e Synapse (pendência 272): ~700 linhas idênticas por repositório.

## O que vem

| Peça | Classe | O que faz |
|---|---|---|
| Transporte | `ClienteDoSocrates` | presença, relato de erro, heartbeat, feedback, backup, Central de QA, `entregarComChave()` |
| Assinatura | `AssinaturaDoSocrates` | confere a assinatura v2 do comando remoto (data + número único, 300 s) |
| Outbox | `OutboxDoSocrates`, `Models\SocratesOutbox` | grava o fato e entrega até o Sócrates confirmar, com `Idempotency-Key` |
| Evento | `OutboxDoSocrates::relatarEvento()` | `POST /api/eventos` (catálogo de avisos do Sócrates, ADR 0006) |
| Presença | `Http\Middleware\RegistrarPresenca`, `Jobs\PingPresencaJob` | um ping por usuário por minuto |
| Comando remoto | `Http\Controllers\ComandoRemotoController` + `Contratos\TratadorDeComandos` | assinatura, gancho, `health_check` e 422 no pacote; os handlers no sistema |
| Comandos | `socrates:entregar-outbox`, `backup:reportar` | agendador e gancho do backup |

O pacote **não traz migration**: a tabela `socrates_outbox` já existe em cada sistema.

## Instalar num sistema

```bash
composer config repositories.socrates-client vcs https://github.com/urbanodev81/socrates-client
composer require urbanodev/socrates-client:0.1.0
```

Credenciais: as de sempre, **nenhum .env muda** —
`services.synapse.base_url` / `services.synapse.project_token` (empurrar) e
`services.socrates.webhook_secret` (comando remoto).

`config/socrates-client.php` no sistema, só com o que muda:

```php
return [
    'app' => 'synapse',                                    // o que o health_check devolve
    'tratador' => App\Support\Socrates\ComandosDoSocrates::class,
    'antes_do_comando' => App\Support\Socrates\AbrirContextoCentral::class, // opcional
];
```

Rota (em `routes/webhooks.php`, fora do CSRF e da tenancy):

```php
Route::post('/webhooks/socrates/remote-command', \UrbanoDev\SocratesClient\Http\Controllers\ComandoRemotoController::class);
```

Middleware de presença: troque `TrackSynapsePresence` por
`UrbanoDev\SocratesClient\Http\Middleware\RegistrarPresenca` no `bootstrap/app.php`.

Agendador (`routes/console.php`): `Schedule::command('socrates:entregar-outbox')->everyMinute();`

## Testes

`calar_em_testes` (padrão `true`) desliga a integração em `testing`. Teste que precisa do envio:
`app()->detectEnvironment(fn () => 'local')` + `Http::fake()`.

```bash
scripts/testar.sh     # só precisa de Docker
```

## Nomes antigos

Jobs com o nome velho (`App\Jobs\Synapse\EntregarOutboxDoSocratesJob` e outros três) ainda abrem
se estiverem serializados na fila: o provider cria o apelido sob demanda. Sai na 0.2.
