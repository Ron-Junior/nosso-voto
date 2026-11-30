<?php

use App\Http\Controllers\Api\InspirationClipController;
use App\Http\Controllers\Api\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

Route::match(['POST', 'OPTIONS'], '/v1/inspirations/clip', InspirationClipController::class)
    ->name('api.inspirations.clip');

Route::post('/v1/webhooks/payments/{provider}', PaymentWebhookController::class)
    ->name('api.webhooks.payments');
