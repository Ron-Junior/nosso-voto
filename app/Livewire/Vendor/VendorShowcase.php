<?php

namespace App\Livewire\Vendor;

use App\Features\BetaShowcaseHighlights;
use App\Models\BannerCycle;
use App\Models\BannerSubmission;
use App\Models\VendorPortfolioItem;
use App\Models\VendorProfile;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use App\Services\WeddingVendorLinkService;
use App\Support\BrazilRegions;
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

    #[Url(as: 'regiao', except: '')]
    public string $regionFilter = '';

    #[Url(as: 'cidade', except: '')]
    public string $cityContext = '';

    #[Url(as: 'categoria', except: '')]
    public string $categoryFilter = '';

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    #[Locked]
    public string $shuffleSeed = '';

    #[Locked]
    public ?int $initialVendorId = null;

    public function mount(?string $slug = null): void
    {
        $this->shuffleSeed = Str::random(12);

        $this->regionFilter = Str::lower(trim($this->regionFilter));
        $this->cityContext = trim($this->cityContext);

        // Retrocompatibilidade com URLs legadas (?uf=SP&cidade=Campinas)
        if ($this->regionFilter === '') {
            $legacyState = trim((string) request()->query('uf', ''));
            $legacyCity = trim((string) request()->query('cidade', $this->cityContext));

            if ($legacyState !== '' || $legacyCity !== '') {
                $resolvedRegion = BrazilRegions::resolveRegion($legacyCity, $legacyState);

                if ($resolvedRegion !== null) {
                    $this->regionFilter = $resolvedRegion;
                    $this->cityContext = $legacyCity !== '' ? $legacyCity : '';
                } else {
                    $this->cityContext = '';
                }
            }
        } elseif (! BrazilRegions::isValid($this->regionFilter)) {
            $resolved = BrazilRegions::resolveRegionForCity($this->regionFilter);

            if ($resolved !== null) {
                if ($this->cityContext === '') {
                    $this->cityContext = trim($this->regionFilter);
                }
                $this->regionFilter = $resolved;
            } else {
                $this->regionFilter = '';
                $this->cityContext = '';
            }
        }

        if ($slug !== null) {
            $profile = VendorProfile::query()->where('slug', $slug)->firstOrFail();
            $this->initialVendorId = $profile->id;
        }
    }

    public function updatedRegionFilter(): void
    {
        $normalized = Str::lower(trim($this->regionFilter));

        if ($normalized === '') {
            $this->regionFilter = '';
            $this->cityContext = '';
        } elseif (! BrazilRegions::isValid($normalized)) {
            $resolved = BrazilRegions::resolveRegionForCity($normalized);

            if ($resolved !== null) {
                $this->cityContext = trim($this->regionFilter);
                $this->regionFilter = $resolved;
            } else {
                $this->regionFilter = '';
                $this->cityContext = '';
            }
        } else {
            $this->regionFilter = $normalized;
        }

        $this->refreshBannersIsland();
        $this->resetPage();
    }

    public function selectRegion(string $regionSlug, string $cityContext = ''): void
    {
        $normalized = Str::lower(trim($regionSlug));

        if ($normalized === '' || ! BrazilRegions::isValid($normalized)) {
            $this->clearRegionFilter();

            return;
        }

        $this->regionFilter = $normalized;
        $this->cityContext = trim($cityContext);

        $this->refreshBannersIsland();
        $this->resetPage();
    }

    public function clearRegionFilter(): void
    {
        $this->regionFilter = '';
        $this->cityContext = '';

        $this->refreshBannersIsland();
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function applyCoupleRegion(): void
    {
        $user = Auth::user();
        $wedding = $this->coupleWedding;

        $regionState = $wedding?->state ?? $user?->state;
        $regionCity = $wedding?->city ?? $user?->city;

        $resolvedRegion = BrazilRegions::resolveRegion($regionCity, $regionState);

        if ($resolvedRegion === null) {
            return;
        }

        $this->regionFilter = $resolvedRegion;
        $this->cityContext = filled($regionCity) ? trim((string) $regionCity) : '';

        $this->refreshBannersIsland();
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->regionFilter = '';
        $this->cityContext = '';
        $this->categoryFilter = '';
        $this->search = '';

        $this->refreshBannersIsland();
        $this->resetPage();
    }

    public function openVendorDetails(int $vendorProfileId): void
    {
        $profile = VendorProfile::query()->findOrFail($vendorProfileId);
        $this->dispatch(
            'open-vendor-details',
            vendorProfileId: $profile->id,
            preferredCategory: $this->categoryFilter,
            activeRegionSlug: $this->regionFilter,
        );
    }

    #[On('vendor-linked-to-wedding')]
    public function handleVendorLinkedToWedding(): void
    {
        unset($this->coupleWedding, $this->linkedVendorProfileIds);
        $this->refreshBannersIsland(resetComputed: false);
    }

    public function linkVendorToWedding(int $vendorProfileId, WeddingVendorLinkService $linkService): void
    {
        $user = Auth::user();

        abort_unless($user !== null && $user->isCouple(), 403);

        $vendorProfile = VendorProfile::query()->findOrFail($vendorProfileId);
        $result = $linkService->linkVendorProfileToCouple($user, $vendorProfile, $this->categoryFilter);

        unset($this->coupleWedding, $this->linkedVendorProfileIds);
        $this->refreshBannersIsland(resetComputed: false);
        $this->dispatch('toast', message: $result['message']);
    }

    #[Computed]
    public function coupleWedding(): ?Wedding
    {
        $user = Auth::user();

        if ($user === null || ! $user->isCouple()) {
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
        if (! BetaShowcaseHighlights::isEnabled()) {
            return collect();
        }

        $regionSlug = BrazilRegions::isValid($this->regionFilter) ? $this->regionFilter : null;

        return BannerSubmission::query()
            ->with(['vendorProfile', 'bannerCycle'])
            ->where('status', BannerSubmission::STATUS_ACTIVE)
            ->whereHas('vendorProfile', fn ($query) => $query->visibleInDirectory())
            ->whereHas('bannerCycle', function ($query) use ($regionSlug): void {
                $query->current();

                if ($regionSlug !== null) {
                    $query->forRegion($regionSlug);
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
        $regionSlug = BrazilRegions::isValid($this->regionFilter) ? $this->regionFilter : null;
        $highlightsEnabled = BetaShowcaseHighlights::isEnabled();

        $vendorQuery = VendorProfile::query()
            ->visibleInDirectory()
            ->select('vendor_profiles.*')
            ->with(['serviceRegions', 'activeFeeExemptions']);

        if ($highlightsEnabled) {
            $vendorQuery->withHighlightFlagForRegion($regionSlug);
        }

        if ($regionSlug !== null) {
            $vendorQuery->forRegion($regionSlug, includeHighlights: $highlightsEnabled);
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
            ->orderedForShowcase(null, $this->shuffleSeed, $regionSlug, includeHighlights: $highlightsEnabled)
            ->paginate(12);
    }

    /**
     * Load up to 3 preview portfolio items (and total visible count) exclusively for verified vendors.
     *
     * Executes zero queries on vendor_portfolio_items when no paginated vendor is verified.
     *
     * @return Collection<int, Collection<int, VendorPortfolioItem>>
     */
    #[Computed]
    public function portfolioPreviewsByVendorId(): Collection
    {
        $verifiedVendorIds = $this->vendors->getCollection()
            ->filter(fn (VendorProfile $vendor): bool => $vendor->canDisplayPublicPortfolio())
            ->pluck('id')
            ->values()
            ->all();

        if ($verifiedVendorIds === []) {
            return collect();
        }

        return VendorPortfolioItem::query()
            ->fromSub(
                VendorPortfolioItem::query()
                    ->visible()
                    ->whereIn('vendor_profile_id', $verifiedVendorIds)
                    ->selectRaw('vendor_portfolio_items.*, ROW_NUMBER() OVER (PARTITION BY vendor_profile_id ORDER BY display_order ASC, id ASC) AS preview_rank, COUNT(*) OVER (PARTITION BY vendor_profile_id) AS total_visible_count'),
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
        $canLinkVendors = $user !== null && $user->isCouple();
        $coupleWedding = $this->coupleWedding;

        $preferredRegionState = filled($coupleWedding?->state)
            ? Str::upper(trim((string) $coupleWedding->state))
            : (filled($user?->state) ? Str::upper(trim((string) $user->state)) : null);
        $preferredRegionCity = filled($coupleWedding?->city)
            ? trim((string) $coupleWedding->city)
            : (filled($user?->city) ? trim((string) $user->city) : null);
        $preferredRegionSlug = BrazilRegions::resolveRegion($preferredRegionCity, $preferredRegionState);
        $preferredRegionName = BrazilRegions::name($preferredRegionSlug);

        $activeRegionSlug = BrazilRegions::isValid($this->regionFilter) ? $this->regionFilter : '';
        $activeRegionName = BrazilRegions::name($activeRegionSlug);

        return view('livewire.vendor.vendor-showcase', [
            'user' => $user,
            'canLinkVendors' => $canLinkVendors,
            'coupleWedding' => $coupleWedding,
            'preferredRegionSlug' => $preferredRegionSlug,
            'preferredRegionName' => $preferredRegionName,
            'preferredRegionCity' => $preferredRegionCity,
            'activeRegionSlug' => $activeRegionSlug,
            'activeRegionName' => $activeRegionName,
            'vendors' => $this->vendors,
            'portfolioPreviewsByVendorId' => $this->portfolioPreviewsByVendorId,
            'linkedVendorProfileIds' => $this->linkedVendorProfileIds,
            'categoryLabels' => WeddingVendor::categoryLabels(),
            'showcaseHighlightsEnabled' => BetaShowcaseHighlights::isEnabled(),
        ]);
    }

    private function refreshBannersIsland(bool $resetComputed = true): void
    {
        if (! BetaShowcaseHighlights::isEnabled()) {
            return;
        }

        if ($resetComputed) {
            unset($this->activeBannerSubmissions);
        }

        $this->renderIsland('showcase-banners');
    }
}
