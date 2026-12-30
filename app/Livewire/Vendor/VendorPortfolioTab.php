<?php

namespace App\Livewire\Vendor;

use App\Exceptions\PaymentGatewayException;
use App\Jobs\SyncVendorInstagramPortfolioJob;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorPortfolioItem;
use App\Models\VendorProfile;
use App\Models\VendorSubscription;
use App\Services\InstagramSyncService;
use App\Services\VendorSubscriptionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator as ConcreteLengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

class VendorPortfolioTab extends Component
{
    use WithPagination;

    public bool $instagramSyncPending = false;

    #[Locked]
    public ?int $instagramSyncStartedAt = null;

    #[Locked]
    public ?string $instagramSyncPreviousTimestamp = null;

    public function mount(): void
    {
        $profile = $this->vendorProfile;

        if ($profile === null) {
            return;
        }

        $pending = Cache::get(SyncVendorInstagramPortfolioJob::pendingCacheKey($profile->id));

        if (is_array($pending)) {
            $this->instagramSyncPending = true;
            $this->instagramSyncStartedAt = now()->timestamp;
            $this->instagramSyncPreviousTimestamp = isset($pending['previous_synced_at']) && is_string($pending['previous_synced_at'])
                ? $pending['previous_synced_at']
                : $profile->instagram_last_synced_at?->toIso8601String();
        }

        $this->handleSubscriptionCallbackQuery($profile);
    }

    #[On('vendor-profile-updated')]
    #[On('vendor-verification-updated')]
    public function refreshVendorProfile(): void
    {
        unset(
            $this->vendorProfile,
            $this->activeSubscription,
            $this->latestSubscription,
            $this->visiblePortfolioItemsCount,
            $this->recentOrders,
        );
    }

    public function cancelAutomaticRenewal(VendorSubscriptionService $subscriptionService): void
    {
        $profile = $this->requireVendorProfile();
        $activeSubscription = $this->activeSubscription;

        if ($activeSubscription === null) {
            return;
        }

        try {
            $subscriptionService->cancelSubscription($profile, 'vendor_self_service', dispatchRemoteCancel: false);
        } catch (PaymentGatewayException $exception) {
            Log::warning('Falha ao cancelar renovação automática da assinatura.', [
                'vendor_profile_id' => $profile->id,
                'vendor_subscription_id' => $activeSubscription->id,
                'error' => $exception->getMessage(),
            ]);

            $this->addError('subscription_action', 'Não foi possível cancelar a renovação automática agora. Tente novamente em instantes.');

            return;
        }

        $this->resetErrorBag('subscription_action');
        $this->refreshVendorProfile();
        $this->dispatch('vendor-verification-updated');

        $expiresLabel = $this->vendorProfile?->portfolio_expires_at?->format('d/m/Y');
        $message = $expiresLabel !== null
            ? "Renovação automática cancelada. Seu selo e portfólio permanecem ativos até {$expiresLabel}."
            : 'Renovação automática cancelada com sucesso.';

        $this->dispatch('toast', message: $message);
    }

    public function simulateMonthlyRenewal(VendorSubscriptionService $subscriptionService): void
    {
        $this->authorizeVendorAccess();
        abort_unless($this->isSimulatedBilling, 403);

        $subscription = $this->activeSubscription;
        abort_if($subscription === null, 404);

        $subscriptionService->simulateRenewal($subscription);
        $this->refreshVendorProfile();
        $this->dispatch('vendor-verification-updated');
        $this->dispatch('toast', message: 'Renovação mensal confirmada no ambiente de teste.');
    }

    public function simulateMonthlyFailure(VendorSubscriptionService $subscriptionService): void
    {
        $this->authorizeVendorAccess();
        abort_unless($this->isSimulatedBilling, 403);

        $subscription = $this->activeSubscription;
        abort_if($subscription === null, 404);

        $subscriptionService->simulatePaymentFailure($subscription);
        $this->refreshVendorProfile();
        $this->dispatch('vendor-verification-updated');
        $this->dispatch('toast', message: 'Falha na cobrança simulada. Prazo de 5 dias para regularizar iniciado.');
    }

    public function simulatePastDueRegularization(VendorSubscriptionService $subscriptionService): void
    {
        $this->authorizeVendorAccess();
        abort_unless($this->isSimulatedBilling, 403);

        $subscription = $this->activeSubscription;
        abort_if($subscription === null || ! $subscription->isPastDue(), 404);

        $subscriptionService->simulateRegularization($subscription);
        $this->refreshVendorProfile();
        $this->dispatch('vendor-verification-updated');
        $this->dispatch('toast', message: 'Pagamento regularizado! Sua assinatura mensal voltou ao normal.');
    }

    public function syncInstagramFeed(): void
    {
        $this->authorizeVendorAccess();
        $profile = $this->vendorProfile;

        if ($profile === null) {
            $this->addError('instagram_sync', 'Configure seu perfil profissional antes de atualizar suas fotos do Instagram.');

            return;
        }

        if (! $profile->hasActivePaidSubscription()) {
            $this->addError('instagram_sync', 'Ative ou renove a assinatura do Perfil Verificado para atualizar suas fotos do Instagram.');

            return;
        }

        if (! $profile->hasConnectedInstagram()) {
            $this->addError(
                'instagram_sync',
                $profile->hasVerifiedInstagram()
                    ? 'A conexão com o Instagram expirou. Reconecte sua conta para atualizar suas fotos (seu selo Verificado permanece ativo).'
                    : 'Conecte sua conta do Instagram antes de atualizar suas fotos.',
            );

            return;
        }

        $pendingKey = SyncVendorInstagramPortfolioJob::pendingCacheKey($profile->id);

        if (Cache::has($pendingKey)) {
            $this->instagramSyncPending = true;
            $this->dispatch('toast', message: 'Uma atualização do Instagram já está em andamento. Aguarde alguns instantes.');

            return;
        }

        $previousSyncedAt = $profile->instagram_last_synced_at?->toIso8601String();

        Cache::put(
            $pendingKey,
            [
                'started_at' => now()->toIso8601String(),
                'previous_synced_at' => $previousSyncedAt,
            ],
            SyncVendorInstagramPortfolioJob::PENDING_TTL_SECONDS,
        );

        SyncVendorInstagramPortfolioJob::dispatch($profile->id);

        if (Cache::has($pendingKey)) {
            $this->instagramSyncPending = true;
            $this->instagramSyncStartedAt = now()->timestamp;
            $this->instagramSyncPreviousTimestamp = $previousSyncedAt;
        } else {
            $this->instagramSyncPending = false;
            $this->instagramSyncStartedAt = null;
            $this->instagramSyncPreviousTimestamp = null;
            unset($this->vendorProfile, $this->portfolioItems, $this->visiblePortfolioItemsCount);
            $this->resetPage('portfolioPage');
            $this->dispatch('portfolio-items-updated');
        }

        $this->resetErrorBag('instagram_sync');

        $this->dispatch(
            'toast',
            message: 'Atualização das fotos do Instagram iniciada! Elas aparecerão automaticamente em instantes.',
        );
    }

    public function checkInstagramSyncStatus(): void
    {
        $this->authorizeVendorAccess();
        unset($this->vendorProfile);
        $profile = $this->vendorProfile;

        if ($profile === null) {
            $this->instagramSyncPending = false;
            $this->instagramSyncStartedAt = null;
            $this->instagramSyncPreviousTimestamp = null;

            return;
        }

        $pendingKey = SyncVendorInstagramPortfolioJob::pendingCacheKey($profile->id);
        $syncedAtAdvanced = $profile->instagram_last_synced_at !== null
            && $profile->instagram_last_synced_at->toIso8601String() !== $this->instagramSyncPreviousTimestamp;

        if (! Cache::has($pendingKey) || $syncedAtAdvanced) {
            $this->instagramSyncPending = false;
            $this->instagramSyncStartedAt = null;
            $this->instagramSyncPreviousTimestamp = null;
            unset($this->vendorProfile, $this->portfolioItems, $this->visiblePortfolioItemsCount);
            $this->resetPage('portfolioPage');
            $this->dispatch('portfolio-items-updated');
            $this->dispatch('toast', message: 'Fotos do Instagram atualizadas com sucesso!');

            return;
        }

        if ($this->instagramSyncStartedAt !== null && (now()->timestamp - $this->instagramSyncStartedAt) >= 30) {
            $this->instagramSyncPending = false;
            $this->instagramSyncStartedAt = null;
            $this->instagramSyncPreviousTimestamp = null;
            unset($this->vendorProfile, $this->portfolioItems, $this->visiblePortfolioItemsCount);
        }
    }

    public function disconnectInstagram(InstagramSyncService $instagramSyncService): void
    {
        $user = $this->authorizeVendorAccess();
        $profile = $this->vendorProfile;

        if ($profile === null) {
            return;
        }

        $instagramSyncService->disconnectProfile($profile);
        $user->setRelation('vendorProfile', $profile->fresh());
        unset($this->vendorProfile);
        $this->dispatch('vendor-verification-updated');

        $this->dispatch('toast', message: 'Conta do Instagram desconectada. Seu selo Verificado e portfólio foram ocultados da Vitrine até reconectar; as fotos já importadas e sua assinatura foram preservadas.');
    }

    public function togglePortfolioItemVisibility(int $itemId): void
    {
        $profile = $this->requireVendorProfile();
        $item = $profile->portfolioItems()->findOrFail($itemId);

        $item->update(['is_visible' => ! $item->is_visible]);
        unset($this->portfolioItems, $this->visiblePortfolioItemsCount);

        $this->dispatch(
            'toast',
            message: $item->is_visible ? 'Item exibido novamente na Vitrine.' : 'Item ocultado da Vitrine pública.',
        );
    }

    public function movePortfolioItemUp(int $itemId): void
    {
        $this->movePortfolioItem($itemId, -1);
    }

    public function movePortfolioItemDown(int $itemId): void
    {
        $this->movePortfolioItem($itemId, 1);
    }

    public function deletePortfolioItem(int $itemId): void
    {
        $profile = $this->requireVendorProfile();
        $item = $profile->portfolioItems()->findOrFail($itemId);

        $item->delete();
        $this->resetPage('portfolioPage');
        unset($this->portfolioItems, $this->visiblePortfolioItemsCount);
        $this->dispatch('portfolio-items-updated');

        $this->dispatch('toast', message: 'Item removido do portfólio.');
    }

    #[Computed]
    public function vendorProfile(): ?VendorProfile
    {
        return $this->authorizeVendorAccess()
            ->vendorProfile()
            ->with(['activeFeeExemptions', 'activeSubscription', 'latestSubscription'])
            ->first();
    }

    #[Computed]
    public function activeSubscription(): ?VendorSubscription
    {
        return $this->vendorProfile?->activeSubscription;
    }

    #[Computed]
    public function latestSubscription(): ?VendorSubscription
    {
        return $this->vendorProfile?->latestSubscription;
    }

    #[Computed]
    public function isSimulatedBilling(): bool
    {
        return app(VendorSubscriptionService::class)->isSimulated();
    }

    #[Computed]
    public function portfolioItems(): LengthAwarePaginator
    {
        $profile = $this->vendorProfile;

        if ($profile === null) {
            return new ConcreteLengthAwarePaginator([], 0, 12);
        }

        return $profile->portfolioItems()->paginate(12, ['*'], 'portfolioPage');
    }

    #[Computed]
    public function visiblePortfolioItemsCount(): int
    {
        $profile = $this->vendorProfile;

        if ($profile === null) {
            return 0;
        }

        return $profile->portfolioItems()->where('is_visible', true)->count();
    }

    #[Computed]
    public function recentOrders(): Collection
    {
        $profile = $this->vendorProfile;

        if ($profile === null) {
            return collect();
        }

        return $profile->verificationOrders()->limit(10)->get();
    }

    #[Computed]
    public function settings(): PlatformSetting
    {
        return PlatformSetting::current();
    }

    #[Computed]
    public function instagramDriverIsSimulated(): bool
    {
        return app(InstagramSyncService::class)->isSimulated();
    }

    public function render(): View
    {
        return view('livewire.vendor.vendor-portfolio-tab', [
            'vendorProfile' => $this->vendorProfile,
            'activeSubscription' => $this->activeSubscription,
            'latestSubscription' => $this->latestSubscription,
            'isSimulatedBilling' => $this->isSimulatedBilling,
            'portfolioItems' => $this->portfolioItems,
            'recentOrders' => $this->recentOrders,
            'settings' => $this->settings,
            'instagramDriverIsSimulated' => $this->instagramDriverIsSimulated,
        ]);
    }

    private function handleSubscriptionCallbackQuery(VendorProfile $profile): void
    {
        $callbackState = strtolower(trim((string) request()->query('assinatura', '')));

        if ($callbackState === '') {
            return;
        }

        if ($callbackState === 'sucesso') {
            $pendingSubscription = $profile->subscriptions()
                ->where('status', VendorSubscription::STATUS_PENDING)
                ->latest('id')
                ->first();

            if (
                $pendingSubscription !== null
                && $pendingSubscription->gateway_provider === VendorSubscription::PROVIDER_ASAAS
                && filled($pendingSubscription->gateway_checkout_id)
            ) {
                try {
                    app(VendorSubscriptionService::class)->reconcileSubscription($pendingSubscription);
                    unset($this->vendorProfile, $this->activeSubscription, $this->latestSubscription, $this->recentOrders);
                } catch (PaymentGatewayException $exception) {
                    Log::warning('Reconciliação no retorno da assinatura falhou.', [
                        'vendor_subscription_id' => $pendingSubscription->id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }

            $this->dispatch('toast', message: 'Recebemos sua assinatura! A confirmação será atualizada automaticamente em instantes.');

            return;
        }

        if ($callbackState === 'cancelada') {
            $this->dispatch('toast', message: 'Você saiu da página de pagamento antes de concluir. Nenhuma cobrança foi realizada.');

            return;
        }

        if ($callbackState === 'expirada') {
            $this->dispatch('toast', message: 'O prazo desta tentativa de pagamento terminou. Inicie uma nova assinatura quando quiser.');
        }
    }

    private function authorizeVendorAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && $user->isVendor(), 403);

        return $user;
    }

    private function requireVendorProfile(): VendorProfile
    {
        $profile = $this->vendorProfile;

        abort_if($profile === null, 404);

        return $profile;
    }

    private function movePortfolioItem(int $itemId, int $direction): void
    {
        $profile = $this->requireVendorProfile();

        $moved = DB::transaction(function () use ($profile, $itemId, $direction): bool {
            $items = $profile->portfolioItems()->lockForUpdate()->get()->values();
            $currentIndex = $items->search(fn (VendorPortfolioItem $item): bool => $item->id === $itemId);

            abort_if($currentIndex === false, 404);

            $targetIndex = $currentIndex + $direction;

            if ($targetIndex < 0 || $targetIndex >= $items->count()) {
                return false;
            }

            $currentItem = $items[$currentIndex];
            $targetItem = $items[$targetIndex];

            if ((int) $currentItem->display_order !== (int) $targetItem->display_order) {
                $currentOrder = (int) $currentItem->display_order;
                $targetOrder = (int) $targetItem->display_order;

                VendorPortfolioItem::query()
                    ->where('vendor_profile_id', $profile->id)
                    ->whereKey($currentItem->id)
                    ->update(['display_order' => $targetOrder]);

                VendorPortfolioItem::query()
                    ->where('vendor_profile_id', $profile->id)
                    ->whereKey($targetItem->id)
                    ->update(['display_order' => $currentOrder]);

                return true;
            }

            $orderedIds = $items->pluck('id')->all();
            [$orderedIds[$currentIndex], $orderedIds[$targetIndex]] = [$orderedIds[$targetIndex], $orderedIds[$currentIndex]];

            $caseSql = 'CASE id ';

            foreach ($orderedIds as $position => $id) {
                $caseSql .= sprintf('WHEN %d THEN %d ', (int) $id, $position + 1);
            }

            $caseSql .= 'END';

            VendorPortfolioItem::query()
                ->where('vendor_profile_id', $profile->id)
                ->whereIn('id', $orderedIds)
                ->update([
                    'display_order' => DB::raw($caseSql),
                ]);

            return true;
        });

        if ($moved) {
            unset($this->portfolioItems, $this->visiblePortfolioItemsCount);
            $this->dispatch('toast', message: 'Ordem do portfólio atualizada.');
        }
    }
}
