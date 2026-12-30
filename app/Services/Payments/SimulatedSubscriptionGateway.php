<?php

namespace App\Services\Payments;

use App\Models\VendorSubscription;
use App\Services\Payments\Data\SubscriptionCheckoutResult;
use Illuminate\Support\Str;

class SimulatedSubscriptionGateway implements VendorSubscriptionGatewayInterface
{
    public function driver(): string
    {
        return VendorSubscription::PROVIDER_SIMULATED;
    }

    public function provider(): string
    {
        return VendorSubscription::PROVIDER_SIMULATED;
    }

    /**
     * @param  array<string, mixed>  $customerData
     * @param  array{success_url: string, cancel_url: string, expired_url: string}  $callbacks
     */
    public function createRecurringCardCheckout(
        VendorSubscription $subscription,
        array $customerData,
        array $callbacks,
    ): SubscriptionCheckoutResult {
        $checkoutId = 'chk_sim_'.Str::lower(Str::random(18));
        $baseUrl = (string) config('services.payments.asaas.checkout_base_url', 'https://sandbox.asaas.com');

        return new SubscriptionCheckoutResult(
            provider: VendorSubscription::PROVIDER_SIMULATED,
            checkoutId: $checkoutId,
            checkoutUrl: rtrim($baseUrl, '/').'/c/'.$checkoutId,
            status: 'ACTIVE',
            raw: [
                'id' => $checkoutId,
                'externalReference' => $subscription->externalReference(),
                'status' => 'ACTIVE',
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchCheckout(string $checkoutId): array
    {
        return [
            'id' => $checkoutId,
            'status' => 'ACTIVE',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchSubscription(string $subscriptionId): array
    {
        return [
            'id' => $subscriptionId,
            'status' => 'ACTIVE',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchSubscriptionPayments(string $subscriptionId): array
    {
        return [
            'data' => [],
        ];
    }

    public function cancelSubscription(string $subscriptionId): void
    {
        // Simulated gateway has no external subscription to cancel.
    }
}
