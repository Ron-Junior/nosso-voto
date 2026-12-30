<?php

namespace App\Jobs;

use App\Services\Payments\AsaasSubscriptionGateway;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class CancelVendorSubscriptionAtGatewayJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    public function __construct(
        public readonly string $gatewaySubscriptionId,
    ) {
        $this->onQueue('payments');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 120, 300, 600];
    }

    public function handle(AsaasSubscriptionGateway $gateway): void
    {
        $subscriptionId = trim($this->gatewaySubscriptionId);

        if ($subscriptionId === '') {
            return;
        }

        $gateway->cancelSubscription($subscriptionId);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Falha definitiva ao cancelar assinatura do Perfil Verificado no Asaas.', [
            'gateway_subscription_id' => $this->gatewaySubscriptionId,
            'error' => $exception?->getMessage(),
        ]);
    }
}
