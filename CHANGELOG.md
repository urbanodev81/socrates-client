# Changelog

## [Não lançado]

### Adicionado
- **v0.1.0:** o que SSB, USI e Synapse copiavam à mão para falar com o Sócrates:
  `ClienteDoSocrates` (transporte), `AssinaturaDoSocrates` (v2, sem mudar uma linha), outbox com
  `Idempotency-Key` e o tipo novo `evento.relatado` (`relatarEvento()` → `/api/eventos`),
  presença com throttle de 60 s, `socrates:entregar-outbox` e `backup:reportar`.
- Comando remoto: o pacote confere a assinatura, roda o gancho `antes_do_comando`, responde o
  `health_check` e devolve 422 ao desconhecido; o resto vai ao `TratadorDeComandos` do sistema.
- Apelidos para os jobs com o nome antigo (fila com job serializado não quebra na troca).
- `scripts/testar.sh`.
