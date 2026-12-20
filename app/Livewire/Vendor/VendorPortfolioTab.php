<?php

namespace App\Livewire\Vendor;

use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorPortfolioItem;
use App\Models\VendorProfile;
use App\Services\InstagramSyncService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator as ConcreteLengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class VendorPortfolioTab extends Component
{
    use WithPagination;

    #[On('vendor-profile-updated')]
    #[On('vendor-verification-updated')]
    public function refreshVendorProfile(): void
    {
        unset($this->vendorProfile, $this->visiblePortfolioItemsCount, $this->recentOrders);
    }

    public function syncInstagramFeed(InstagramSyncService $instagramSyncService): void
    {
        $user = $this->authorizeVendorAccess();
        $profile = $this->vendorProfile;

        if ($profile === null) {
            $this->addError('instagram_sync', 'Configure seu perfil profissional antes de sincronizar o Instagram.');

            return;
        }

        if (! $profile->hasActivePaidSubscription()) {
            $this->addError('instagram_sync', 'Ative ou renove a assinatura do Perfil Verificado para sincronizar seu feed do Instagram.');

            return;
        }

        if (! $profile->hasConnectedInstagram()) {
            $this->addError(
                'instagram_sync',
                $profile->hasVerifiedInstagram()
                    ? 'O token do Instagram expirou. Reconecte sua conta para sincronizar novas mídias (seu selo Verificado permanece ativo).'
                    : 'Conecte sua conta do Instagram antes de sincronizar o feed.',
            );

            return;
        }

        try {
            $result = $instagramSyncService->syncProfile($profile);
        } catch (Throwable $exception) {
            $this->addError('instagram_sync', $exception->getMessage() ?: 'Não foi possível sincronizar o feed do Instagram.');

            return;
        }

        $user->setRelation('vendorProfile', $profile->fresh());
        unset($this->vendorProfile, $this->portfolioItems, $this->visiblePortfolioItemsCount);
        $this->resetPage('portfolioPage');
        $this->resetErrorBag('instagram_sync');
        $this->dispatch('portfolio-items-updated');

        $this->dispatch(
            'toast',
            message: "Feed do Instagram sincronizado! {$result['synced']} mídias processadas ({$result['created']} novas, {$result['updated']} atualizadas).",
        );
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
            ->with('activeFeeExemptions')
            ->first();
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
            'portfolioItems' => $this->portfolioItems,
            'recentOrders' => $this->recentOrders,
            'settings' => $this->settings,
            'instagramDriverIsSimulated' => $this->instagramDriverIsSimulated,
        ]);
    }

    private function authorizeVendorAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isVendor() || $user->isAdmin()), 403);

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
