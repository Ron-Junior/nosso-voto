<?php

use App\Http\Controllers\Api\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/v1/webhooks/payments/{provider}', PaymentWebhookController::class)
    ->name('api.webhooks.payments');
