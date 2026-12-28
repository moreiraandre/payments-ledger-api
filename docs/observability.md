# Observabilidade

Logs estruturados com correlation id, métricas e traces com OpenTelemetry (pacote
[`keepsuit/laravel-opentelemetry`](https://github.com/keepsuit/laravel-opentelemetry)).

## Correlation id

- Envie `X-Correlation-ID` (até 128 caracteres entre letras, números, `.`, `_`, `:` e `-`). Sem ele, ou com um valor
  fora do formato, a API gera um UUID. A resposta sempre devolve o header, inclusive em erros.
- O id fica no [`Context`](https://laravel.com/docs/context) do Laravel: sai em todos os logs e segue para os jobs.
- É gravado no evento do outbox e na entrega de webhook, então continua o mesmo quando o varredor publica depois
  ou quando a entrega é reenviada manualmente.
- O webhook é enviado com o mesmo `X-Correlation-ID`.

## Logs

Com `LOG_STACK=json` (padrão do `.env.example`), `storage/logs/laravel.log` tem um JSON por linha, com o
`correlation_id` em `extra`. Registros principais: `request handled`, `charge event recorded`,
`outbox event published`, `outbox publish failed` e `webhook delivery attempt`.

## Ver no Grafana

A telemetria vem desligada. Para ligar, ajuste no `.env`:

```dotenv
LOG_STACK=json,otlp
OTEL_SDK_DISABLED=false
OTEL_SERVICE_NAME=payments-ledger-api
OTEL_SERVICE_INSTANCE_ID=local
OTEL_EXPORTER_OTLP_ENDPOINT=http://lgtm:4318
OTEL_EXPORTER_OTLP_METRICS_TEMPORALITY_PREFERENCE=delta
OTEL_WORKER_MODE_FLUSH_AFTER_EACH_ITERATION=true
```

Suba o Grafana (Loki, Tempo, Prometheus e coletor OTLP numa imagem só) e reinicie a aplicação:

```bash
./vendor/bin/sail --profile observability up -d
./vendor/bin/sail restart laravel.test horizon scheduler
./vendor/bin/sail artisan migrate
```

Gere tráfego (veja o README para criar uma API key):

```bash
curl -H "Authorization: Bearer <chave>" -H "X-Correlation-ID: demo" -H "Content-Type: application/json" \
  -d '{"amount":100,"currency":"BRL"}' http://localhost:8000/charges
```

Abra <http://localhost:3000> (porta em `FORWARD_GRAFANA_PORT`), vá em **Explore** e consulte:

| Fonte | Consulta | Mostra |
| --- | --- | --- |
| Loki | `{service_name="payments-ledger-api"} \| correlation_id="demo"` | logs da requisição, do outbox e do webhook |
| Tempo | `{span.correlation_id="demo"}` | o trace, da requisição aos jobs |
| Prometheus | `sum by (type) (charge_events_total)` | eventos de cobrança por tipo |
| Prometheus | `sum by (outcome) (webhook_delivery_attempts_total)` | tentativas de webhook (`delivered`, `retry`, `dead`) |
| Prometheus | `histogram_quantile(0.95, sum by (le, http_route) (rate(http_server_request_duration_seconds_bucket[5m])))` | latência p95 por rota |

Há webhook no exemplo só se houver um endpoint cadastrado (`POST /webhook-endpoints`).

A exportação é síncrona. Se o coletor estiver fora do ar, o pacote pausa os envios por 30s, e a primeira tentativa
de cada pausa atrasa quem a fez.
