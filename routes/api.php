<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\WebhookController;

Route::get('/health', [HealthController::class, 'status']);
Route::post('/webhook', [WebhookController::class, 'handle']);
