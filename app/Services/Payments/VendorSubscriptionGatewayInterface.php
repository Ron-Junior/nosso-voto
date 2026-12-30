<?php

namespace App\Services\Payments;

use App\Models\VendorSubscription;
use App\Services\Payments\Data\SubscriptionCheckoutResult;

interface VendorSubscriptionGatewayInterface
{
    public function driver(): string;

    public function provider(): string;

    /**
     * @param  array<string, mixed>  $customerData
     * @param  array{success_url: string, cancel_url: string, expired_url: string}  $callbacks
     */
    public function createRecurringCardCheckout(
        VendorSubscription $subscription,
        array $customerData,
        array $callbacks,
    ): SubscriptionCheckoutResult;

    /**
     * @return array<string, mixed>
     */
    public function fetchCheckout(string $checkoutId): array;

    /**
     * @return array<string, mixed>
     */
    public function fetchSubscription(string $subscriptionId): array;

    /**
     * @return array<string, mixed>
     */
    public function fetchSubscriptionPayments(string $subscriptionId): array;

    public function cancelSubscription(string $subscriptionId): void;
}
