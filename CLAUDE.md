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
- Antes do commit rode Pint (`sail bin pint`), Larastan (`sail php vendor/bin/phpstan analyse`) e os testes; a CI exige os três.
- PHP 8.5 em todo lugar: Sail (`runtimes/8.5`), CI e `composer.json` (`require.php` e `config.platform.php`). Não é preciso `--ignore-platform-reqs`.

## Convenções

- Projeto somente back-end (API JSON): sem `package.json`, Vite, views ou assets. Não adicionar tooling de front.
- Valores de negócio (status, tipos, direções) são `enum` em `app/Enums` com cast no model, nunca constantes no model. Constantes do framework (ex.: `UPDATED_AT = null`) podem ficar.
- IDs são UUID (`uuid()`/`foreignUuid()`, `HasUuids`), nunca ULID.
- Consultas pelo model (`Model::query()`, relações, scopes), não pela facade `DB`. `DB::table()`/`DB::select()` só em consulta complexa em que ela seja claramente melhor. `DB::transaction()` e `DB::afterCommit()` são aceitos (controle de transação), e migrations podem usar `DB::statement()` para constraints e índices.
