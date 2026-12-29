# Changelog

O formato segue o [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) e o projeto usa [versionamento semântico](https://semver.org/lang/pt-BR/). Antes da 1.0.0, a API pode mudar entre versões menores.

## [0.1.0] - 2026-12-28

Primeira versão.

### Adicionado

- Ledger de dupla entrada, com valores em centavos e lançamentos atômicos.
- API de cobranças, com máquina de estados (`pending`, `authorized`, `captured`, `refunded`, `failed`) e histórico append-only.
- `Idempotency-Key` com replay da resposta na criação e nas transições.
- Outbox transacional para os eventos de cobrança, processado pelo Horizon.
- Webhooks assinados (HMAC-SHA256), com retry exponencial, dead-letter, log de tentativas e reenvio manual.
- Pix **simulado**: BR Code EMV, QR code, callback e simulação de pagamento.
- API keys (Laravel Sanctum), rate limit por plano e isolamento de dados por tenant.
- Observabilidade: logs JSON, correlation id, métricas e traces com OpenTelemetry.
- Teste de carga com k6 e resultados publicados.
- Contrato OpenAPI, diagrama de arquitetura e ADRs.

[0.1.0]: https://github.com/moreiraandre/payments-ledger-api/releases/tag/v0.1.0
