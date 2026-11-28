#!/usr/bin/env bash
# Roda a suíte do pacote num contêiner (precisa só de Docker). Sem Postgres:
# o pacote não traz migration — a tabela socrates_outbox é de cada sistema, e
# a suíte de cada um roda no Postgres dele.
set -euo pipefail
cd "$(dirname "$0")/.."
U="$(id -u):$(id -g)"

docker run --rm -u "$U" -e COMPOSER_HOME=/tmp/c -v "$PWD":/app -w /app --entrypoint sh "${IMAGEM_PHP:-sail-8.4/app:latest}" \
  -c '[ -d vendor ] || composer install -q --no-interaction; vendor/bin/phpunit'
