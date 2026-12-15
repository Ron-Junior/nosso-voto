<?php

namespace App\Livewire\Wedding\Access;

use App\Models\PinterestInspiration;
use App\Models\PlatformSetting;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use App\Services\InviteTokenAccessResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class VendorPinterestTab extends Component
{
    #[Locked]
    public string $token = '';

    public string $inspirationCategoryFilter = 'all';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->accessVendor;
    }

    #[Computed]
    public function accessVendor(): WeddingVendor
    {
        $vendor = app(InviteTokenAccessResolver::class)->resolve($this->token);
        abort_unless($vendor->supportsPinterestMoodboard(), 403);

        return $vendor;
    }

    #[Computed]
    public function wedding(): Wedding
    {
        return $this->accessVendor->wedding;
    }

    #[Computed]
    public function settings(): PlatformSetting
    {
        return PlatformSetting::current();
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function pinterestCountsByCategory(): array
    {
        $accessVendor = $this->accessVendor;
        $allowed = $accessVendor->pinterestCategories();

        if ($allowed === []) {
            return [];
        }

        if ($this->inspirationCategoryFilter === 'all' && $accessVendor->canViewPinterestInspirations($this->settings)) {
            $groupedCounts = $this->pinterestInspirations
                ->countBy('category');
        } else {
            $groupedCounts = $this->wedding->pinterestInspirations()
                ->whereIn('category', $allowed)
                ->selectRaw('category, COUNT(*) as total')
                ->groupBy('category')
                ->pluck('total', 'category');
        }

        $counts = [];

        foreach ($allowed as $cat) {
            $counts[$cat] = (int) ($groupedCounts[$cat] ?? 0);
        }

        return $counts;
    }

    /**
     * @return Collection<int, PinterestInspiration>
     */
    #[Computed]
    public function pinterestInspirations(): Collection
    {
        $accessVendor = $this->accessVendor;
        $settings = $this->settings;

        if (! $accessVendor->canViewPinterestInspirations($settings)) {
            return new Collection;
        }

        $allowed = $accessVendor->pinterestCategories();
        $query = $this->wedding->pinterestInspirations()
            ->whereIn('category', $allowed)
            ->latest('id');

        if (count($allowed) > 1 && in_array($this->inspirationCategoryFilter, $allowed, true)) {
            $query->where('category', $this->inspirationCategoryFilter);
        }

        return $query->get();
    }

    public function updatedInspirationCategoryFilter(): void
    {
        unset($this->pinterestInspirations);
    }

    public function selectInspirationCategory(string $category): void
    {
        $accessVendor = $this->accessVendor;
        $allowed = $accessVendor->pinterestCategories();

        $this->inspirationCategoryFilter = in_array($category, $allowed, true) ? $category : 'all';
        unset($this->pinterestInspirations);
    }

    public function payPinterestUnlock(): void
    {
        $this->unlockPinterestMoodboard();
    }

    public function unlockPinterestMoodboard(): void
    {
        $accessVendor = $this->accessVendor;

        abort_unless(
            $accessVendor->supportsPinterestMoodboard() && $accessVendor->is_pinterest_authorized,
            403,
        );

        $accessVendor->forceFill(['has_paid_pinterest_unlock' => true])->save();
        unset($this->accessVendor, $this->wedding, $this->pinterestInspirations);

        $this->dispatch('toast', message: 'Acesso às inspirações do Pinterest desbloqueado com sucesso.');
    }

    public function render(): View
    {
        $accessVendor = $this->accessVendor;
        $settings = $this->settings;

        return view('livewire.wedding.access.vendor-pinterest-tab', [
            'isCerimonialista' => $accessVendor->isCerimonialista(),
            'allowedPinterestCategories' => $accessVendor->pinterestCategories(),
            'requiresPinterestUnlock' => $accessVendor->requiresPinterestPaywallUnlock($settings),
            'canViewPinterestInspirations' => $accessVendor->canViewPinterestInspirations($settings),
            'inspirationCategoryLabels' => PinterestInspiration::categoryLabels(),
        ]);
    }
}
