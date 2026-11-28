<?php

/*
| Como este sistema fala com o Sócrates (urbanodev/socrates-client).
|
| As CREDENCIAIS não moram aqui: o pacote lê as chaves que os satélites já
| tinham, para nenhum .env ser regravado na troca:
|
|   services.synapse.base_url        SYNAPSE_BASE_URL      (para onde empurrar)
|   services.synapse.project_token   SYNAPSE_PROJECT_TOKEN (Bearer do projeto)
|   services.socrates.webhook_secret SOCRATES_WEBHOOK_SECRET (comando remoto)
|
| O "synapse" é o nome antigo do Sócrates. Ficou nas chaves de propósito.
|
| Para mudar algo daqui, crie config/socrates-client.php no sistema só com a
| chave que muda: o resto vem deste arquivo.
*/

return [

    // Nome que o `health_check` devolve em `app` (ex.: 'synapse').
    'app' => null, // null = slug do config('app.name')

    // De quem é o sistema que relata um evento (`nosso` ou `cliente`). O
    // Sócrates usa para separar o que é nosso do que é de cliente nos avisos.
    // O USI muda por inquilino: passe `origem` no `relatarEvento()`.
    'origem' => 'cliente',

    // A suíte de testes nunca fala com o Sócrates: o phpunit.xml não limpa as
    // chaves do .env e cada feature test pingaria o Sócrates local de verdade.
    // Teste que precisa do envio troca o ambiente
    // (`app()->detectEnvironment(fn () => 'local')`) e usa `Http::fake()`.
    'calar_em_testes' => true,

    // Comando remoto: classe do sistema que implementa
    // `UrbanoDev\SocratesClient\Contratos\TratadorDeComandos`. Sem ela, só o
    // `health_check` responde e o resto é 422.
    'tratador' => null,

    // Classe invocável chamada depois da assinatura conferida e antes de
    // qualquer comando. O SSB e o Synapse declaram ali o contexto central da
    // tenancy deles. Recebe o Request.
    'antes_do_comando' => null,

];
