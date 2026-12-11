<?php

namespace App\Services\Payments;

use App\Models\GiftPurchase;
use App\Services\Payments\Data\InstallmentOption;
use App\Services\Payments\Data\PaymentResult;

interface PaymentGatewayInterface
{
    public function driver(): string;

    public function provider(): string;

    /**
     * @return list<InstallmentOption>
     */
    public function calculateInstallments(float $basePrice, ?string $bin = null): array;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createCardPayment(GiftPurchase $purchase, array $payload): PaymentResult;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createPixPayment(GiftPurchase $purchase, array $payload = []): PaymentResult;

    public function fetchPaymentStatus(string $transactionId): PaymentResult;
}

