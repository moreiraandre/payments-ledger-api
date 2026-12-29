# ADR 0004: Entrega de webhooks

- Status: aceito
- Data: 2026-12-18

## Contexto

O destino é um sistema de terceiros: pode estar lento, fora do ar, ou a URL cadastrada pode apontar para a rede interna. O receptor precisa saber que a mensagem veio desta API.

## Decisão

- Cada par endpoint + evento vira uma **entrega** própria (única no banco), com o log de cada tentativa.
- O corpo é assinado com HMAC-SHA256 sobre timestamp + corpo, com um segredo por endpoint.
- Falhas são reagendadas com backoff exponencial; esgotadas as tentativas, a entrega vai para `dead` e só volta por reenvio manual.
- Antes de enviar, o worker reserva a entrega (`locked_until`), para o job e o varredor `webhooks:dispatch-due` não enviarem juntos.
- Contra SSRF: redirecionamentos não são seguidos e hosts privados ou reservados são bloqueados; `https` é exigido no cadastro. As duas exigências podem ser desligadas em desenvolvimento.

## Consequências

- Um endpoint com problema não atrasa a publicação dos eventos nem as entregas dos outros endpoints.
- A entrega é pelo menos uma vez; o receptor deduplica por `Webhook-Id` e não deve presumir ordem.
- A checagem de host resolve o DNS antes da requisição, então não cobre um DNS que mude de resposta entre as duas (DNS rebinding).
