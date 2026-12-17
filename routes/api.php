<?php

use App\Enums\ChargeStatus;
use App\Http\Controllers\ChargeController;
use App\Http\Controllers\ChargeTransitionController;
use Illuminate\Support\Facades\Route;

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
