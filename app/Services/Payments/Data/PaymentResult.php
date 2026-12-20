<?php

namespace App\Services\Payments\Data;

readonly class PaymentResult
{
    public function __construct(
        public string $provider,
        public string $transactionId,
        public string $status,
        public ?string $statusDetail = null,
        public int $installments = 1,
        public float $installmentAmount = 0.0,
        public float $interestAmount = 0.0,
        public float $buyerTotalAmount = 0.0,
        public ?string $cardBrand = null,
        public ?string $cardLastFour = null,
        public ?string $pixQrCode = null,
        public ?string $pixQrCodeBase64 = null,
        public ?string $externalReference = null,
    ) {}

    public function isApproved(): bool
    {
        return in_array(strtolower($this->status), ['approved', 'paid', 'accredited'], true);
    }

    public function isRejected(): bool
    {
        return in_array(strtolower($this->status), ['rejected', 'cancelled', 'refunded', 'charged_back', 'failed'], true);
    }

    public function isPending(): bool
    {
        return ! $this->isApproved() && ! $this->isRejected();
    }
}
