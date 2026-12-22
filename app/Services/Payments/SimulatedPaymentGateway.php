<?php

namespace App\Services\Payments;

use App\Models\GiftPurchase;
use App\Models\VendorVerificationOrder;
use App\Services\GiftWalletService;
use App\Services\Payments\Data\InstallmentOption;
use App\Services\Payments\Data\PaymentResult;
use App\Support\CpfValidator;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SimulatedPaymentGateway implements PaymentGatewayInterface, VendorBillingGatewayInterface
{
    public function driver(): string
    {
        return 'simulated';
    }

    public function provider(): string
    {
        return GiftPurchase::PROVIDER_SIMULATED;
    }

    /**
     * @return list<InstallmentOption>
     */
    public function calculateInstallments(float $basePrice, ?string $bin = null): array
    {
        return InstallmentCalculator::calculate($basePrice);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createCardPayment(GiftPurchase $purchase, array $payload): PaymentResult
    {
        $cardToken = trim((string) ($payload['card_token'] ?? ''));

        if ($cardToken === '' || preg_match('/^\d{13,19}$/', $cardToken) === 1) {
            throw new InvalidArgumentException('Não foi possível validar os dados do cartão. Tente novamente.');
        }

        $installments = max(1, (int) ($payload['installments'] ?? 1));
        $option = InstallmentCalculator::forInstallmentCount((float) $purchase->gross_amount, $installments);

        if ($option === null) {
            throw new InvalidArgumentException('Quantidade de parcelas indisponível para o valor deste presente.');
        }

        $scenario = strtolower(trim((string) ($payload['simulated_scenario'] ?? 'approved')));

        [$status, $statusDetail] = match ($scenario) {
            'in_process' => ['in_process', 'pending_contingency'],
            'rejected' => ['rejected', 'cc_rejected_insufficient_amount'],
            default => ['approved', 'accredited'],
        };

        $brand = strtolower(trim((string) ($payload['card_brand'] ?? $payload['payment_method_id'] ?? 'visa')));
        $brand = $brand !== '' ? Str::substr(preg_replace('/[^a-z0-9_-]/', '', $brand) ?? 'visa', 0, 32) : 'visa';

        $lastFourDigits = preg_replace('/\D/', '', (string) ($payload['card_last_four'] ?? '')) ?? '';
        $lastFour = strlen($lastFourDigits) === 4 ? $lastFourDigits : '4242';

        return new PaymentResult(
            provider: $this->provider(),
            transactionId: 'sim_card_'.Str::lower(Str::random(20)),
            status: $status,
            statusDetail: $statusDetail,
            installments: $option->installments,
            installmentAmount: $option->installmentAmount,
            interestAmount: $option->interestAmount,
            buyerTotalAmount: $option->totalAmount,
            cardBrand: $brand,
            cardLastFour: $lastFour,
            externalReference: (string) $purchase->id,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createPixPayment(GiftPurchase $purchase, array $payload = []): PaymentResult
    {
        $grossAmount = round((float) $purchase->gross_amount, 2);
        $transactionId = filled($purchase->gateway_transaction_id)
            ? (string) $purchase->gateway_transaction_id
            : 'sim_pix_'.Str::lower(Str::random(20));

        $purchase->gateway_transaction_id = $transactionId;
        $pixPayload = app(GiftWalletService::class)->generatePixPayload($purchase);

        return new PaymentResult(
            provider: $this->provider(),
            transactionId: $transactionId,
            status: 'pending',
            statusDetail: 'pending_waiting_transfer',
            installments: 1,
            installmentAmount: $grossAmount,
            interestAmount: 0.0,
            buyerTotalAmount: $grossAmount,
            pixQrCode: $pixPayload,
            pixQrCodeBase64: null,
            externalReference: (string) $purchase->id,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createVendorVerificationPixPayment(VendorVerificationOrder $order, array $payload = []): PaymentResult
    {
        $amount = round((float) $order->amount, 2);
        $transactionId = filled($order->gateway_transaction_id)
            ? (string) $order->gateway_transaction_id
            : 'sim_verif_pix_'.Str::lower(Str::random(20));

        $amountFormatted = number_format($amount, 2, '.', '');
        $reference = Str::upper(Str::substr(preg_replace('/[^a-zA-Z0-9]/', '', $transactionId) ?? 'VERIF', 0, 20));
        $pixPayload = "00020126580014BR.GOV.BCB.PIX0136nossovoto-verificado-simulado-{$order->id}520400005303986540".sprintf('%02d', strlen($amountFormatted)).$amountFormatted.'5802BR5910NOSSO VOTO6009SAO PAULO62'.sprintf('%02d', 4 + strlen($reference)).'05'.sprintf('%02d', strlen($reference)).$reference.'6304SIMU';

        return new PaymentResult(
            provider: $this->provider(),
            transactionId: $transactionId,
            status: 'pending',
            statusDetail: 'pending_waiting_transfer',
            installments: 1,
            installmentAmount: $amount,
            interestAmount: 0.0,
            buyerTotalAmount: $amount,
            pixQrCode: $pixPayload,
            pixQrCodeBase64: null,
            externalReference: $order->externalReference(),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createVendorVerificationCardPayment(VendorVerificationOrder $order, array $payload): PaymentResult
    {
        $cardToken = trim((string) ($payload['card_token'] ?? ''));

        if ($cardToken === '' || preg_match('/^\d{13,19}$/', $cardToken) === 1) {
            throw new InvalidArgumentException('Não foi possível validar os dados do cartão. Tente novamente.');
        }

        $cpfDigits = CpfValidator::digits((string) ($payload['payer_cpf'] ?? ''));

        if (! CpfValidator::isValid($cpfDigits)) {
            throw new InvalidArgumentException('Informe um CPF válido para o pagamento no cartão.');
        }

        $payerEmail = trim((string) ($payload['payer_email'] ?? $order->payer_email ?? ''));

        if ($payerEmail === '' || filter_var($payerEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Informe um e-mail válido para o pagamento no cartão.');
        }

        $scenario = strtolower(trim((string) ($payload['simulated_scenario'] ?? 'approved')));

        [$status, $statusDetail] = match ($scenario) {
            'in_process' => ['in_process', 'pending_contingency'],
            'rejected' => ['rejected', 'cc_rejected_insufficient_amount'],
            default => ['approved', 'accredited'],
        };

        $brand = strtolower(trim((string) ($payload['card_brand'] ?? $payload['payment_method_id'] ?? 'visa')));
        $brand = $brand !== '' ? Str::substr(preg_replace('/[^a-z0-9_-]/', '', $brand) ?? 'visa', 0, 32) : 'visa';

        $lastFourDigits = preg_replace('/\D/', '', (string) ($payload['card_last_four'] ?? '')) ?? '';
        $lastFour = strlen($lastFourDigits) === 4 ? $lastFourDigits : '4242';
        $amount = round((float) $order->amount, 2);

        return new PaymentResult(
            provider: $this->provider(),
            transactionId: 'sim_verif_card_'.Str::lower(Str::random(20)),
            status: $status,
            statusDetail: $statusDetail,
            installments: 1,
            installmentAmount: $amount,
            interestAmount: 0.0,
            buyerTotalAmount: $amount,
            cardBrand: $brand,
            cardLastFour: $lastFour,
            externalReference: $order->externalReference(),
        );
    }

    public function fetchPaymentStatus(string $transactionId): PaymentResult
    {
        $purchase = GiftPurchase::query()
            ->where('gateway_transaction_id', $transactionId)
            ->first();

        if ($purchase !== null) {
            $status = $purchase->gateway_status ?: match ($purchase->status) {
                GiftPurchase::STATUS_PAID => 'approved',
                GiftPurchase::STATUS_FAILED => 'rejected',
                default => 'pending',
            };

            return new PaymentResult(
                provider: $purchase->gateway_provider ?: $this->provider(),
                transactionId: (string) $purchase->gateway_transaction_id,
                status: $status,
                statusDetail: $purchase->gateway_status_detail,
                installments: max(1, (int) $purchase->installments),
                installmentAmount: (float) ($purchase->installment_amount ?? $purchase->gross_amount),
                interestAmount: (float) $purchase->installment_interest_amount,
                buyerTotalAmount: (float) $purchase->buyer_total_amount,
                cardBrand: $purchase->card_brand,
                cardLastFour: $purchase->card_last_four,
                pixQrCode: $purchase->pix_qr_code,
                pixQrCodeBase64: $purchase->pix_qr_code_base64,
                externalReference: (string) $purchase->id,
            );
        }

        $order = VendorVerificationOrder::query()
            ->where('gateway_transaction_id', $transactionId)
            ->firstOrFail();

        $status = $order->gateway_status ?: match ($order->status) {
            VendorVerificationOrder::STATUS_PAID => 'approved',
            VendorVerificationOrder::STATUS_FAILED, VendorVerificationOrder::STATUS_CANCELLED, VendorVerificationOrder::STATUS_EXPIRED => 'rejected',
            default => 'pending',
        };

        $amount = round((float) $order->amount, 2);

        return new PaymentResult(
            provider: $order->gateway_provider ?: $this->provider(),
            transactionId: (string) $order->gateway_transaction_id,
            status: $status,
            statusDetail: $order->gateway_status_detail,
            installments: 1,
            installmentAmount: $amount,
            interestAmount: 0.0,
            buyerTotalAmount: $amount,
            cardBrand: $order->card_brand,
            cardLastFour: $order->card_last_four,
            pixQrCode: $order->pix_qr_code,
            pixQrCodeBase64: $order->pix_qr_code_base64,
            externalReference: $order->externalReference(),
        );
    }
}
