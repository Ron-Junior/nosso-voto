<?php

namespace App\Livewire\Vendor;

use App\Models\BannerCycle;
use App\Models\BannerSubmission;
use App\Models\VendorPortfolioItem;
use App\Models\VendorProfile;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use App\Services\WeddingVendorLinkService;
use App\Support\BrazilLocations;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Vitrine Regional de Fornecedores — Nosso Voto')]
class VendorShowcase extends Component
{
    use WithPagination;

    #[Url(as: 'uf', except: '')]
    public string $stateFilter = '';

    #[Url(as: 'cidade', except: '')]
    public string $cityFilter = '';

    #[Url(as: 'categoria', except: '')]
    public string $categoryFilter = '';

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    #[Locked]
    public string $shuffleSeed = '';

    #[Locked]
    public ?int $initialVendorId = null;

    public string $statusMessage = '';

    public function mount(?string $slug = null): void
    {
        $this->shuffleSeed = Str::random(12);

        if (filled($this->stateFilter)) {
            $this->stateFilter = Str::upper(trim($this->stateFilter));
        }

        if ($this->stateFilter !== '' && ! in_array($this->stateFilter, BrazilLocations::stateCodes(), true)) {
            $this->stateFilter = '';
            $this->cityFilter = '';
        }

        if ($slug !== null) {
            $profile = VendorProfile::query()->where('slug', $slug)->firstOrFail();
            $this->initialVendorId = $profile->id;
        }
    }

    public function updatedStateFilter(): void
    {
        $this->statusMessage = '';
        $this->stateFilter = Str::upper(trim($this->stateFilter));

        if ($this->stateFilter === '' || ! BrazilLocations::isValidCityForState($this->stateFilter, $this->cityFilter)) {
            $this->cityFilter = '';
        }

        $this->resetPage();
    }

    public function updatedCityFilter(): void
    {
        $this->statusMessage = '';
        $this->cityFilter = trim($this->cityFilter);
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->statusMessage = '';
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->statusMessage = '';
        $this->resetPage();
    }

    public function applyCoupleRegion(): void
    {
        $this->statusMessage = '';
        $user = Auth::user();
        $wedding = $user?->wedding()->first();

        $regionState = $wedding?->state ?? $user?->state;
        $regionCity = $wedding?->city ?? $user?->city;

        if (blank($regionState) || blank($regionCity)) {
            return;
        }

        $this->stateFilter = Str::upper(trim((string) $regionState));
        $this->cityFilter = trim((string) $regionCity);
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->statusMessage = '';
        $this->stateFilter = '';
        $this->cityFilter = '';
        $this->categoryFilter = '';
        $this->search = '';
        $this->resetPage();
    }

    public function openVendorDetails(int $vendorProfileId): void
    {
        $this->statusMessage = '';
        $profile = VendorProfile::query()->findOrFail($vendorProfileId);
        $this->dispatch('open-vendor-details', vendorProfileId: $profile->id, preferredCategory: $this->categoryFilter);
    }

    #[On('vendor-linked-to-wedding')]
    public function handleVendorLinkedToWedding(): void
    {
        unset($this->coupleWedding, $this->linkedVendorProfileIds);
    }

    public function linkVendorToWedding(int $vendorProfileId, WeddingVendorLinkService $linkService): void
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isCouple() || $user->isAdmin()), 403);

        $vendorProfile = VendorProfile::query()->findOrFail($vendorProfileId);
        $result = $linkService->linkVendorProfileToCouple($user, $vendorProfile, $this->categoryFilter);

        unset($this->coupleWedding, $this->linkedVendorProfileIds);
        $this->notify($result['message']);
    }

    #[Computed]
    public function coupleWedding(): ?Wedding
    {
        $user = Auth::user();

        if ($user === null || ! ($user->isCouple() || $user->isAdmin())) {
            return null;
        }

        return $user->wedding()->first();
    }

    /**
     * @return Collection<int, BannerSubmission>
     */
    #[Computed]
    public function activeBannerSubmissions(): Collection
    {
        $normalizedState = Str::upper(trim($this->stateFilter));
        $normalizedCity = trim($this->cityFilter);

        return BannerSubmission::query()
            ->with(['vendorProfile', 'bannerCycle'])
            ->where('status', BannerSubmission::STATUS_ACTIVE)
            ->whereHas('bannerCycle', function ($query) use ($normalizedState, $normalizedCity): void {
                $query->current();

                if ($normalizedState !== '' || $normalizedCity !== '') {
                    $query->forRegion($normalizedState, $normalizedCity);
                }
            })
            ->orderBy('slot_number')
            ->orderBy('id')
            ->limit(BannerCycle::HARD_MAX_SLOTS)
            ->get();
    }

    #[Computed]
    public function vendors(): LengthAwarePaginator
    {
        $normalizedState = Str::upper(trim($this->stateFilter));
        $normalizedCity = trim($this->cityFilter);

        $vendorQuery = VendorProfile::query()->withCount('visiblePortfolioItems');

        if ($normalizedState !== '') {
            $vendorQuery->where('state', $normalizedState);
        }

        if ($normalizedCity !== '') {
            $vendorQuery->whereRaw('LOWER(TRIM(city)) = ?', [Str::lower($normalizedCity)]);
        }

        if ($this->categoryFilter !== '' && in_array($this->categoryFilter, WeddingVendor::CATEGORIES, true)) {
            $vendorQuery->forCategory($this->categoryFilter);
        }

        if (filled($this->search)) {
            $term = '%'.trim($this->search).'%';
            $vendorQuery->where(function ($builder) use ($term): void {
                $builder->whereLike('business_name', $term, caseSensitive: false)
                    ->orWhereLike('description', $term, caseSensitive: false)
                    ->orWhereLike('city', $term, caseSensitive: false)
                    ->orWhereLike('instagram', $term, caseSensitive: false);
            });
        }

        return $vendorQuery
            ->orderedForShowcase(null, $this->shuffleSeed)
            ->paginate(12);
    }

    /**
     * Load up to 3 preview portfolio items exclusively for paginated vendors with an active paid portfolio.
     *
     * @return Collection<int, Collection<int, VendorPortfolioItem>>
     */
    #[Computed]
    public function portfolioPreviewsByVendorId(): Collection
    {
        $paidVendorIds = $this->vendors->getCollection()
            ->filter(fn (VendorProfile $vendor): bool => $vendor->hasActivePaidPortfolio() && (int) $vendor->visible_portfolio_items_count > 0)
            ->pluck('id')
            ->values()
            ->all();

        if ($paidVendorIds === []) {
            return collect();
        }

        return VendorPortfolioItem::query()
            ->fromSub(
                VendorPortfolioItem::query()
                    ->visible()
                    ->whereIn('vendor_profile_id', $paidVendorIds)
                    ->selectRaw('vendor_portfolio_items.*, ROW_NUMBER() OVER (PARTITION BY vendor_profile_id ORDER BY display_order ASC, id ASC) AS preview_rank'),
                'ranked_portfolio_items',
            )
            ->where('preview_rank', '<=', 3)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->groupBy('vendor_profile_id');
    }

    /**
     * @return list<int>
     */
    #[Computed]
    public function linkedVendorProfileIds(): array
    {
        $coupleWedding = $this->coupleWedding;

        if ($coupleWedding === null) {
            return [];
        }

        return WeddingVendor::query()
            ->where('wedding_id', $coupleWedding->id)
            ->whereNotNull('vendor_profile_id')
            ->pluck('vendor_profile_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    public function render(): View
    {
        $user = Auth::user();
        $canLinkVendors = $user !== null && ($user->isCouple() || $user->isAdmin());
        $coupleWedding = $this->coupleWedding;
        $normalizedState = Str::upper(trim($this->stateFilter));

        $preferredRegionState = filled($coupleWedding?->state)
            ? Str::upper(trim((string) $coupleWedding->state))
            : (filled($user?->state) ? Str::upper(trim((string) $user->state)) : null);
        $preferredRegionCity = filled($coupleWedding?->city)
            ? trim((string) $coupleWedding->city)
            : (filled($user?->city) ? trim((string) $user->city) : null);

        return view('livewire.vendor.vendor-showcase', [
            'user' => $user,
            'canLinkVendors' => $canLinkVendors,
            'coupleWedding' => $coupleWedding,
            'preferredRegionState' => $preferredRegionState,
            'preferredRegionCity' => $preferredRegionCity,
            'activeBannerSubmissions' => $this->activeBannerSubmissions,
            'vendors' => $this->vendors,
            'portfolioPreviewsByVendorId' => $this->portfolioPreviewsByVendorId,
            'linkedVendorProfileIds' => $this->linkedVendorProfileIds,
            'categoryLabels' => WeddingVendor::categoryLabels(),
            'states' => BrazilLocations::states(),
            'citiesForSelectedState' => BrazilLocations::citiesForState($normalizedState),
            'citiesByState' => BrazilLocations::allCitiesByState(),
        ]);
    }

    private function notify(string $message): void
    {
        $this->statusMessage = $message;
        $this->dispatch('toast', message: $message);
    }
}
