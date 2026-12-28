# Webhooks

A API envia um `POST` JSON para as URLs cadastradas sempre que uma cobrança muda de estado.

## Cadastro

```bash
curl -X POST localhost:8000/webhook-endpoints -H 'Content-Type: application/json' \
  -d '{"url":"https://example.com/hooks","events":["charge.captured","charge.refunded"]}'
```

A resposta traz o `secret` (`whsec_...`) em `meta.secret`, **uma única vez**. Guarde-o: é a chave HMAC das assinaturas.
Sem `events`, o endpoint recebe tudo (`*`). Tipos: `charge.created`, `charge.authorized`,
`charge.captured`, `charge.refunded`, `charge.failed`.

## O que o cliente recebe

```
POST /hooks HTTP/1.1
Content-Type: application/json
Webhook-Id: 0198c0a6-...            # id do evento; use para deduplicar
Webhook-Event: charge.captured
X-Correlation-ID: 0198c0b1-...      # id da requisição que originou o evento; útil para suporte
Webhook-Timestamp: 1766145600
Webhook-Signature: t=1766145600,v1=5257a869e7ecebeda32affa62cdca3fa51cad7e77a0e56ff536d0ce8e108d8bd

{"id":"0198c0a6-...","type":"charge.captured","created_at":"2026-12-19T12:00:00+00:00","data":{"charge":{...},"transition":{...}}}
```

Responda **2xx** em até 10 segundos. Qualquer outra coisa (inclusive redirecionamentos, que não são seguidos)
conta como falha.

## Como validar a assinatura

A assinatura é `HMAC-SHA256(secret, "{t}.{corpo bruto}")` em hexadecimal, onde `t` é o valor do header
`Webhook-Signature`. Passos:

1. Leia o **corpo bruto** da requisição (antes de qualquer parse de JSON: re-serializar muda os bytes).
2. Extraia `t` e `v1` do header `Webhook-Signature`.
3. Calcule `HMAC-SHA256(secret, t + "." + corpo)` e compare com `v1` em **tempo constante**.
4. Rejeite se `|agora - t| > 5 minutos` (proteção contra replay).
5. Deduplique pelo `Webhook-Id`: a entrega é "pelo menos uma vez".

### PHP

```php
$body = file_get_contents('php://input');
parse_str(str_replace(',', '&', $_SERVER['HTTP_WEBHOOK_SIGNATURE']), $sig); // t, v1
$expected = hash_hmac('sha256', $sig['t'].'.'.$body, $secret);

if (! hash_equals($expected, $sig['v1']) || abs(time() - (int) $sig['t']) > 300) {
    http_response_code(400);
    exit;
}
```

### Node.js

```js
const crypto = require('crypto');

function verify(rawBody, header, secret) {
  const { t, v1 } = Object.fromEntries(header.split(',').map((p) => p.split('=')));
  const expected = crypto.createHmac('sha256', secret).update(`${t}.${rawBody}`).digest('hex');
  const ok = expected.length === v1.length && crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(v1));
  return ok && Math.abs(Date.now() / 1000 - Number(t)) <= 300;
}
```

### Python

```python
import hmac, hashlib, time

def verify(raw_body: bytes, header: str, secret: str) -> bool:
    parts = dict(p.split("=", 1) for p in header.split(","))
    expected = hmac.new(secret.encode(), f"{parts['t']}.".encode() + raw_body, hashlib.sha256).hexdigest()
    return hmac.compare_digest(expected, parts["v1"]) and abs(time.time() - int(parts["t"])) <= 300
```

## Retry, backoff e dead-letter

Falhou? A entrega é refeita com backoff exponencial: `30s × 2^(tentativa-1)`, limitado a 1h
(30s, 1m, 2m, 4m, 8m...). São 6 tentativas por padrão (`WEBHOOKS_MAX_ATTEMPTS`). Esgotadas, a entrega fica
`dead` (dead-letter) e deixa de ser tentada, até alguém reenviá-la.

| Status | Significado |
| --- | --- |
| `pending` | Aguardando envio ou a próxima tentativa (`next_attempt_at`) |
| `delivered` | O cliente respondeu 2xx |
| `dead` | Tentativas esgotadas |

## Acompanhamento e reenvio manual

- `GET /webhook-deliveries?status=dead` lista entregas (filtros `status`, `endpoint_id`, `per_page`).
- `GET /webhook-deliveries/{id}` mostra a entrega com o **log de todas as tentativas**: status HTTP,
  corpo da resposta (primeiros 1000 caracteres), erro e duração.
- `POST /webhook-deliveries/{id}/resend` recoloca uma entrega `delivered` ou `dead` na fila, com as
  tentativas zeradas. O log anterior é mantido. Uma entrega ainda `pending` retorna 409.

## Segurança

- URLs devem ser `https` e não podem apontar para loopback, redes privadas ou link-local (SSRF). Em dev,
  `WEBHOOKS_REQUIRE_HTTPS=false` e `WEBHOOKS_ALLOW_PRIVATE_HOSTS=true` (já no `.env.example`).
- O segredo é guardado criptografado e nunca é listado.
