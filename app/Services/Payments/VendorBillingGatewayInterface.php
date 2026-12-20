<?php

namespace App\Services\Payments;

use App\Models\VendorVerificationOrder;
use App\Services\Payments\Data\PaymentResult;

interface VendorBillingGatewayInterface
{
    public function driver(): string;

    public function provider(): string;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createVendorVerificationPixPayment(VendorVerificationOrder $order, array $payload = []): PaymentResult;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createVendorVerificationCardPayment(VendorVerificationOrder $order, array $payload): PaymentResult;

    public function fetchPaymentStatus(string $transactionId): PaymentResult;
}
