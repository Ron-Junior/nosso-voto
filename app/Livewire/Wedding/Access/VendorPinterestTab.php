<?php

namespace App\Livewire\Wedding\Access;

use App\Models\PinterestInspiration;
use App\Models\PlatformSetting;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use App\Services\InviteTokenAccessResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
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

    #[Computed]
    public function pinterestTotalCount(): int
    {
        $accessVendor = $this->accessVendor;
        $allowed = $accessVendor->pinterestCategories();

        if ($allowed === []) {
            return 0;
        }

        if ($this->inspirationCategoryFilter === 'all' && $accessVendor->canViewPinterestInspirations($this->settings)) {
            return $this->pinterestInspirations->count();
        }

        return $this->wedding->pinterestInspirations()
            ->forAnyCategory($allowed)
            ->count();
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

        $counts = array_fill_keys($allowed, 0);

        if ($this->inspirationCategoryFilter === 'all' && $accessVendor->canViewPinterestInspirations($this->settings)) {
            foreach ($this->pinterestInspirations as $item) {
                foreach ($item->allCategories() as $cat) {
                    if (array_key_exists($cat, $counts)) {
                        $counts[$cat]++;
                    }
                }
            }

            return $counts;
        }

        $groupedCounts = DB::table('pinterest_inspirations')
            ->crossJoin(DB::raw(
                'LATERAL jsonb_array_elements_text('
                ."CASE WHEN jsonb_array_length(COALESCE(pinterest_inspirations.categories, '[]'::jsonb)) > 0 "
                .'THEN pinterest_inspirations.categories '
                .'ELSE jsonb_build_array(pinterest_inspirations.category) END'
                .') AS cat(slug)'
            ))
            ->where('pinterest_inspirations.wedding_id', $this->wedding->id)
            ->whereIn('cat.slug', $allowed)
            ->selectRaw('cat.slug AS category, COUNT(DISTINCT pinterest_inspirations.id) AS total')
            ->groupBy('cat.slug')
            ->pluck('total', 'category');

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
            ->forAnyCategory($allowed)
            ->latest('id');

        if (count($allowed) > 1 && in_array($this->inspirationCategoryFilter, $allowed, true)) {
            $query->forCategory($this->inspirationCategoryFilter);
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
        unset(
            $this->accessVendor,
            $this->wedding,
            $this->pinterestInspirations,
            $this->pinterestCountsByCategory,
            $this->pinterestTotalCount,
        );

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
