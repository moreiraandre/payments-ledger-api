# ADR 0005: Autenticação com Sanctum e isolamento por tenant

- Status: aceito
- Data: 2026-12-28

## Contexto

Os clientes da API são sistemas, não pessoas. Cada um precisa de uma credencial revogável, de um limite de requisições e de não enxergar os dados dos outros.

## Decisão

- Usar o **Laravel Sanctum** em vez de autenticação própria. O dono do token é o `Tenant`, e o plano do tenant define o rate limit (`RateLimiter` do Laravel).
- Um banco só, com coluna `tenant_id` nas tabelas do cliente, sem pacote de multi-tenancy.
- Nas rotas com id, o recurso de outro tenant responde `404`. Nas listagens, o filtro é explícito (`forTenant`), sem global scope, para jobs e comandos não dependerem de uma requisição.

## Consequências

- Uma listagem nova precisa aplicar `forTenant`; esquecer expõe dados. Os testes de isolamento cobrem as existentes.
- O isolamento é da aplicação, não do banco (não há row-level security).
- O ledger é um só, da plataforma, e não é exposto pela API.
- `POST /pix/callback` é público, porque simula a chamada de um PSP. Um PSP real precisaria assinar o callback.
