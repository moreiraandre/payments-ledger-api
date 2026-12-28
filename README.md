# payments-ledger-api

[![CI](https://github.com/moreiraandre/payments-ledger-api/actions/workflows/ci.yml/badge.svg)](https://github.com/moreiraandre/payments-ledger-api/actions/workflows/ci.yml)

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

O ambiente local usa [Laravel Sail](https://laravel.com/docs/sail) (app, PostgreSQL e Redis via Docker Compose).

```bash
cp .env.example .env
# primeira vez, sem PHP local: instala o vendor (inclui o Sail) via container
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/app" -w /app composer:2 \
  composer install --ignore-platform-reqs
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed
./vendor/bin/sail artisan test
```

A API fica em `http://localhost:8000` (porta configurável via `APP_PORT`).
Verificação de saúde (banco + Redis): `curl http://localhost:8000/health`.

Dica: `alias sail='[ -f sail ] && sh sail || sh vendor/bin/sail'`.

## API

Contrato OpenAPI em [`docs/openapi.yaml`](docs/openapi.yaml). Valores monetários são sempre inteiros em centavos.

### Autenticação e rate limiting

As rotas exigem `Authorization: Bearer <api key>`, exceto `/health`, `/up` e `POST /pix/callback` (chamado pelo PSP simulado).

```bash
./vendor/bin/sail artisan api-key:create "Loja Exemplo" --plan=pro   # mostra a chave (<id>|sk_...) uma única vez
curl -H "Authorization: Bearer <chave>" http://localhost:8000/charges
./vendor/bin/sail artisan api-key:revoke <id>
```

As chaves são tokens do [Laravel Sanctum](https://laravel.com/docs/sanctum): só o hash SHA-256 é gravado. Cada chave tem um limite por minuto conforme o plano do cliente (`free` 60, `pro` 600, `enterprise` 6000; ajustável por `API_RATE_LIMIT_*`). Acima dele a resposta é `429` (`rate_limited`) com `Retry-After`.

Cada chave pertence a um **tenant** (o nome passado em `api-key:create`; repetir o nome cria outra chave para o mesmo cliente). Cobranças, Pix, webhooks e `Idempotency-Key` são isolados por tenant: o recurso de outro cliente responde `404`, e cada evento só é entregue aos webhooks do dono. O ledger continua único, da plataforma, e não é exposto pela API. Dados criados antes dos tenants ficam no tenant `legacy`.

| Método | Rota | Descrição |
| --- | --- | --- |
| `POST` | `/charges` | Cria uma cobrança |
| `GET` | `/charges` | Lista (paginado; filtros `status`, `per_page`, `page`) |
| `GET` | `/charges/{id}` | Consulta uma cobrança |

### Estados da cobrança

```
pending ──► authorized ──► captured ──► refunded
   │            │
   └────────────┴──► failed
```

| Método | Rota | Transição | Ledger |
| --- | --- | --- | --- |
| `POST` | `/charges/{id}/authorize` | `pending → authorized` | não |
| `POST` | `/charges/{id}/capture` | `authorized → captured` | débito `psp_receivable`, crédito `charge_revenue` |
| `POST` | `/charges/{id}/refund` | `captured → refunded` | lançamento inverso |
| `POST` | `/charges/{id}/fail` | `pending`/`authorized → failed` | não |
| `GET` | `/charges/{id}/transitions` | histórico | |

Transição inválida retorna `409` (`invalid_transition`). O histórico (`charge_transitions`) é append-only, inclusive no banco (trigger), e cada linha aponta para o lançamento gerado. Toda transição acontece em uma transação que trava a cobrança, então transições concorrentes não duplicam lançamentos.

### Eventos (outbox)

Cada mudança da cobrança (`charge.created`, `charge.authorized`, `charge.captured`, `charge.refunded`, `charge.failed`) grava um evento na tabela `outbox_events` **na mesma transação** da mudança: se a transação é desfeita o evento some, se é confirmada ele existe mesmo que a aplicação caia em seguida.

- **Caminho rápido:** logo após o commit, o job `PublishOutboxEvent` (fila `outbox`, processada pelo Horizon) publica o evento.
- **Varredor:** `outbox:publish` roda a cada minuto (scheduler) e publica o que ficou pendente (job perdido, Redis fora do ar, queda após o commit).
- **Publicação idempotente:** a linha é travada com `FOR UPDATE SKIP LOCKED` e marcada como `published` na mesma transação; workers concorrentes nunca publicam o mesmo evento duas vezes. A entrega é "pelo menos uma vez" (queda entre publicar e confirmar republica), então consumidores devem deduplicar pelo `eventId`, que é o `id` da linha do outbox.
- Falhas ficam registradas (`attempts`, `last_error`); depois de `OUTBOX_MAX_ATTEMPTS` (10) o evento vira `failed`.
- Quem consome escuta `App\Events\DomainEventPublished` (os webhooks da próxima etapa).

No Sail, os serviços `horizon` e `scheduler` sobem junto com `sail up -d`. O dashboard do Horizon fica em `http://localhost:8000/horizon` (somente em ambiente local).

### Idempotência

`POST /charges` aceita o header `Idempotency-Key` (1 a 255 caracteres):

- a `Idempotency-Key` vale por tenant;
- mesma chave + mesmo corpo: devolve a resposta original, com `Idempotent-Replayed: true`, sem criar outra cobrança;
- mesma chave + corpo diferente: `422` (`idempotency_key_reused`);
- requisições simultâneas com a mesma chave criam uma única cobrança (a chave é reservada na mesma transação de banco);
- respostas `5xx` não consomem a chave; as chaves expiram em 24h (`IDEMPOTENCY_TTL_HOURS`) e `idempotency:prune` remove as vencidas (agendado diariamente).

Erros seguem sempre `{"error": {"code": "...", "message": "...", "details": {...}}}`.

## Webhooks

Eventos de cobrança (`charge.created`, `charge.captured`...) são entregues por `POST` assinado (HMAC-SHA256 com
timestamp) às URLs cadastradas em `POST /webhook-endpoints`, com retry exponencial, dead-letter, log de
tentativas e reenvio manual. Como validar a assinatura (PHP, Node, Python): [`docs/webhooks.md`](docs/webhooks.md).

## Pix (simulado)

> **Simulação.** Sem PSP, sem Banco Central e sem dinheiro real: o BR Code gerado segue o formato EMV com CRC16
> válido, mas **não é pagável** num app de banco.

`POST /charges/{id}/pix` gera o BR Code (copia e cola) e o QR code; `POST /charges/{id}/pix/simulate-payment`
simula o pagamento (o mesmo caminho do callback `POST /pix/callback`), que captura a cobrança, lança no ledger e
dispara os webhooks. Detalhes do payload e do CRC16 em [`docs/pix.md`](docs/pix.md).

## Observabilidade

Logs JSON com correlation id (`X-Correlation-ID`, propagado da requisição aos jobs e webhooks), métricas e traces
com OpenTelemetry, visualizados no Grafana. Passo a passo em [`docs/observability.md`](docs/observability.md).

## Qualidade

A CI (GitHub Actions) roda em push na `main` e em todo PR: Pint, Larastan (nível 9) e Pest. Localmente:

```bash
./vendor/bin/sail bin pint --test
./vendor/bin/sail php vendor/bin/phpstan analyse --memory-limit=1G
./vendor/bin/sail artisan test
```

## Arquitetura

Diagrama e ADRs em `docs/` (a preencher durante o desenvolvimento).

## Resultados de carga

A preencher com números medidos (k6), sem estimativas.

## Licença

MIT
