<?php

use App\Enums\ChargeStatus;
use App\Http\Controllers\ChargeController;
use App\Http\Controllers\ChargeTransitionController;
use App\Http\Controllers\PixController;
use App\Http\Controllers\WebhookDeliveryController;
use App\Http\Controllers\WebhookEndpointController;
use App\Http\Middleware\AuthenticateApiKey;
use Illuminate\Support\Facades\Route;

// Tudo aqui exige API key e conta no rate limit do plano dela.
Route::middleware([AuthenticateApiKey::class, 'throttle:api-key'])->group(function (): void {
    Route::get('/charges', [ChargeController::class, 'index']);
    Route::post('/charges', [ChargeController::class, 'store'])->middleware('idempotent');
    Route::get('/charges/{charge}', [ChargeController::class, 'show']);
    Route::get('/charges/{charge}/transitions', [ChargeTransitionController::class, 'index']);

    // POST /charges/{charge}/authorize | capture | refund | fail
    foreach ([
        'authorize' => ChargeStatus::Authorized,
        'capture' => ChargeStatus::Captured,
        'refund' => ChargeStatus::Refunded,
        'fail' => ChargeStatus::Failed,
    ] as $verb => $status) {
        Route::post("/charges/{charge}/{$verb}", [ChargeTransitionController::class, 'store'])
            ->defaults('to', $status->value)
            ->middleware('idempotent');
    }

    // Webhooks: cadastro de endpoints e acompanhamento/reenvio das entregas.
    Route::get('/webhook-endpoints', [WebhookEndpointController::class, 'index']);
    Route::post('/webhook-endpoints', [WebhookEndpointController::class, 'store']);
    Route::delete('/webhook-endpoints/{endpoint}', [WebhookEndpointController::class, 'destroy']);
    Route::get('/webhook-deliveries', [WebhookDeliveryController::class, 'index']);
    Route::get('/webhook-deliveries/{delivery}', [WebhookDeliveryController::class, 'show']);
    Route::post('/webhook-deliveries/{delivery}/resend', [WebhookDeliveryController::class, 'resend']);

    // Pix SIMULADO (sem PSP real): geração do BR Code, callback de confirmação e simulação do pagamento.
    Route::post('/charges/{charge}/pix', [PixController::class, 'store']);
    Route::get('/charges/{charge}/pix', [PixController::class, 'show']);
    Route::post('/charges/{charge}/pix/simulate-payment', [PixController::class, 'simulatePayment']);
});

// Fora do grupo: quem chama é o PSP (simulado), que não é um cliente da API.
Route::post('/pix/callback', [PixController::class, 'callback']);
