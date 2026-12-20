<?php

namespace App\Livewire\Wedding;

use App\Models\PinterestInspiration;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Inspirações do Pinterest — Nosso Voto')]
class PinterestBoard extends Component
{
    public string $activeCategory = 'all';

    public string $typeFilter = 'all';

    public string $search = '';

    private bool $refreshSpecialtyVendorsInline = false;

    public function mount(): void
    {
        $this->authorizeCoupleAccess();
    }

    #[On('inspirations-updated')]
    public function refreshBoard(bool $weddingAutoCreated = false): void
    {
        unset($this->wedding);

        if ($weddingAutoCreated) {
            unset($this->specialtyVendors, $this->settings);
            $this->refreshSpecialtyVendorsInline = true;
        }
    }

    public function selectCategory(string $category): void
    {
        $this->authorizeCoupleAccess();
        $this->activeCategory = $this->normalizeCategoryFilter($category);
    }

    public function updatedActiveCategory(string $value): void
    {
        $this->activeCategory = $this->normalizeCategoryFilter($value);
    }

    public function delete(int $inspirationId): void
    {
        $this->deleteInspiration($inspirationId);
    }

    public function deleteInspiration(int $inspirationId): void
    {
        $this->authorizeCoupleAccess();
        $wedding = $this->wedding;

        abort_if($wedding === null, 404);

        $inspiration = $wedding->pinterestInspirations()->findOrFail($inspirationId);
        $inspiration->delete();

        $this->dispatch('toast', message: 'Inspiração removida do moodboard.');
    }

    public function toggleVendorPinterestAuthorization(int $vendorId): void
    {
        $this->authorizeCoupleAccess();
        $wedding = $this->wedding;

        abort_if($wedding === null, 404);

        $vendor = $wedding->vendors()->findOrFail($vendorId);
        abort_unless($vendor->supportsPinterestMoodboard(), 422);

        $vendor->forceFill([
            'is_pinterest_authorized' => ! $vendor->is_pinterest_authorized,
        ])->save();

        unset($this->specialtyVendors, $this->settings);
        $this->refreshSpecialtyVendorsInline = true;

        $message = $vendor->is_pinterest_authorized
            ? "Acesso às inspirações liberado para {$vendor->vendor_name}."
            : "Acesso às inspirações pausado para {$vendor->vendor_name}.";

        $this->dispatch('toast', message: $message);
    }

    public function shouldRenderSpecialtyVendors(): bool
    {
        return $this->refreshSpecialtyVendorsInline;
    }

    public function render(): View
    {
        $this->authorizeCoupleAccess();
        $wedding = $this->wedding;

        $inspirations = collect();
        $countsByCategory = array_fill_keys(PinterestInspiration::CATEGORIES, 0);
        $totalCount = 0;

        if ($wedding !== null) {
            $query = $wedding->pinterestInspirations()->latest('id');
            $hasFilters = false;

            if ($this->activeCategory !== 'all' && in_array($this->activeCategory, PinterestInspiration::CATEGORIES, true)) {
                $query->forCategory($this->activeCategory);
                $hasFilters = true;
            }

            if ($this->typeFilter !== 'all' && in_array($this->typeFilter, PinterestInspiration::TYPES, true)) {
                $query->where('type', $this->typeFilter);
                $hasFilters = true;
            }

            if (filled($this->search)) {
                $term = '%'.trim($this->search).'%';
                $query->where(function ($builder) use ($term): void {
                    $builder->whereLike('title', $term, caseSensitive: false)
                        ->orWhereLike('bride_notes', $term, caseSensitive: false)
                        ->orWhereLike('pinterest_url', $term, caseSensitive: false);
                });
                $hasFilters = true;
            }

            $inspirations = $query->get();

            if (! $hasFilters) {
                foreach ($inspirations as $item) {
                    foreach ($item->allCategories() as $cat) {
                        if (isset($countsByCategory[$cat])) {
                            $countsByCategory[$cat]++;
                        }
                    }
                }

                $totalCount = $inspirations->count();
            } else {
                $groupedCounts = DB::table('pinterest_inspirations')
                    ->crossJoin(DB::raw(
                        'LATERAL jsonb_array_elements_text('
                        ."CASE WHEN jsonb_array_length(COALESCE(pinterest_inspirations.categories, '[]'::jsonb)) > 0 "
                        .'THEN pinterest_inspirations.categories '
                        .'ELSE jsonb_build_array(pinterest_inspirations.category) END'
                        .') AS cat(slug)'
                    ))
                    ->where('pinterest_inspirations.wedding_id', $wedding->id)
                    ->whereIn('cat.slug', PinterestInspiration::CATEGORIES)
                    ->selectRaw('cat.slug AS category, COUNT(DISTINCT pinterest_inspirations.id) AS total')
                    ->groupBy('cat.slug')
                    ->pluck('total', 'category');

                foreach (PinterestInspiration::CATEGORIES as $cat) {
                    $countsByCategory[$cat] = (int) ($groupedCounts[$cat] ?? 0);
                }

                $totalCount = $wedding->pinterestInspirations()->count();
            }
        }

        return view('livewire.wedding.pinterest-board', [
            'wedding' => $wedding,
            'inspirations' => $inspirations,
            'countsByCategory' => $countsByCategory,
            'totalCount' => $totalCount,
            'categoryLabels' => PinterestInspiration::categoryLabels(),
            'typeLabels' => PinterestInspiration::typeLabels(),
            'sourceLabels' => PinterestInspiration::sourceLabels(),
            'vendorCategoryLabels' => WeddingVendor::categoryLabels(),
        ]);
    }

    #[Computed]
    public function wedding(): ?Wedding
    {
        return $this->authorizeCoupleAccess()->wedding()->first();
    }

    /**
     * @return Collection<int, WeddingVendor>
     */
    #[Computed]
    public function specialtyVendors(): Collection
    {
        $wedding = $this->wedding;

        if ($wedding === null) {
            return collect();
        }

        $vendors = $wedding->vendors()
            ->whereIn('category', WeddingVendor::pinterestMoodboardVendorCategories())
            ->orderBy('category')
            ->orderBy('vendor_name')
            ->get();

        if ($vendors->isNotEmpty() && PlatformSetting::current()->paywall_pinterest_inspirations_enabled) {
            $vendors->load('vendorProfile.activeFeeExemptions');
        }

        return $vendors;
    }

    #[Computed]
    public function settings(): ?PlatformSetting
    {
        return $this->specialtyVendors->isNotEmpty() ? PlatformSetting::current() : null;
    }

    private function authorizeCoupleAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isCouple() || $user->isAdmin()), 403);

        return $user;
    }

    private function normalizeCategoryFilter(string $category): string
    {
        if (in_array($category, PinterestInspiration::CATEGORIES, true)) {
            return $category;
        }

        return 'all';
    }
}
