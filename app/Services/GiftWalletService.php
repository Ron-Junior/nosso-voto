<?php

namespace App\Services;

use App\Exceptions\GiftQuotaExhaustedException;
use App\Exceptions\InsufficientWalletBalanceException;
use App\Models\GiftItem;
use App\Models\GiftPurchase;
use App\Models\PlatformSetting;
use App\Models\WalletWithdrawal;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class GiftWalletService
{
    /**
     * Calculate exact financial breakdown with automatic platform fee absorption.
     *
     * Guests always see and pay exactly `base_price` with zero fee passed on.
     *
     * @return array{
     *     gross_amount: float,
     *     platform_fee_amount: float,
     *     net_couple_amount: float,
     *     fee_percent: float,
     *     fee_mode: string,
     * }
     */
    public function calculateBreakdown(float $basePrice, ?float $feePercent = null): array
    {
        $resolvedFeePercent = round(
            max(0.0, $feePercent ?? (float) PlatformSetting::current()->platform_gift_fee_percent),
            2,
        );

        $grossAmount = round(max(0.0, $basePrice), 2);
        $platformFeeAmount = round($grossAmount * ($resolvedFeePercent / 100), 2);
        $netCoupleAmount = round(max(0.0, $grossAmount - $platformFeeAmount), 2);

        return [
            'gross_amount' => $grossAmount,
            'platform_fee_amount' => $platformFeeAmount,
            'net_couple_amount' => $netCoupleAmount,
            'fee_percent' => $resolvedFeePercent,
            'fee_mode' => Wedding::GIFT_FEE_MODE_ABSORB,
        ];
    }

    /**
     * Create a pending gift purchase for a guest checkout while locking quota availability.
     *
     * @param  array{
     *     guest_name: string,
     *     guest_email?: ?string,
     *     guest_message?: ?string,
     *     payment_method: string,
     *     gateway_provider?: ?string,
     *     gateway_transaction_id?: ?string,
     * }  $data
     *
     * @throws GiftQuotaExhaustedException
     */
    public function createPendingPurchase(Wedding $wedding, GiftItem $item, array $data): GiftPurchase
    {
        return DB::transaction(function () use ($wedding, $item, $data): GiftPurchase {
            $lockedItem = GiftItem::query()
                ->whereKey($item->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $lockedItem->wedding_id !== (int) $wedding->id || ! $lockedItem->is_active) {
                throw new InvalidArgumentException('Este presente não está disponível nesta lista.');
            }

            if ($lockedItem->isSoldOut()) {
                throw new GiftQuotaExhaustedException('Este presente já teve todas as suas cotas adquiridas.');
            }

            $breakdown = $this->calculateBreakdown((float) $lockedItem->base_price);
            $provider = filled($data['gateway_provider'] ?? null)
                ? (string) $data['gateway_provider']
                : (string) config('services.payments.default_provider', GiftPurchase::PROVIDER_ASAAS);

            if (! in_array($provider, GiftPurchase::PROVIDERS, true)) {
                $provider = GiftPurchase::PROVIDER_ASAAS;
            }

            $transactionId = filled($data['gateway_transaction_id'] ?? null)
                ? trim((string) $data['gateway_transaction_id'])
                : 'pay_'.Str::lower(Str::random(24));

            return GiftPurchase::query()->create([
                'wedding_id' => $wedding->id,
                'gift_item_id' => $lockedItem->id,
                'guest_name' => trim($data['guest_name']),
                'guest_email' => filled($data['guest_email'] ?? null) ? trim((string) $data['guest_email']) : null,
                'guest_message' => filled($data['guest_message'] ?? null) ? trim((string) $data['guest_message']) : null,
                'payment_method' => $data['payment_method'],
                'gross_amount' => $breakdown['gross_amount'],
                'platform_fee_amount' => $breakdown['platform_fee_amount'],
                'net_couple_amount' => $breakdown['net_couple_amount'],
                'fee_percent_snapshot' => $breakdown['fee_percent'],
                'fee_mode_snapshot' => $breakdown['fee_mode'],
                'gateway_provider' => $provider,
                'gateway_transaction_id' => $transactionId,
                'status' => GiftPurchase::STATUS_PENDING,
                'paid_at' => null,
            ]);
        });
    }

    /**
     * Confirm a pending gift purchase inside deterministic row locks and credit the couple wallet idempotently.
     *
     * @throws GiftQuotaExhaustedException
     */
    public function confirmPurchase(GiftPurchase $purchase): GiftPurchase
    {
        return DB::transaction(function () use ($purchase): GiftPurchase {
            // Lock in deterministic parent-to-child order to avoid deadlocks under concurrent webhooks.
            $lockedWedding = Wedding::query()
                ->whereKey($purchase->wedding_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedItem = GiftItem::query()
                ->whereKey($purchase->gift_item_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedPurchase = GiftPurchase::query()
                ->whereKey($purchase->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPurchase->status === GiftPurchase::STATUS_PAID) {
                return $lockedPurchase->fresh(['giftItem', 'wedding']);
            }

            if ((int) $lockedItem->quota_sold >= (int) $lockedItem->quota_total) {
                throw new GiftQuotaExhaustedException('Este presente já atingiu o limite máximo de cotas disponíveis.');
            }

            $lockedPurchase->update([
                'status' => GiftPurchase::STATUS_PAID,
                'paid_at' => $lockedPurchase->paid_at ?? now(),
            ]);

            $lockedItem->update([
                'quota_sold' => (int) $lockedItem->quota_sold + 1,
            ]);

            $netAmount = round((float) $lockedPurchase->net_couple_amount, 2);

            $lockedWedding->update([
                'wallet_balance_available' => round((float) $lockedWedding->wallet_balance_available + $netAmount, 2),
                'wallet_total_received' => round((float) $lockedWedding->wallet_total_received + $netAmount, 2),
            ]);

            return $lockedPurchase->fresh(['giftItem', 'wedding']);
        });
    }

    /**
     * Request a Pix withdrawal for up to the available wallet balance under a row lock.
     *
     * @throws InsufficientWalletBalanceException
     */
    public function requestWithdrawal(Wedding $wedding, float $amount): WalletWithdrawal
    {
        return DB::transaction(function () use ($wedding, $amount): WalletWithdrawal {
            $lockedWedding = Wedding::query()
                ->whereKey($wedding->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedWedding->hasPixKeyConfigured()) {
                throw new InvalidArgumentException('Cadastre sua Chave Pix antes de solicitar um resgate.');
            }

            $normalizedAmount = round($amount, 2);

            if ($normalizedAmount <= 0) {
                throw new InvalidArgumentException('Informe um valor de saque maior que zero.');
            }

            $availableBalance = round((float) $lockedWedding->wallet_balance_available, 2);

            if ($normalizedAmount > $availableBalance) {
                throw new InsufficientWalletBalanceException(
                    'O valor solicitado excede o saldo disponível na carteira.',
                );
            }

            $lockedWedding->update([
                'wallet_balance_available' => round($availableBalance - $normalizedAmount, 2),
            ]);

            return WalletWithdrawal::query()->create([
                'wedding_id' => $lockedWedding->id,
                'amount' => $normalizedAmount,
                'pix_key_type' => $lockedWedding->pix_key_type,
                'pix_key' => $lockedWedding->pix_key,
                'status' => WalletWithdrawal::STATUS_REQUESTED,
                'requested_at' => now(),
                'processed_at' => null,
            ]);
        });
    }

    /**
     * Mark a requested Pix withdrawal as paid and update total withdrawn metrics idempotently.
     */
    public function approveWithdrawal(WalletWithdrawal $withdrawal): WalletWithdrawal
    {
        return DB::transaction(function () use ($withdrawal): WalletWithdrawal {
            $lockedWedding = Wedding::query()
                ->whereKey($withdrawal->wedding_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedWithdrawal = WalletWithdrawal::query()
                ->whereKey($withdrawal->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedWithdrawal->status === WalletWithdrawal::STATUS_APPROVED_PAID) {
                return $lockedWithdrawal->fresh(['wedding']);
            }

            $lockedWithdrawal->update([
                'status' => WalletWithdrawal::STATUS_APPROVED_PAID,
                'processed_at' => $lockedWithdrawal->processed_at ?? now(),
            ]);

            $lockedWedding->update([
                'wallet_total_withdrawn' => round(
                    (float) $lockedWedding->wallet_total_withdrawn + (float) $lockedWithdrawal->amount,
                    2,
                ),
            ]);

            return $lockedWithdrawal->fresh(['wedding']);
        });
    }

    /**
     * Build a clean Pix copy-and-paste payload displaying only the gift amount.
     */
    public function generatePixPayload(GiftPurchase $purchase): string
    {
        $reference = Str::upper(Str::substr(preg_replace('/[^A-Za-z0-9]/', '', (string) ($purchase->gateway_transaction_id ?: $purchase->id)), 0, 18));
        $amountFormatted = number_format((float) $purchase->gross_amount, 2, '.', '');

        return "00020126580014BR.GOV.BCB.PIX0136NOSSOVOTO-PRESENTES-{$reference}5204000053039865406{$amountFormatted}5802BR5910NOSSO VOTO6009SAO PAULO62070503***6304ABCD";
    }
}
