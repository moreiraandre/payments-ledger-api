<?php

return [
    // Requisições por minuto de cada API key, conforme o plano.
    'rate_limits' => [
        'free' => (int) env('API_RATE_LIMIT_FREE', 60),
        'pro' => (int) env('API_RATE_LIMIT_PRO', 600),
        'enterprise' => (int) env('API_RATE_LIMIT_ENTERPRISE', 6000),
    ],
];
