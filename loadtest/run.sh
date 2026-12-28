#!/usr/bin/env bash
# Sobe um ambiente isolado, roda cada cenário RUNS vezes com o banco zerado e derruba tudo ao final.
# Variáveis: RUNS (3), VUS (16), DURATION (60s), APP_WORKERS (16).
set -euo pipefail

cd "$(dirname "$0")/.."

compose() { docker compose -p ledger-loadtest -f compose.yaml -f loadtest/compose.yaml --profile k6 "$@"; }
artisan() { compose exec -T -u sail laravel.test php artisan "$@"; }
k6() { compose run --rm -T --no-deps -e API_KEY="$API_KEY" -e VUS="${VUS:-16}" -e SCENARIO="$1" -e DURATION="$2" k6 run --quiet /scripts/charges.js; }

trap 'compose down --volumes --remove-orphans >/dev/null 2>&1' EXIT

compose up -d --wait pgsql redis
compose up -d laravel.test horizon
for _ in $(seq 60); do
    compose exec -T laravel.test curl -fsS -o /dev/null http://localhost/up 2>/dev/null && break
    sleep 1
done

for scenario in plain idempotent replay; do
    for run in $(seq "${RUNS:-3}"); do
        artisan migrate:fresh --force >/dev/null
        compose exec -T redis redis-cli flushall >/dev/null
        API_KEY=$(artisan api-key:create "load test" --plan=enterprise | grep -oE '[0-9a-f-]{36}\|sk_[A-Za-z0-9]+')

        k6 "$scenario" 10s >/dev/null # aquecimento, fora da medição
        k6 "$scenario" "${DURATION:-60s}" | grep RESULT | sed "s/$/ run=$run/"

        # Situação da fila assíncrona (outbox) no fim da carga.
        compose exec -T pgsql sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -tAc "select status, count(*) from outbox_events group by status"' | sed 's/^/  outbox /'
    done
done
