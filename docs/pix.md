# Pix simulado

> **Isto é uma simulação.** Não há integração com PSP, com o Banco Central nem com o SPI. Nenhum dinheiro
> real se move, e o BR Code gerado **não é pagável** num app de banco (a URL do campo 26/25 é fictícia). O objetivo
> é demonstrar o fluxo e o formato do payload.

## Fluxo

```
POST /charges                              -> cobrança pending (BRL)
POST /charges/{id}/pix                     -> BR Code copia e cola + QR code (SVG)
POST /charges/{id}/pix/simulate-payment    -> "cliente paga": dispara o callback
        └─ equivale a POST /pix/callback {txid, amount, end_to_end_id}
              └─ cobrança authorized -> captured (lançamento no ledger)
                    └─ eventos charge.authorized e charge.captured -> outbox -> webhooks assinados
```

```bash
ID=$(curl -s -X POST localhost:8000/charges -H 'Content-Type: application/json' \
  -d '{"amount":2500,"currency":"BRL"}' | jq -r .data.id)
curl -s -X POST localhost:8000/charges/$ID/pix | jq '{brcode: .data.brcode, status: .data.status}'
curl -s -X POST localhost:8000/charges/$ID/pix/simulate-payment | jq .data.status   # "paid"
```

## BR Code (EMV QRCPS-MPM)

Payload dinâmico de uso único. Cada campo é TLV: `id(2) + tamanho(2) + valor`.

| Campo | Conteúdo |
| --- | --- |
| `00` | `01` (versão do payload) |
| `01` | `12` (uso único) |
| `26` | Informações da conta: `00 = br.gov.bcb.pix`, `25 = <host>/cob/<txid>` |
| `52` | `0000` (MCC) |
| `53` | `986` (BRL) |
| `54` | Valor com ponto decimal, calculado a partir de centavos inteiros (sem float) |
| `58` | `BR` |
| `59` | Nome do recebedor (ASCII maiúsculo, até 25) |
| `60` | Cidade (ASCII maiúsculo, até 15) |
| `62` | `05 = <txid>` (até 25 alfanuméricos) |
| `63` | `04` + CRC16 |

**CRC16:** CRC-16/CCITT-FALSE (polinômio `0x1021`, inicial `0xFFFF`) calculado sobre todo o payload, incluindo
`6304`, em 4 hexadecimais maiúsculos. Os testes validam o algoritmo com os vetores de referência
(`"123456789"` → `29B1`), cruzam com uma implementação independente e conferem que qualquer adulteração do
payload invalida o CRC.

## Regras

- Só cobranças `pending` em **BRL**.
- Um Pix por cobrança. Gerar de novo devolve o mesmo; se expirou sem pagamento (`PIX_EXPIRES_IN`, 1h), é renovado.
- O callback exige o **valor exato** da cobrança (422 `pix_amount_mismatch`) e QR não expirado (409 `pix_expired`).
- Idempotente: o mesmo `end_to_end_id` repetido devolve o pagamento já confirmado sem novo lançamento. Outro
  `end_to_end_id` para um Pix já pago retorna 409 `pix_already_paid`.
- `POST /pix/callback` **não é autenticado** nesta simulação; um PSP real assinaria a requisição.
- `PIX_SIMULATION_ENABLED=false` desliga o endpoint `simulate-payment`.
