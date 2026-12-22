<?php

namespace App\Livewire\Vendor;

use App\Features\BetaShowcaseHighlights;
use App\Models\VendorProfile;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use App\Services\WeddingVendorLinkService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class VendorDetailModal extends Component
{
    public ?int $vendorId = null;

    public string $preferredCategory = '';

    public string $activeRegionSlug = '';

    public function mount(
        ?int $initialVendorId = null,
        string $preferredCategory = '',
        string $activeRegionSlug = '',
    ): void {
        $this->vendorId = $initialVendorId;
        $this->preferredCategory = $preferredCategory;
        $this->activeRegionSlug = $activeRegionSlug;
    }

    #[On('open-vendor-details')]
    public function open(
        int $vendorProfileId,
        string $preferredCategory = '',
        string $activeRegionSlug = '',
    ): void {
        $this->vendorId = $vendorProfileId;
        $this->preferredCategory = $preferredCategory;
        $this->activeRegionSlug = $activeRegionSlug;
        unset($this->selectedVendor, $this->isLinkedToCoupleWedding);

        abort_if($this->selectedVendor === null, 404);
    }

    public function close(): void
    {
        $this->vendorId = null;
        unset($this->selectedVendor, $this->isLinkedToCoupleWedding);
    }

    public function linkVendorToWedding(WeddingVendorLinkService $linkService): void
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isCouple() || $user->isAdmin()), 403);
        abort_if($this->vendorId === null, 404);

        $vendorProfile = VendorProfile::query()->findOrFail($this->vendorId);
        $result = $linkService->linkVendorProfileToCouple($user, $vendorProfile, $this->preferredCategory);

        unset($this->isLinkedToCoupleWedding);
        $this->dispatch('vendor-linked-to-wedding', vendorProfileId: $vendorProfile->id);
        $this->dispatch('toast', message: $result['message']);
    }

    #[Computed]
    public function selectedVendor(): ?VendorProfile
    {
        if ($this->vendorId === null) {
            return null;
        }

        $relations = ['serviceRegions', 'activeFeeExemptions'];

        if (BetaShowcaseHighlights::isEnabled()) {
            $relations[] = 'activeRegionalHighlights';
        }

        $vendor = VendorProfile::query()
            ->with($relations)
            ->find($this->vendorId);

        if ($vendor !== null && $vendor->canDisplayPublicPortfolio()) {
            $vendor->loadMissing('visiblePortfolioItems');
        }

        return $vendor;
    }

    #[Computed]
    public function canLinkVendors(): bool
    {
        $user = Auth::user();

        return $user !== null && ($user->isCouple() || $user->isAdmin());
    }

    #[Computed]
    public function coupleWedding(): ?Wedding
    {
        if (! $this->canLinkVendors) {
            return null;
        }

        return Auth::user()?->wedding()->first();
    }

    #[Computed]
    public function isLinkedToCoupleWedding(): bool
    {
        if ($this->vendorId === null || ! $this->canLinkVendors) {
            return false;
        }

        $wedding = $this->coupleWedding;

        if ($wedding === null) {
            return false;
        }

        return WeddingVendor::query()
            ->where('wedding_id', $wedding->id)
            ->where('vendor_profile_id', $this->vendorId)
            ->exists();
    }

    public function render(): View
    {
        return view('livewire.vendor.vendor-detail-modal', [
            'showcaseHighlightsEnabled' => BetaShowcaseHighlights::isEnabled(),
        ]);
    }
}
