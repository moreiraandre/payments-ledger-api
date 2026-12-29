# ADR 0003: Máquina de estados e outbox transacional

- Status: aceito
- Data: 2026-12-18

## Contexto

Uma mudança de estado da cobrança mexe em três coisas: o status, o ledger e o aviso a sistemas externos. Gravar no banco e publicar na fila são operações separadas: uma falha entre elas perde o evento, ou anuncia algo que não aconteceu.

## Decisão

- `ChargeStateMachine` é a única porta para mudar o status. Em uma transação ela trava a cobrança, valida a transição, lança no ledger (captura e estorno), grava o histórico append-only e grava o evento em `outbox_events`.
- Depois do commit, um job publica o evento (caminho rápido). O comando `outbox:publish`, a cada minuto, publica o que ficou pendente.
- A publicação trava a linha com `FOR UPDATE SKIP LOCKED`, então workers concorrentes não pegam o mesmo evento.
- Falhas são contadas; após `OUTBOX_MAX_ATTEMPTS` o evento vira `failed`.

## Consequências

- O evento existe se, e somente se, a mudança foi confirmada.
- A entrega é **pelo menos uma vez**: consumidores deduplicam pelo id do evento.
- Não há garantia de ordem entre eventos quando há vários workers.
- Um evento `failed` não é reprocessado automaticamente.
