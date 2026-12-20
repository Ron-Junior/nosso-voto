<?php

namespace App\Livewire\Vendor;

use App\Features\BetaShowcaseHighlights;
use App\Models\BannerCycle;
use App\Models\BannerSubmission;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorFeeExemption;
use App\Models\VendorProfile;
use App\Services\BannerCycleService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class VendorBannerCyclesSection extends Component
{
    public ?int $selected_banner_cycle_id = null;

    public string $banner_headline = '';

    public ?string $banner_image_url = null;

    public ?string $banner_cta_link = null;

    public function mount(): void
    {
        abort_unless(BetaShowcaseHighlights::isEnabled(), 403);
        $user = Auth::user();

        if ($user === null || ! $this->canManageVendorArea($user)) {
            return;
        }

        $this->syncDefaultBannerSelection();
    }

    #[On('vendor-profile-updated')]
    public function handleVendorProfileUpdated(): void
    {
        unset($this->vendorProfile, $this->activeBannerCycles, $this->vendorBannerSubmissions);
        $this->syncDefaultBannerSelection();
    }

    public function updatedSelectedBannerCycleId(): void
    {
        $profile = $this->vendorProfile;

        if ($profile === null || $this->selected_banner_cycle_id === null) {
            return;
        }

        $existing = BannerSubmission::query()
            ->where('banner_cycle_id', $this->selected_banner_cycle_id)
            ->where('vendor_profile_id', $profile->id)
            ->first();

        if ($existing !== null) {
            $this->banner_headline = $existing->headline;
            $this->banner_image_url = $existing->banner_image_url;
            $this->banner_cta_link = $existing->cta_link;
        }
    }

    public function submitToBannerCycle(BannerCycleService $bannerCycleService): void
    {
        abort_unless(BetaShowcaseHighlights::isEnabled(), 403);
        $this->authorizeVendorAccess();
        $profile = $this->vendorProfile;

        if ($profile === null) {
            $this->addError('banner_submission', 'Configure seu perfil profissional antes de enviar candidatura ao Banner Principal.');

            return;
        }

        $validated = $this->validate([
            'selected_banner_cycle_id' => ['required', 'integer', 'exists:banner_cycles,id'],
            'banner_headline' => ['required', 'string', 'max:160'],
            'banner_image_url' => ['nullable', 'url', 'max:2048'],
            'banner_cta_link' => ['nullable', 'url', 'max:2048'],
        ], [
            'selected_banner_cycle_id.required' => 'Selecione um ciclo ativo para enviar sua candidatura.',
            'selected_banner_cycle_id.exists' => 'O ciclo de banner selecionado não foi encontrado.',
            'banner_headline.required' => 'Informe um título ou chamada de destaque para o banner.',
            'banner_headline.max' => 'A chamada do banner deve ter no máximo 160 caracteres.',
            'banner_image_url.url' => 'Informe uma URL válida para a imagem do banner.',
            'banner_cta_link.url' => 'Informe uma URL válida para o link de destino.',
        ]);

        $cycle = BannerCycle::query()->findOrFail($validated['selected_banner_cycle_id']);

        try {
            $submission = $bannerCycleService->submitVendor($cycle, $profile, [
                'headline' => $validated['banner_headline'],
                'banner_image_url' => $validated['banner_image_url'],
                'cta_link' => $validated['banner_cta_link'],
            ]);
        } catch (InvalidArgumentException $exception) {
            $this->addError('banner_submission', $exception->getMessage());

            return;
        }

        unset($this->activeBannerCycles, $this->vendorBannerSubmissions);

        $message = match ($submission->status) {
            BannerSubmission::STATUS_WAITLIST => 'Candidatura registrada na Lista de Espera deste ciclo (as 5 vagas já estão preenchidas).',
            BannerSubmission::STATUS_ACTIVE => 'Dados do seu banner ativo atualizados com sucesso.',
            default => 'Candidatura ao Banner Principal enviada com sucesso! Aguarde a aprovação.',
        };

        $this->dispatch('toast', message: $message);
    }

    #[Computed]
    public function vendorProfile(): ?VendorProfile
    {
        $user = Auth::user();

        if ($user === null || ! $this->canManageVendorArea($user)) {
            return null;
        }

        return $user->vendorProfile()
            ->with(['serviceRegions', 'activeFeeExemptions'])
            ->first();
    }

    /**
     * @return Collection<int, BannerCycle>
     */
    #[Computed]
    public function activeBannerCycles(): Collection
    {
        $profile = $this->vendorProfile;

        if ($profile === null) {
            return collect();
        }

        $query = BannerCycle::query()
            ->openForSubmissions()
            ->withCount([
                'submissions as active_slots_count' => fn ($query) => $query->where('status', BannerSubmission::STATUS_ACTIVE),
            ])
            ->orderBy('starts_at');

        if (! $profile->serves_nationwide) {
            $query->forRegions($profile->serviceRegionSlugs());
        }

        return $query->get();
    }

    /**
     * @return Collection<int, BannerSubmission>
     */
    #[Computed]
    public function vendorBannerSubmissions(): Collection
    {
        $profile = $this->vendorProfile;
        $cycles = $this->activeBannerCycles;

        if ($profile === null || $cycles->isEmpty()) {
            return collect();
        }

        return BannerSubmission::query()
            ->where('vendor_profile_id', $profile->id)
            ->whereIn('banner_cycle_id', $cycles->pluck('id'))
            ->get()
            ->keyBy('banner_cycle_id');
    }

    public function render(): View
    {
        abort_unless(BetaShowcaseHighlights::isEnabled(), 403);
        $this->authorizeVendorAccess();
        $activeBannerCycles = $this->activeBannerCycles;

        $bannerProfile = $this->vendorProfile;

        return view('livewire.vendor.vendor-banner-cycles-section', [
            'bannerProfile' => $bannerProfile,
            'bannerExemption' => $bannerProfile?->activeFeeExemption(VendorFeeExemption::TYPE_BANNER_CYCLE),
            'bannerSettings' => $activeBannerCycles->isEmpty() ? PlatformSetting::current() : null,
            'activeBannerCycles' => $activeBannerCycles,
            'vendorBannerSubmissions' => $this->vendorBannerSubmissions,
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

    protected function syncDefaultBannerSelection(): void
    {
        $cycles = $this->activeBannerCycles;

        if ($cycles->isEmpty()) {
            $this->selected_banner_cycle_id = null;

            return;
        }

        if ($this->selected_banner_cycle_id === null || ! $cycles->contains('id', $this->selected_banner_cycle_id)) {
            $firstCycle = $cycles->first();
            $this->selected_banner_cycle_id = $firstCycle->id;

            $existing = $this->vendorBannerSubmissions->get($firstCycle->id);

            if (blank($this->banner_headline) && $existing !== null) {
                $this->banner_headline = $existing->headline;
                $this->banner_image_url = $existing->banner_image_url;
                $this->banner_cta_link = $existing->cta_link;
            }
        }
    }
}
