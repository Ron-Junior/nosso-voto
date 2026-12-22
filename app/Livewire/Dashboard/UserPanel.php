<?php

namespace App\Livewire\Dashboard;

use App\Features\BetaShowcaseHighlights;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\WeddingVendor;
use App\Services\VendorContactService;
use App\Services\VendorScheduleService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Painel — Nosso Voto')]
class UserPanel extends Component
{
    #[Url(as: 'aba', except: 'overview')]
    public string $activeTab = 'overview';

    private bool $refreshLinkedWeddingsInline = false;

    public function mount(): void
    {
        abort_unless(Auth::user()?->isVendor(), 403);

        if (! in_array($this->activeTab, ['overview', 'portfolio'], true)) {
            $this->activeTab = 'overview';
        }
    }

    public function setActiveTab(string $tab): void
    {
        $this->authorizeVendorAccess();

        if (in_array($tab, ['overview', 'portfolio'], true)) {
            $this->activeTab = $tab;
        }
    }

    #[On('vendor-profile-updated')]
    #[On('vendor-verification-updated')]
    public function handleVendorProfileUpdated(): void
    {
        unset($this->vendorProfile);
    }

    #[On('vendor-highlights-updated')]
    public function handleVendorHighlightsUpdated(): void
    {
        unset($this->vendorProfile);
    }

    #[On('portfolio-items-updated')]
    public function handlePortfolioItemsUpdated(): void
    {
        unset($this->portfolioItemsCount);
    }

    public function linkEmailWeddingToAgenda(
        int $weddingVendorId,
        VendorScheduleService $scheduleService,
    ): void {
        $user = $this->authorizeVendorAccess();
        $normalizedEmail = Str::lower(trim((string) $user->email));

        abort_if($normalizedEmail === '', 404);

        $weddingVendor = WeddingVendor::query()
            ->with('wedding')
            ->whereNotNull('wedding_id')
            ->whereNull('vendor_profile_id')
            ->whereRaw('LOWER(TRIM(contact_email)) = ?', [$normalizedEmail])
            ->findOrFail($weddingVendorId);

        $profile = $scheduleService->resolveOrCreateProfileForUser($user);
        $weddingVendor->forceFill(['vendor_profile_id' => $profile->id])->save();

        unset($this->vendorProfile, $this->linkedWeddingVendors, $this->scheduleSummary);
        $this->refreshLinkedWeddingsInline = true;

        $coupleTitle = $weddingVendor->wedding?->coupleTitle() ?? $weddingVendor->resolvedCoupleNames();
        $this->dispatch('toast', message: "Casamento de {$coupleTitle} adicionado à sua agenda.");
    }

    public function shouldRenderLinkedWeddings(): bool
    {
        return $this->refreshLinkedWeddingsInline;
    }

    #[Computed]
    public function vendorProfile(): ?VendorProfile
    {
        $user = Auth::user();

        if ($user === null || ! $this->canManageVendorArea($user)) {
            return null;
        }

        $relations = ['serviceRegions', 'activeFeeExemptions'];

        if (BetaShowcaseHighlights::isEnabled()) {
            $relations[] = 'activeRegionalHighlights';
        }

        return $user->vendorProfile()
            ->with($relations)
            ->withCount('portfolioItems')
            ->first();
    }

    #[Computed]
    public function portfolioItemsCount(): int
    {
        $profile = $this->vendorProfile;

        if ($profile === null) {
            return 0;
        }

        if (array_key_exists('portfolio_items_count', $profile->getAttributes())) {
            return (int) $profile->portfolio_items_count;
        }

        return $profile->portfolioItems()->count();
    }

    /**
     * @return array{
     *     totalEntriesCount: int,
     *     upcomingCount: int,
     *     pastCount: int,
     *     totalContracted: float,
     *     totalPaid: float,
     *     remainingToReceive: float,
     * }
     */
    #[Computed]
    public function scheduleSummary(): array
    {
        return app(VendorScheduleService::class)->buildSummary($this->vendorProfile);
    }

    /**
     * @return array{
     *     total30Days: int,
     *     whatsapp30Days: int,
     *     instagram30Days: int,
     *     total7Days: int,
     *     totalAllTime: int,
     *     whatsappSharePercent: int,
     *     instagramSharePercent: int,
     * }
     */
    #[Computed]
    public function contactMetrics(): array
    {
        return app(VendorContactService::class)->buildVendorMetrics($this->vendorProfile);
    }

    /**
     * @return Collection<int, WeddingVendor>
     */
    #[Computed]
    public function linkedWeddingVendors(): Collection
    {
        $user = Auth::user();

        if ($user === null || ! $user->isVendor() || blank($user->email)) {
            return collect();
        }

        $normalizedEmail = Str::lower(trim($user->email));

        return WeddingVendor::query()
            ->with('wedding')
            ->whereNotNull('wedding_id')
            ->whereRaw('LOWER(TRIM(contact_email)) = ?', [$normalizedEmail])
            ->latest('id')
            ->get()
            ->filter(fn (WeddingVendor $vendor): bool => $vendor->wedding !== null)
            ->values();
    }

    public function render(): View
    {
        $user = Auth::user();
        abort_unless($user !== null && $user->isVendor(), 403);

        $isVendorArea = $this->canManageVendorArea($user);
        $vendorProfile = $this->vendorProfile;
        $needsSettings = $this->activeTab === 'overview';

        return view('livewire.dashboard.user-panel', [
            'user' => $user,
            'isVendorArea' => $isVendorArea,
            'vendorProfile' => $vendorProfile,
            'settings' => $needsSettings ? PlatformSetting::current() : null,
            'showcaseHighlightsEnabled' => BetaShowcaseHighlights::isEnabled(),
        ]);
    }

    protected function canManageVendorArea(User $user): bool
    {
        return $user->isVendor();
    }

    protected function authorizeVendorAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && $this->canManageVendorArea($user), 403);

        return $user;
    }
}
