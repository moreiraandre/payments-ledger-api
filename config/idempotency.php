<?php

return [
    // Por quanto tempo uma chave (e a resposta guardada) vale, em horas.
    'ttl_hours' => (int) env('IDEMPOTENCY_TTL_HOURS', 24),
];
