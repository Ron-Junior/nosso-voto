<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\GiftQuotaExhaustedException;
use App\Http\Controllers\Controller;
use App\Models\GiftPurchase;
use App\Services\GiftWalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PaymentWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        string $provider,
        GiftWalletService $giftWalletService,
    ): JsonResponse {
        $normalizedProvider = Str::lower(trim($provider));

        if (! in_array($normalizedProvider, GiftPurchase::PROVIDERS, true)) {
            return response()->json([
                'message' => 'Provedor de pagamento não suportado.',
            ], 404);
        }

        if (! $this->hasValidSecret($request, $normalizedProvider)) {
            return response()->json([
                'message' => 'Assinatura/token do webhook inválido.',
            ], 401);
        }

        $purchase = $this->resolvePurchase($request, $normalizedProvider);

        if ($purchase === null) {
            return response()->json([
                'message' => 'Transação de presente não encontrada.',
            ], 404);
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

        $provided = (string) ($request->header('x-webhook-secret') ?? $request->header('X-Webhook-Token') ?? '');

        return $provided !== '' && hash_equals($expected, $provided);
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
}
