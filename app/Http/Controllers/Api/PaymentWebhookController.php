<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\GiftQuotaExhaustedException;
use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Models\GiftPurchase;
use App\Models\VendorVerificationOrder;
use App\Services\GiftWalletService;
use App\Services\Payments\MercadoPagoPaymentGateway;
use App\Services\VendorVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PaymentWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        string $provider,
        GiftWalletService $giftWalletService,
        VendorVerificationService $vendorVerificationService,
        MercadoPagoPaymentGateway $mercadoPagoGateway,
    ): JsonResponse {
        $normalizedProvider = Str::lower(trim($provider));

        if (! in_array($normalizedProvider, GiftPurchase::WEBHOOK_PROVIDERS, true)) {
            return response()->json([
                'message' => 'Provedor de pagamento não suportado.',
            ], 404);
        }

        if (! $this->hasValidSecret($request, $normalizedProvider)) {
            return response()->json([
                'message' => 'Assinatura/token do webhook inválido.',
            ], 401);
        }

        if (
            $normalizedProvider === GiftPurchase::PROVIDER_MERCADOPAGO
            && filled(config('services.payments.mercadopago.access_token'))
        ) {
            return $this->handleOfficialMercadoPagoWebhook(
                $request,
                $giftWalletService,
                $vendorVerificationService,
                $mercadoPagoGateway,
            );
        }

        $verificationOrder = $this->resolveVerificationOrder($request);

        if ($verificationOrder !== null) {
            return $this->handleFallbackVerificationOrderWebhook(
                $request,
                $normalizedProvider,
                $verificationOrder,
                $vendorVerificationService,
            );
        }

        $purchase = $this->resolvePurchase($request, $normalizedProvider);

        if ($purchase === null) {
            return response()->json([
                'message' => 'Transação de presente não encontrada.',
            ], 404);
        }

        if ($this->isRejectedNotification($request, $normalizedProvider)) {
            $statusDetail = (string) (
                $request->input('payment.status_detail')
                ?? $request->input('data.status_detail')
                ?? $request->input('status_detail')
                ?? ''
            );

            $failed = $giftWalletService->markPurchaseFailed(
                $purchase,
                'rejected',
                $statusDetail !== '' ? $statusDetail : null,
            );

            return response()->json([
                'message' => 'Pagamento recusado pelo provedor.',
                'data' => [
                    'purchase_id' => $failed->id,
                    'status' => $failed->status,
                ],
            ], 200);
        }

        if (! $this->isPaidNotification($request, $normalizedProvider)) {
            return response()->json([
                'message' => 'Evento recebido sem confirmação de pagamento.',
                'data' => [
                    'purchase_id' => $purchase->id,
                    'status' => $purchase->status,
                ],
            ], 202);
        }

        try {
            $confirmed = $giftWalletService->confirmPurchase($purchase);
        } catch (GiftQuotaExhaustedException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 409);
        }

        return response()->json([
            'message' => 'Pagamento confirmado com sucesso.',
            'data' => [
                'purchase_id' => $confirmed->id,
                'status' => $confirmed->status,
                'quota_sold' => $confirmed->giftItem?->quota_sold,
                'wallet_balance_available' => (float) ($confirmed->wedding?->wallet_balance_available ?? 0),
            ],
        ], 200);
    }

    private function handleOfficialMercadoPagoWebhook(
        Request $request,
        GiftWalletService $giftWalletService,
        VendorVerificationService $vendorVerificationService,
        MercadoPagoPaymentGateway $mercadoPagoGateway,
    ): JsonResponse {
        $paymentId = trim((string) (
            $request->input('data.id')
            ?? $request->query('data_id')
            ?? $request->query('data.id')
            ?? $request->input('id')
            ?? ''
        ));

        if ($paymentId === '') {
            return response()->json([
                'message' => 'Identificador do pagamento não informado no webhook.',
            ], 400);
        }

        try {
            $result = $mercadoPagoGateway->fetchPaymentStatus($paymentId);
        } catch (PaymentGatewayException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 502);
        }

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
            $updatedOrder = $vendorVerificationService->applyPaymentResult($verificationOrder, $result);

            if ($updatedOrder->isPaid()) {
                return response()->json([
                    'message' => 'Assinatura do Perfil Verificado confirmada com sucesso.',
                    'data' => [
                        'order_id' => $updatedOrder->id,
                        'status' => $updatedOrder->status,
                        'period_ends_at' => $updatedOrder->period_ends_at?->toIso8601String(),
                    ],
                ], 200);
            }

            if ($updatedOrder->isFailed()) {
                return response()->json([
                    'message' => 'Pagamento recusado pelo provedor.',
                    'data' => [
                        'order_id' => $updatedOrder->id,
                        'status' => $updatedOrder->status,
                        'gateway_status' => $updatedOrder->gateway_status,
                    ],
                ], 200);
            }

            return response()->json([
                'message' => 'Evento recebido aguardando aprovação.',
                'data' => [
                    'order_id' => $updatedOrder->id,
                    'status' => $updatedOrder->status,
                    'gateway_status' => $updatedOrder->gateway_status,
                ],
            ], 202);
        }

        $purchase = GiftPurchase::query()
            ->where('gateway_transaction_id', $result->transactionId)
            ->first();

        if ($purchase === null && is_numeric($result->externalReference)) {
            $purchase = GiftPurchase::query()->find((int) $result->externalReference);
        }

        if ($purchase === null) {
            return response()->json([
                'message' => 'Transação de presente não encontrada.',
            ], 404);
        }

        try {
            $updated = $giftWalletService->applyPaymentResult($purchase, $result);
        } catch (GiftQuotaExhaustedException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 409);
        }

        if ($updated->isPaid()) {
            return response()->json([
                'message' => 'Pagamento confirmado com sucesso.',
                'data' => [
                    'purchase_id' => $updated->id,
                    'status' => $updated->status,
                    'quota_sold' => $updated->giftItem?->quota_sold,
                    'wallet_balance_available' => (float) ($updated->wedding?->wallet_balance_available ?? 0),
                ],
            ], 200);
        }

        if ($updated->isFailed()) {
            return response()->json([
                'message' => 'Pagamento recusado pelo provedor.',
                'data' => [
                    'purchase_id' => $updated->id,
                    'status' => $updated->status,
                    'gateway_status' => $updated->gateway_status,
                ],
            ], 200);
        }

        return response()->json([
            'message' => 'Evento recebido aguardando aprovação.',
            'data' => [
                'purchase_id' => $updated->id,
                'status' => $updated->status,
                'gateway_status' => $updated->gateway_status,
            ],
        ], 202);
    }

    private function hasValidSecret(Request $request, string $provider): bool
    {
        if ($provider === GiftPurchase::PROVIDER_ASAAS) {
            $expected = (string) config('services.payments.asaas.webhook_token', '');

            if ($expected === '') {
                return true;
            }

            $provided = (string) ($request->header('asaas-access-token') ?? $request->header('X-Webhook-Token') ?? '');

            return $provided !== '' && hash_equals($expected, $provided);
        }

        $expected = (string) config('services.payments.mercadopago.webhook_secret', '');

        if ($expected === '') {
            return true;
        }

        if ($request->hasHeader('x-signature')) {
            return MercadoPagoPaymentGateway::validateWebhookSignature($request, $expected);
        }

        $provided = (string) ($request->header('x-webhook-secret') ?? $request->header('X-Webhook-Token') ?? '');

        return $provided !== '' && hash_equals($expected, $provided);
    }

    private function handleFallbackVerificationOrderWebhook(
        Request $request,
        string $provider,
        VendorVerificationOrder $order,
        VendorVerificationService $vendorVerificationService,
    ): JsonResponse {
        if ($this->isRejectedNotification($request, $provider)) {
            $statusDetail = (string) (
                $request->input('payment.status_detail')
                ?? $request->input('data.status_detail')
                ?? $request->input('status_detail')
                ?? ''
            );

            $failed = $vendorVerificationService->markOrderFailed(
                $order,
                'rejected',
                $statusDetail !== '' ? $statusDetail : null,
            );

            return response()->json([
                'message' => 'Pagamento recusado pelo provedor.',
                'data' => [
                    'order_id' => $failed->id,
                    'status' => $failed->status,
                ],
            ], 200);
        }

        if (! $this->isPaidNotification($request, $provider)) {
            return response()->json([
                'message' => 'Evento recebido sem confirmação de pagamento.',
                'data' => [
                    'order_id' => $order->id,
                    'status' => $order->status,
                ],
            ], 202);
        }

        $confirmed = $vendorVerificationService->confirmOrder($order);

        return response()->json([
            'message' => 'Assinatura do Perfil Verificado confirmada com sucesso.',
            'data' => [
                'order_id' => $confirmed->id,
                'status' => $confirmed->status,
                'period_ends_at' => $confirmed->period_ends_at?->toIso8601String(),
            ],
        ], 200);
    }

    private function resolveVerificationOrder(Request $request): ?VendorVerificationOrder
    {
        $referenceCandidates = [
            $request->input('external_reference'),
            $request->input('payment.externalReference'),
            $request->input('data.external_reference'),
        ];

        foreach ($referenceCandidates as $reference) {
            $orderId = VendorVerificationService::parseExternalReference(is_string($reference) ? $reference : null);

            if ($orderId !== null) {
                $byReference = VendorVerificationOrder::query()->find($orderId);

                if ($byReference !== null) {
                    return $byReference;
                }
            }
        }

        $transactionCandidates = array_values(array_filter([
            $request->input('payment.id'),
            $request->input('data.id'),
            $request->input('transaction_id'),
            $request->input('gateway_transaction_id'),
        ], static fn (mixed $value): bool => filled($value)));

        foreach ($transactionCandidates as $candidate) {
            $byTransaction = VendorVerificationOrder::query()
                ->where('gateway_transaction_id', (string) $candidate)
                ->first();

            if ($byTransaction !== null) {
                return $byTransaction;
            }
        }

        return null;
    }

    private function resolvePurchase(Request $request, string $provider): ?GiftPurchase
    {
        $transactionCandidates = array_values(array_filter([
            $request->input('payment.id'),
            $request->input('data.id'),
            $request->input('transaction_id'),
            $request->input('gateway_transaction_id'),
        ], static fn (mixed $value): bool => filled($value)));

        foreach ($transactionCandidates as $candidate) {
            $byTransaction = GiftPurchase::query()
                ->where('gateway_transaction_id', (string) $candidate)
                ->where('gateway_provider', $provider)
                ->first()
                ?? GiftPurchase::query()
                    ->where('gateway_transaction_id', (string) $candidate)
                    ->first();

            if ($byTransaction !== null) {
                return $byTransaction;
            }
        }

        $idCandidates = array_values(array_filter([
            $request->input('payment.externalReference'),
            $request->input('external_reference'),
            $request->input('purchase_id'),
        ], static fn (mixed $value): bool => is_numeric($value)));

        foreach ($idCandidates as $candidateId) {
            $byId = GiftPurchase::query()->find((int) $candidateId);

            if ($byId !== null) {
                return $byId;
            }
        }

        return null;
    }

    private function isPaidNotification(Request $request, string $provider): bool
    {
        $event = Str::upper(trim((string) $request->input('event', '')));
        $action = Str::lower(trim((string) $request->input('action', '')));
        $status = Str::lower(trim((string) (
            $request->input('payment.status')
            ?? $request->input('data.status')
            ?? $request->input('status')
            ?? ''
        )));

        if ($provider === GiftPurchase::PROVIDER_ASAAS) {
            return in_array($event, ['PAYMENT_RECEIVED', 'PAYMENT_CONFIRMED'], true)
                || in_array($status, ['received', 'confirmed', 'paid'], true);
        }

        if (in_array($status, ['approved', 'paid', 'accredited'], true)) {
            return true;
        }

        return in_array($event, ['PAYMENT_APPROVED', 'PAYMENT_PAID'], true)
            || ($action === 'payment.updated' && $status === 'approved');
    }

    private function isRejectedNotification(Request $request, string $provider): bool
    {
        $status = Str::lower(trim((string) (
            $request->input('payment.status')
            ?? $request->input('data.status')
            ?? $request->input('status')
            ?? ''
        )));

        if ($provider === GiftPurchase::PROVIDER_ASAAS) {
            return in_array($status, ['refunded', 'chargeback_requested', 'failed'], true);
        }

        return in_array($status, ['rejected', 'cancelled', 'failed'], true);
    }
}
