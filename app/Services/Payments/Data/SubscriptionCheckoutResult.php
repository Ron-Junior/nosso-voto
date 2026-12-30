<?php

namespace App\Services\Payments\Data;

readonly class SubscriptionCheckoutResult
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $provider,
        public string $checkoutId,
        public string $checkoutUrl,
        public string $status,
        public array $raw = [],
    ) {}
}
