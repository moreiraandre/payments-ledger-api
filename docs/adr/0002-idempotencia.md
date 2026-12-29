# ADR 0002: Idempotência por `Idempotency-Key`

- Status: aceito
- Data: 2026-12-17 (escopo por tenant em 2026-12-28)

## Contexto

Um cliente que não recebe a resposta (timeout, queda de rede) repete a requisição. Repetir não pode criar outra cobrança nem movimentar dinheiro duas vezes, inclusive quando as duas requisições chegam ao mesmo tempo.

## Decisão

Um middleware, usado na criação e nas transições de cobrança, registra cada chave na tabela `idempotency_keys`:

1. A chave é reservada com `INSERT ... ON CONFLICT DO NOTHING` **na mesma transação de banco** que executa a requisição. A segunda requisição simultânea espera o commit da primeira e recebe a resposta gravada.
2. O escopo é tenant + método + caminho.
3. Um hash do corpo e da query (sem depender da ordem das chaves do JSON) acompanha o registro: mesma chave com conteúdo diferente é `422`.
4. Respostas `5xx` desfazem a transação, e a chave fica livre para nova tentativa.
5. As chaves expiram (24h por padrão) e são removidas por `idempotency:prune`.

O registro fica no PostgreSQL, e não no Redis, para ser confirmado ou desfeito junto com o efeito que ele protege.

## Consequências

- Não há janela em que o efeito existe e a chave não, ou o contrário.
- A transação dura toda a requisição, e uma repetição simultânea segura uma conexão enquanto espera.
- No teste de carga, a chave custou cerca de 8% de throughput (ver o README).
- O header é opcional: sem ele, não há proteção contra repetição na criação.
