<?php

return [
    // SIMULAÇÃO: nenhuma integração com PSP ou com o Banco Central. Nada aqui move dinheiro real.
    'merchant_name' => env('PIX_MERCHANT_NAME', 'PAYMENTS LEDGER API'), // até 25 caracteres
    'merchant_city' => env('PIX_MERCHANT_CITY', 'SAO PAULO'), // até 15 caracteres

    // Host fictício usado na URL do payload dinâmico (campo 26/25 do BR Code).
    'location_host' => env('PIX_LOCATION_HOST', 'pix.simulado.example'),

    // Validade do QR code, em segundos.
    'expires_in' => (int) env('PIX_EXPIRES_IN', 3600),

    // Liga o endpoint que simula o pagamento feito pelo cliente no app do banco.
    'simulation_enabled' => (bool) env('PIX_SIMULATION_ENABLED', true),
];
