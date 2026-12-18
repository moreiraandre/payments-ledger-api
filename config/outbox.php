<?php

return [
    // Fila (Horizon) do caminho rápido de publicação.
    'queue' => env('OUTBOX_QUEUE', 'outbox'),

    // Eventos por lote do varredor (`outbox:publish`).
    'batch_size' => (int) env('OUTBOX_BATCH_SIZE', 100),

    // Depois de N falhas de publicação o evento vira `failed` e sai da fila de pendentes.
    'max_attempts' => (int) env('OUTBOX_MAX_ATTEMPTS', 10),
];
