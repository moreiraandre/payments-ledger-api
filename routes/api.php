<?php

use App\Http\Controllers\ChargeController;
use Illuminate\Support\Facades\Route;

Route::get('/charges', [ChargeController::class, 'index']);
Route::post('/charges', [ChargeController::class, 'store']);
Route::get('/charges/{charge}', [ChargeController::class, 'show']);
