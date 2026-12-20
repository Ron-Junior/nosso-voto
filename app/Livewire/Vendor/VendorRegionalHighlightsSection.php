<?php

namespace App\Livewire\Vendor;

use App\Features\BetaShowcaseHighlights;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorFeeExemption;
use App\Models\VendorProfile;
use App\Models\VendorRegionalHighlight;
use App\Services\VendorHighlightService;
use App\Support\BrazilRegions;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class VendorRegionalHighlightsSection extends Component
{
    public string $nationwideRegionSlug = '';

    #[On('vendor-profile-updated')]
    public function handleVendorProfileUpdated(): void
    {
        unset($this->vendorProfile, $this->regionalHighlightsBySlug);
    }

    public function activateHighlightForRegion(
        string $regionSlug,
        VendorHighlightService $highlightService,
    ): void {
        abort_unless(BetaShowcaseHighlights::isEnabled(), 403);
        $this->authorizeVendorAccess();
        $profile = $this->vendorProfile;

        if ($profile === null) {
            $this->addError('highlight', 'Configure seu perfil profissional e regiões de atendimento antes de ativar o destaque.');

            return;
        }

        try {
            $highlight = $highlightService->activateForRegion($profile, $regionSlug);
        } catch (InvalidArgumentException $exception) {
            $this->addError('highlight', $exception->getMessage());

            return;
        }

        $this->resetErrorBag('highlight');
        unset($this->vendorProfile, $this->regionalHighlightsBySlug);

        $regionName = BrazilRegions::name($highlight->region_slug) ?? $highlight->region_slug;
        $this->dispatch('vendor-highlights-updated');
        $this->dispatch('toast', message: "Destaque em {$regionName} ativo até {$highlight->expires_at->format('d/m/Y')}!");
    }

    public function activateNationwideHighlight(VendorHighlightService $highlightService): void
    {
        abort_unless(BetaShowcaseHighlights::isEnabled(), 403);
        $slug = trim($this->nationwideRegionSlug);

        if ($slug === '' || ! BrazilRegions::isValid($slug)) {
            $this->addError('highlight', 'Selecione uma região válida para ativar o destaque.');

            return;
        }

        $this->activateHighlightForRegion($slug, $highlightService);
        $this->nationwideRegionSlug = '';
    }

    #[Computed]
    public function vendorProfile(): ?VendorProfile
    {
        $user = Auth::user();

        if ($user === null || ! $this->canManageVendorArea($user)) {
            return null;
        }

        return $user->vendorProfile()
            ->with(['serviceRegions', 'regionalHighlights', 'activeFeeExemptions'])
            ->first();
    }

    /**
     * @return Collection<string, VendorRegionalHighlight>
     */
    #[Computed]
    public function regionalHighlightsBySlug(): Collection
    {
        $profile = $this->vendorProfile;

        if ($profile === null) {
            return collect();
        }

        return $profile->regionalHighlights->keyBy('region_slug');
    }

    #[Computed]
    public function monthlyPrice(): float
    {
        return (float) PlatformSetting::current()->regional_highlight_monthly_price;
    }

    public function render(): View
    {
        abort_unless(BetaShowcaseHighlights::isEnabled(), 403);
        $this->authorizeVendorAccess();
        $profile = $this->vendorProfile;
        $highlightsBySlug = $this->regionalHighlightsBySlug;

        $regionSlugs = [];

        if ($profile !== null) {
            $regionSlugs = $profile->serviceRegionSlugs();

            foreach ($highlightsBySlug as $slug => $highlight) {
                if ($highlight->isActive() && ! in_array($slug, $regionSlugs, true)) {
                    $regionSlugs[] = $slug;
                }
            }
        }

        return view('livewire.vendor.vendor-regional-highlights-section', [
            'highlightProfile' => $profile,
            'regionSlugs' => $regionSlugs,
            'highlightsBySlug' => $highlightsBySlug,
            'monthlyPrice' => $this->monthlyPrice,
            'highlightExemption' => $profile?->activeFeeExemption(VendorFeeExemption::TYPE_REGIONAL_HIGHLIGHT),
        ]);
    }

    protected function canManageVendorArea(User $user): bool
    {
        return $user->isVendor() || $user->isAdmin();
    }

    protected function authorizeVendorAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && $this->canManageVendorArea($user), 403);

        return $user;
    }
}
