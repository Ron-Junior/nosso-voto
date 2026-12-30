<?php

namespace App\Jobs;

use App\Models\VendorSubscription;
use App\Services\VendorSubscriptionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReconcileVendorSubscriptionsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct()
    {
        $this->onQueue('default');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(VendorSubscriptionService $subscriptionService): void
    {
        $now = now();

        // 1. Checkouts pendentes antigos (> 65 min)
        VendorSubscription::query()
            ->where('status', VendorSubscription::STATUS_PENDING)
            ->where('created_at', '<=', $now->copy()->subMinutes(65))
            ->orderBy('id')
            ->chunkById(50, function ($subscriptions) use ($subscriptionService): void {
                foreach ($subscriptions as $subscription) {
                    try {
                        $subscriptionService->reconcileSubscription($subscription);
                    } catch (Throwable $exception) {
                        Log::warning('Falha ao reconciliar checkout pendente de assinatura do Perfil Verificado.', [
                            'vendor_subscription_id' => $subscription->id,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                }
            });

        // 2. Assinaturas em carência vencida (past_due)
        VendorSubscription::query()
            ->where('status', VendorSubscription::STATUS_PAST_DUE)
            ->whereNotNull('grace_period_ends_at')
            ->where('grace_period_ends_at', '<=', $now)
            ->orderBy('id')
            ->chunkById(50, function ($subscriptions) use ($subscriptionService): void {
                foreach ($subscriptions as $subscription) {
                    try {
                        $subscriptionService->reconcileSubscription($subscription);
                    } catch (Throwable $exception) {
                        Log::warning('Falha ao reconciliar assinatura em atraso do Perfil Verificado.', [
                            'vendor_subscription_id' => $subscription->id,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                }
            });

        // 3. Assinaturas canceladas cujo período já pago expirou
        VendorSubscription::query()
            ->where('status', VendorSubscription::STATUS_CANCELLED)
            ->whereNotNull('current_period_ends_at')
            ->where('current_period_ends_at', '<=', $now)
            ->orderBy('id')
            ->chunkById(50, function ($subscriptions) use ($subscriptionService): void {
                foreach ($subscriptions as $subscription) {
                    try {
                        $subscriptionService->reconcileSubscription($subscription);
                    } catch (Throwable $exception) {
                        Log::warning('Falha ao expirar assinatura cancelada do Perfil Verificado.', [
                            'vendor_subscription_id' => $subscription->id,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                }
            });
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Falha definitiva na rotina de reconciliação de assinaturas do Perfil Verificado.', [
            'error' => $exception?->getMessage(),
        ]);
    }
}
