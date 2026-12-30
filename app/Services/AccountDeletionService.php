<?php

namespace App\Services;

use App\Exceptions\AccountDeletionBlockedException;
use App\Jobs\SyncVendorInstagramPortfolioJob;
use App\Models\User;
use App\Models\WalletWithdrawal;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AccountDeletionService
{
    /**
     * @var list<string>
     */
    private const TERMINAL_WITHDRAWAL_STATUSES = [
        WalletWithdrawal::STATUS_APPROVED_PAID,
        'completed',
        'paid',
        'rejected',
        'cancelled',
        'canceled',
    ];

    public function __construct(
        private readonly InstagramSyncService $instagramSyncService,
        private readonly VendorSubscriptionService $vendorSubscriptionService,
    ) {}

    /**
     * Return a plain-language reason blocking account deletion, or null when allowed.
     *
     * @throws AuthorizationException
     */
    public function blockingReason(User $user): ?string
    {
        if ($user->isAdmin()) {
            throw new AuthorizationException('Contas de administrador não podem ser excluídas por esta tela.');
        }

        if (! $user->isCouple()) {
            return null;
        }

        $wedding = $user->wedding()->first();

        return $this->blockingReasonForWedding($wedding);
    }

    /**
     * Disconnect the vendor's Instagram accounts and delete imported portfolio items,
     * preserving the user account, vendor profile, and active plan/exemptions.
     *
     * @return array{deleted_items: int}
     *
     * @throws AuthorizationException
     */
    public function removeVendorInstagramData(User $user): array
    {
        if (! $user->isVendor()) {
            throw new AuthorizationException('Apenas fornecedores podem remover dados do Instagram.');
        }

        return DB::transaction(function () use ($user): array {
            $profiles = $user->vendorProfiles()->lockForUpdate()->get();
            $deletedItems = 0;

            foreach ($profiles as $profile) {
                $this->instagramSyncService->disconnectProfile($profile);
                $profile->forceFill([
                    'instagram_last_synced_at' => null,
                ])->save();

                $deletedItems += $profile->portfolioItems()->delete();
                Cache::forget(SyncVendorInstagramPortfolioJob::pendingCacheKey($profile->id));
            }

            return [
                'deleted_items' => $deletedItems,
            ];
        });
    }

    /**
     * Permanently delete the user account and owned data without leaving orphan vendor profiles.
     *
     * @throws AuthorizationException
     * @throws AccountDeletionBlockedException
     */
    public function deleteAccount(User $user): void
    {
        if ($user->isAdmin()) {
            throw new AuthorizationException('Contas de administrador não podem ser excluídas.');
        }

        DB::transaction(function () use ($user): void {
            if ($user->isCouple()) {
                $wedding = Wedding::query()
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first();

                $reason = $this->blockingReasonForWedding($wedding);

                if ($reason !== null) {
                    throw new AccountDeletionBlockedException($reason);
                }
            }

            $profiles = $user->vendorProfiles()->lockForUpdate()->get();

            foreach ($profiles as $profile) {
                if ($profile->activeSubscription()->exists()) {
                    try {
                        $this->vendorSubscriptionService->cancelSubscription(
                            $profile,
                            'account_deletion',
                            dispatchRemoteCancel: false,
                        );
                    } catch (Throwable $exception) {
                        Log::error('Falha ao cancelar assinatura automática do fornecedor durante exclusão de conta.', [
                            'vendor_profile_id' => $profile->id,
                            'user_id' => $user->id,
                            'error' => $exception->getMessage(),
                        ]);

                        throw new AccountDeletionBlockedException(
                            'Não foi possível encerrar sua assinatura automática no momento. Tente novamente em alguns instantes para evitar cobranças futuras.'
                        );
                    }
                }

                Cache::forget(SyncVendorInstagramPortfolioJob::pendingCacheKey($profile->id));

                // Remove vendor-owned manual schedule entries not tied to any couple wedding.
                // Couple-linked wedding_vendors stay intact with vendor_profile_id set to null by FK.
                $profile->weddingVendors()
                    ->whereNull('wedding_id')
                    ->get()
                    ->each(static fn (WeddingVendor $entry): ?bool => $entry->delete());

                $profile->delete();
            }

            $user->delete();
        });
    }

    private function blockingReasonForWedding(?Wedding $wedding): ?string
    {
        if ($wedding === null) {
            return null;
        }

        $availableBalance = round((float) $wedding->wallet_balance_available, 2);
        $hasPendingWithdrawals = $wedding->walletWithdrawals()
            ->whereNotIn('status', self::TERMINAL_WITHDRAWAL_STATUSES)
            ->exists();

        if ($availableBalance > 0 && $hasPendingWithdrawals) {
            $formatted = number_format($availableBalance, 2, ',', '.');

            return "Você ainda possui R$ {$formatted} disponíveis na sua Carteira de Presentes e um resgate via Pix em andamento. Conclua o resgate na página de Presentes antes de excluir sua conta.";
        }

        if ($availableBalance > 0) {
            $formatted = number_format($availableBalance, 2, ',', '.');

            return "Você ainda possui R$ {$formatted} disponíveis na sua Carteira de Presentes. Solicite e conclua o resgate via Pix na página de Presentes antes de excluir sua conta.";
        }

        if ($hasPendingWithdrawals) {
            return 'Você possui um resgate via Pix em andamento na sua Carteira de Presentes. Aguarde a conclusão do pagamento na página de Presentes antes de excluir sua conta.';
        }

        return null;
    }
}
