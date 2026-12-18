<?php

return [
    // Fila (Horizon) das entregas.
    'queue' => env('WEBHOOKS_QUEUE', 'webhooks'),

    // Timeout da requisição HTTP ao cliente, em segundos.
    'timeout' => (int) env('WEBHOOKS_TIMEOUT', 10),

    // Tentativas por entrega (a primeira conta). Esgotadas, a entrega vai para o dead-letter (`dead`).
    'max_attempts' => (int) env('WEBHOOKS_MAX_ATTEMPTS', 6),

    // Backoff exponencial: espera = base * 2^(tentativa-1), limitada a `backoff_max` (segundos).
    // Com base 30: 30s, 1m, 2m, 4m, 8m...
    'backoff_base' => (int) env('WEBHOOKS_BACKOFF_BASE', 30),
    'backoff_max' => (int) env('WEBHOOKS_BACKOFF_MAX', 3600),

    // Tempo que uma entrega fica reservada a um worker; evita envio duplicado pelo varredor.
    'lease_seconds' => (int) env('WEBHOOKS_LEASE_SECONDS', 120),

    // Exigir URLs https e bloquear hosts privados/loopback (proteção contra SSRF). Desligue só em dev.
    'require_https' => (bool) env('WEBHOOKS_REQUIRE_HTTPS', true),
    'allow_private_hosts' => (bool) env('WEBHOOKS_ALLOW_PRIVATE_HOSTS', false),

    // Eventos por lote do varredor `webhooks:dispatch-due`.
    'batch_size' => (int) env('WEBHOOKS_BATCH_SIZE', 200),
];
