# payments-ledger-api

API de pagamentos em Laravel (ledger de dupla entrada, idempotência, webhooks, Pix simulado). Veja o `README.md` para stack e como rodar.

## Fluxo de trabalho

- Cada issue é implementada em uma branch própria (`feat/...`), nunca direto na `main`.
- Ao terminar: commit, push e **abrir o Pull Request** com `gh pr create` (título descritivo e `Closes #N` no corpo), sem esperar novo pedido.
- Nunca fazer merge do PR.

## Ambiente

- Ambiente local via Laravel Sail: `./vendor/bin/sail up -d`.
- Comandos PHP/Composer/Artisan sempre pelo Sail: `./vendor/bin/sail artisan ...`, `./vendor/bin/sail composer ...`.
- Testes com Pest: `./vendor/bin/sail artisan test`.
