<?php

namespace App\Jobs;

use App\Exceptions\GiftQuotaExhaustedException;
use App\Models\GiftPurchase;
use App\Models\VendorVerificationOrder;
use App\Services\GiftWalletService;
use App\Services\Payments\MercadoPagoPaymentGateway;
use App\Services\VendorVerificationService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessMercadoPagoWebhookJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    public int $uniqueFor = 30;

    public function __construct(
        public readonly string $paymentId,
    ) {
        $this->onQueue('payments');
    }

    public function uniqueId(): string
    {
        return "mp-webhook:{$this->paymentId}";
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 15, 60, 180, 600];
    }

    public function handle(
        MercadoPagoPaymentGateway $gateway,
        GiftWalletService $giftWalletService,
        VendorVerificationService $vendorVerificationService,
    ): void {
        $result = $gateway->fetchPaymentStatus($this->paymentId);

        $verificationOrder = null;
        $verificationOrderId = VendorVerificationService::parseExternalReference($result->externalReference);

        if ($verificationOrderId !== null) {
            $verificationOrder = VendorVerificationOrder::query()->find($verificationOrderId);
        }

        if ($verificationOrder === null) {
            $verificationOrder = VendorVerificationOrder::query()
                ->where('gateway_transaction_id', $result->transactionId)
                ->first();
        }

        if ($verificationOrder !== null) {
            $vendorVerificationService->applyPaymentResult($verificationOrder, $result);

            return;
        }

        $purchase = GiftPurchase::query()
            ->where('gateway_transaction_id', $result->transactionId)
            ->first();

        if ($purchase === null && is_numeric($result->externalReference)) {
            $purchase = GiftPurchase::query()->find((int) $result->externalReference);
        }

        if ($purchase === null) {
            Log::warning('Webhook Mercado Pago recebido para transação não encontrada.', [
                'payment_id' => $this->paymentId,
                'transaction_id' => $result->transactionId,
                'external_reference' => $result->externalReference,
            ]);

            return;
        }

        try {
            $giftWalletService->applyPaymentResult($purchase, $result);
        } catch (GiftQuotaExhaustedException $exception) {
            Log::warning('Pagamento Mercado Pago aprovado para presente com cota esgotada.', [
                'payment_id' => $this->paymentId,
                'purchase_id' => $purchase->id,
                'gift_item_id' => $purchase->gift_item_id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Falha definitiva ao processar webhook oficial do Mercado Pago.', [
            'payment_id' => $this->paymentId,
            'error' => $exception?->getMessage(),
        ]);
    }
}
