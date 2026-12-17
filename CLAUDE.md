# payments-ledger-api

API de pagamentos em Laravel (ledger de dupla entrada, idempotência, webhooks, Pix simulado). Veja o `README.md` para stack e como rodar.

## Fluxo de trabalho

- Cada issue é implementada em uma branch própria (`feat/...`), nunca direto na `main`.
- Ao terminar: commit, push e **abrir o Pull Request** com `gh pr create` (título descritivo e `Closes #N` no corpo), sem esperar novo pedido.
- Nunca fazer merge do PR.

## Ambiente

- Tudo roda via Docker Compose: `export UID GID=$(id -g) && docker compose up -d --build`.
- Comandos PHP/Composer/Artisan dentro do container: `docker compose exec app ...`.
- Testes com Pest: `docker compose exec app php artisan test`.
