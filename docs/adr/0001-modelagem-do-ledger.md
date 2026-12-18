# ADR 0001: Modelagem do ledger de dupla entrada

- Status: aceito
- Data: 2026-12-17

## Contexto

O sistema precisa nunca perder nem duplicar dinheiro. Toda movimentação deve ser auditável e o saldo precisa ser reconstruível a partir do histórico.

## Decisão

Três tabelas:

- `accounts`: contas (`code` único, `type`, `currency`).
- `ledger_transactions`: um evento financeiro (`description`, `posted_at`, `reference` único e opcional, usado depois para idempotência).
- `ledger_entries`: linhas de débito/crédito de uma transação (`direction`, `amount`, `currency`).

Escolhas principais:

1. **Valor em inteiro de centavos** (`bigint`, `amount`), nunca `float`/`decimal`. Evita erro de arredondamento; o Eloquent faz cast para `int`.
2. **Valor sempre positivo + coluna `direction`** (`debit`/`credit`) em vez de valor com sinal. A soma com sinal (`débito = +1`, `crédito = -1`) de uma transação deve ser zero. Constraint `CHECK (amount > 0)`.
3. **Moeda na conta e na entrada, com FK composta** `(account_id, currency) -> accounts(id, currency)`: o banco impede lançar em moeda diferente da conta. Moeda é ISO 4217 em maiúsculas (`CHECK`).
4. **Entradas imutáveis por convenção**: FKs `RESTRICT` impedem apagar conta ou transação com lançamentos. Correções são feitas por estorno (nova transação), não por update/delete.
5. **IDs**: UUID v7 em contas e transações (tipo nativo `uuid` do PostgreSQL, 16 bytes, ordenável por tempo e seguro para expor); `bigint` autoincremento nas entradas, que dão ordem total e o índice `(account_id, id)` para extrato e saldo.
6. **Constraints no banco** (`CHECK` de `type`, `direction`, `amount`, `currency`) além da validação na aplicação; o banco é a última linha de defesa.

## Fora do escopo desta decisão

A regra "soma de débitos e créditos de uma transação é zero" envolve várias linhas e é garantida pelo serviço `PostLedgerTransaction` (issue #4), dentro de uma única transação de banco com lock. Não há constraint declarativa para isso no PostgreSQL sem trigger; a necessidade de um constraint trigger diferido pode ser reavaliada depois.

## Consequências

- Saldo = soma das entradas com sinal por conta; consultável por índice.
- Estornos mantêm o histórico completo.
- Contas multi-moeda exigem uma conta por moeda.
