<?php

namespace App\Jobs;

use App\Exceptions\GiftQuotaExhaustedException;
use App\Models\GiftPurchase;
use App\Models\VendorVerificationOrder;
use App\Services\GiftWalletService;
use App\Services\Payments\MercadoPagoPaymentGateway;
use App\Services\VendorVerificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReconcilePendingPaymentsJob implements ShouldQueue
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

    public function handle(
        MercadoPagoPaymentGateway $gateway,
        GiftWalletService $giftWalletService,
        VendorVerificationService $vendorVerificationService,
    ): void {
        $now = now();
        $windowStart = $now->copy()->subHours(24);
        $windowEnd = $now->copy()->subMinutes(10);
        $hasMercadoPagoToken = filled(config('services.payments.mercadopago.access_token'));
        $reconciledOrderIds = [];
        $reconciledPurchaseIds = [];

        if ($hasMercadoPagoToken) {
            VendorVerificationOrder::query()
                ->where('status', VendorVerificationOrder::STATUS_PENDING)
                ->where('gateway_provider', VendorVerificationOrder::PROVIDER_MERCADOPAGO)
                ->whereNotNull('gateway_transaction_id')
                ->where('gateway_transaction_id', '<>', '')
                ->whereBetween('created_at', [$windowStart, $windowEnd])
                ->orderBy('id')
                ->chunkById(50, function ($orders) use ($vendorVerificationService, &$reconciledOrderIds): void {
                    foreach ($orders as $order) {
                        $reconciledOrderIds[$order->id] = true;

                        try {
                            $vendorVerificationService->refreshOrderStatus($order);
                        } catch (Throwable $exception) {
                            Log::warning('Falha ao reconciliar pedido pendente de verificação no Mercado Pago.', [
                                'order_id' => $order->id,
                                'error' => $exception->getMessage(),
                            ]);
                        }
                    }
                });

            GiftPurchase::query()
                ->where('status', GiftPurchase::STATUS_PENDING)
                ->where('gateway_provider', GiftPurchase::PROVIDER_MERCADOPAGO)
                ->whereNotNull('gateway_transaction_id')
                ->where('gateway_transaction_id', '<>', '')
                ->whereBetween('created_at', [$windowStart, $windowEnd])
                ->orderBy('id')
                ->chunkById(50, function ($purchases) use ($gateway, $giftWalletService, &$reconciledPurchaseIds): void {
                    foreach ($purchases as $purchase) {
                        $reconciledPurchaseIds[$purchase->id] = true;

                        try {
                            $result = $gateway->fetchPaymentStatus((string) $purchase->gateway_transaction_id);
                            $giftWalletService->applyPaymentResult($purchase, $result);
                        } catch (GiftQuotaExhaustedException $exception) {
                            Log::warning('Reconciliação encontrou pagamento aprovado com cota esgotada.', [
                                'purchase_id' => $purchase->id,
                                'gift_item_id' => $purchase->gift_item_id,
                                'error' => $exception->getMessage(),
                            ]);
                        } catch (Throwable $exception) {
                            Log::warning('Falha ao reconciliar compra de presente pendente no Mercado Pago.', [
                                'purchase_id' => $purchase->id,
                                'error' => $exception->getMessage(),
                            ]);
                        }
                    }
                });
        }

        VendorVerificationOrder::query()
            ->where('status', VendorVerificationOrder::STATUS_PENDING)
            ->where('payment_method', VendorVerificationOrder::METHOD_PIX)
            ->whereNotNull('pix_expires_at')
            ->where('pix_expires_at', '<=', $now)
            ->orderBy('id')
            ->chunkById(50, function ($orders) use ($vendorVerificationService, $hasMercadoPagoToken, $reconciledOrderIds): void {
                foreach ($orders as $order) {
                    if (
                        $hasMercadoPagoToken
                        && $order->gateway_provider === VendorVerificationOrder::PROVIDER_MERCADOPAGO
                        && filled($order->gateway_transaction_id)
                        && ! isset($reconciledOrderIds[$order->id])
                    ) {
                        try {
                            $order = $vendorVerificationService->refreshOrderStatus($order);
                        } catch (Throwable $exception) {
                            Log::warning('Falha ao reconciliar pedido Pix vencido antes de expirar.', [
                                'order_id' => $order->id,
                                'error' => $exception->getMessage(),
                            ]);
                        }
                    }

                    if ($order->isPending()) {
                        $vendorVerificationService->markOrderFailed($order, 'expired', 'pix_expired');
                    }
                }
            });

        GiftPurchase::query()
            ->where('status', GiftPurchase::STATUS_PENDING)
            ->where('payment_method', GiftPurchase::METHOD_PIX)
            ->where('created_at', '<=', $windowStart)
            ->orderBy('id')
            ->chunkById(50, function ($purchases) use ($gateway, $giftWalletService, $hasMercadoPagoToken, $reconciledPurchaseIds): void {
                foreach ($purchases as $purchase) {
                    if (
                        $hasMercadoPagoToken
                        && $purchase->gateway_provider === GiftPurchase::PROVIDER_MERCADOPAGO
                        && filled($purchase->gateway_transaction_id)
                        && ! isset($reconciledPurchaseIds[$purchase->id])
                    ) {
                        try {
                            $result = $gateway->fetchPaymentStatus((string) $purchase->gateway_transaction_id);
                            $purchase = $giftWalletService->applyPaymentResult($purchase, $result);
                        } catch (GiftQuotaExhaustedException $exception) {
                            Log::warning('Reconciliação de Pix vencido encontrou cota esgotada.', [
                                'purchase_id' => $purchase->id,
                                'gift_item_id' => $purchase->gift_item_id,
                                'error' => $exception->getMessage(),
                            ]);
                        } catch (Throwable $exception) {
                            Log::warning('Falha ao reconciliar presente Pix vencido antes de expirar.', [
                                'purchase_id' => $purchase->id,
                                'error' => $exception->getMessage(),
                            ]);
                        }
                    }

                    if ($purchase->isPending()) {
                        $giftWalletService->markPurchaseFailed($purchase, 'expired', 'pix_expired');
                    }
                }
            });
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Falha definitiva na rotina de reconciliação de pagamentos pendentes.', [
            'error' => $exception?->getMessage(),
        ]);
    }
}
