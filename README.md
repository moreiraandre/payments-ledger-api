# payments-ledger-api

API de pagamentos em Laravel com **ledger de dupla entrada**, **idempotência**, **webhooks confiáveis** e **Pix simulado**.

> Status: em desenvolvimento. O roadmap está nas [issues](../../issues).

## Por que existe

Projeto de portfólio que demonstra os problemas centrais de um sistema de pagamentos: nunca perder ou duplicar dinheiro, responder a retentativas de forma segura e notificar sistemas externos de modo confiável. Não contém código nem regras de negócio de nenhum empregador.

## Conceitos demonstrados

- Ledger de dupla entrada (a soma dos lançamentos de cada transação é zero)
- `Idempotency-Key` com replay de resposta
- Máquina de estados da cobrança
- Padrão outbox + filas
- Webhooks assinados (HMAC), com retry exponencial e redelivery
- Pix simulado (BR Code EMV)
- Observabilidade e teste de carga

## Stack

Laravel · PHP 8.3+ · PostgreSQL · Redis · Horizon · Pest · Larastan · Docker Compose · GitHub Actions · k6

## Como rodar

```bash
cp .env.example .env
export UID GID=$(id -g)   # evita arquivos pertencentes ao root no volume
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan test
```

A API fica em `http://localhost:8000` (porta configurável via `APP_PORT`).
Verificação de saúde (banco + Redis): `curl http://localhost:8000/health`.

## Arquitetura

Diagrama e ADRs em `docs/` (a preencher durante o desenvolvimento).

## Resultados de carga

A preencher com números medidos (k6), sem estimativas.

## Licença

MIT
