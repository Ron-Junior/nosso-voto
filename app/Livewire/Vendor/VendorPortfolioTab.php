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
    public function refreshVendorProfile(): void
    {
        unset($this->vendorProfile, $this->visiblePortfolioItemsCount);
    }

    public function activatePaidPortfolio(): void
    {
        $user = $this->authorizeVendorAccess();
        $profile = $this->vendorProfile;

        if ($profile === null) {
            $this->addError('portfolio_subscription', 'Configure seu perfil profissional antes de ativar o Portfólio Pago.');

            return;
        }

        $wasActive = $profile->hasActivePaidPortfolio();
        $baseDate = $wasActive && $profile->portfolio_expires_at !== null
            ? $profile->portfolio_expires_at->copy()
            : now();

        $profile->update([
            'has_paid_portfolio' => true,
            'portfolio_expires_at' => $baseDate->addMonth(),
        ]);

        $user->setRelation('vendorProfile', $profile->fresh());
        unset($this->vendorProfile);
        $this->resetErrorBag('portfolio_subscription');

        $message = $wasActive
            ? 'Portfólio Pago renovado por mais 30 dias! Sua galeria continua ativa na Vitrine.'
            : 'Portfólio Pago ativado por 30 dias! Conecte sua conta do Instagram abaixo para sincronizar seu feed.';

        $this->dispatch('toast', message: $message);
    }

    public function syncInstagramFeed(InstagramSyncService $instagramSyncService): void
    {
        $user = $this->authorizeVendorAccess();
        $profile = $this->vendorProfile;

        if ($profile === null) {
            $this->addError('instagram_sync', 'Configure seu perfil profissional antes de sincronizar o Instagram.');

            return;
        }

        if (! $profile->hasActivePaidPortfolio()) {
            $this->addError('instagram_sync', 'Ative ou renove o Portfólio Pago para sincronizar seu feed do Instagram.');

            return;
        }

        if (! $profile->hasConnectedInstagram()) {
            $this->addError('instagram_sync', 'Conecte sua conta do Instagram antes de sincronizar o feed.');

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

        $this->dispatch('toast', message: 'Conta do Instagram desconectada. Os itens já importados foram preservados no seu portfólio.');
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
        return $this->authorizeVendorAccess()->vendorProfile()->first();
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
