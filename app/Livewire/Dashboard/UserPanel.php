<?php

namespace App\Livewire\Dashboard;

use App\Models\BannerCycle;
use App\Models\BannerSubmission;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorPortfolioItem;
use App\Models\VendorProfile;
use App\Models\WeddingVendor;
use App\Services\BannerCycleService;
use App\Services\VendorScheduleService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use InvalidArgumentException;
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

    public string $statusMessage = '';

    // Banner submission fields
    public ?int $selected_banner_cycle_id = null;

    public string $banner_headline = '';

    public ?string $banner_image_url = null;

    public ?string $banner_cta_link = null;

    private bool $refreshLinkedWeddingsInline = false;

    private bool $refreshBannerCyclesInline = false;

    public function mount(): void
    {
        if (! in_array($this->activeTab, ['overview', 'portfolio'], true)) {
            $this->activeTab = 'overview';
        }

        $user = Auth::user();

        if ($user === null || ! $this->canManageVendorArea($user)) {
            return;
        }

        if ($this->activeTab === 'overview') {
            $this->syncDefaultBannerSelection();
        }
    }

    public function setActiveTab(string $tab): void
    {
        $this->statusMessage = '';

        if (in_array($tab, ['overview', 'portfolio'], true)) {
            $this->activeTab = $tab;

            if ($tab === 'overview') {
                $this->syncDefaultBannerSelection();
            }
        }
    }

    #[On('vendor-profile-updated')]
    public function handleVendorProfileUpdated(): void
    {
        unset($this->vendorProfile, $this->activeBannerCycles, $this->vendorBannerSubmissions);
        $this->syncDefaultBannerSelection();
        $this->refreshBannerCyclesInline = true;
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
        $this->notify("Casamento de {$coupleTitle} adicionado à sua agenda.");
    }

    public function activateRegionalHighlight(): void
    {
        $user = $this->authorizeVendorAccess();
        $profile = $this->vendorProfile;

        if ($profile === null) {
            $this->addError('highlight', 'Configure seu perfil profissional com cidade e estado antes de ativar o Destaque Regional.');

            return;
        }

        $baseDate = $profile->hasActiveRegionalHighlight() && $profile->highlight_expires_at !== null
            ? $profile->highlight_expires_at->copy()
            : now();

        $profile->update([
            'is_regional_highlight' => true,
            'highlight_expires_at' => $baseDate->addMonth(),
        ]);

        $freshProfile = $profile->fresh();
        $user->setRelation('vendorProfile', $freshProfile);
        unset($this->vendorProfile);

        $this->notify('Destaque Regional ativado por 30 dias! Seu perfil entra na rotação randômica no topo da Vitrine.');
    }

    public function updatedSelectedBannerCycleId(): void
    {
        $this->statusMessage = '';
        $this->refreshBannerCyclesInline = true;
        $user = Auth::user();

        if ($user === null || $this->selected_banner_cycle_id === null) {
            return;
        }

        $profile = $this->vendorProfile;

        if ($profile === null) {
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
        $this->authorizeVendorAccess();
        $this->refreshBannerCyclesInline = true;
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

        $this->notify($message);
    }

    public function regenerateToken(): void
    {
        $user = Auth::user();

        abort_unless($user !== null, 403);

        $user->regenerateApiToken();

        $this->notify('Novo token de integração gerado com sucesso.');
    }

    public function shouldRenderLinkedWeddings(): bool
    {
        return $this->refreshLinkedWeddingsInline;
    }

    public function shouldRenderBannerCycles(): bool
    {
        return $this->refreshBannerCyclesInline;
    }

    #[Computed]
    public function vendorProfile(): ?VendorProfile
    {
        $user = Auth::user();

        if ($user === null || ! $this->canManageVendorArea($user)) {
            return null;
        }

        return $user->vendorProfile()->first();
    }

    #[Computed]
    public function portfolioItemsCount(): int
    {
        return $this->vendorProfile?->portfolioItems()->count() ?? 0;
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

    /**
     * Apply shared status and search filters across list and calendar queries.
     *
     * @param  Builder<WeddingVendor>  $query
     */
    protected function applyScheduleFilters(Builder $query): void
    {
        if ($this->statusFilter !== 'all' && in_array($this->statusFilter, WeddingVendor::STATUSES, true)) {
            $query->where('wedding_vendors.status', $this->statusFilter);
        }

        if (filled($this->search)) {
            $term = '%'.trim($this->search).'%';
            $query->where(function (Builder $builder) use ($term): void {
                $builder->whereLike('wedding_vendors.couple_names', $term, caseSensitive: false)
                    ->orWhereLike('wedding_vendors.event_city', $term, caseSensitive: false)
                    ->orWhereLike('wedding_vendors.event_venue', $term, caseSensitive: false)
                    ->orWhereLike('wedding_vendors.contact_name', $term, caseSensitive: false)
                    ->orWhereLike('wedding_vendors.notes', $term, caseSensitive: false)
                    ->orWhereLike('weddings.partner_1_name', $term, caseSensitive: false)
                    ->orWhereLike('weddings.partner_2_name', $term, caseSensitive: false)
                    ->orWhereLike('weddings.city', $term, caseSensitive: false)
                    ->orWhereLike('weddings.venue_name', $term, caseSensitive: false)
                    ->orWhereRaw("(COALESCE(weddings.partner_1_name, '') || ' & ' || COALESCE(weddings.partner_2_name, '')) ILIKE ?", [$term]);
            });
        }
    }

    /**
     * Find weddings where the authenticated vendor's email is registered as contact.
     *
     * @return Collection<int, WeddingVendor>
     */
    private function resolveLinkedWeddingVendors(?User $user): Collection
    {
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

    private function fillProfileForm(VendorProfile $profile): void
    {
        $this->business_name = $profile->business_name;
        $this->profile_category = $profile->category;
        $this->profile_categories = $profile->allCategories();
        $this->state = $profile->state;
        $this->city = $profile->city;
        $this->whatsapp = $profile->whatsapp;
        $this->instagram = $profile->instagram;
        $this->description = $profile->description;
        $this->cover_image_url = $profile->cover_image_url;
        $this->price_from = $profile->price_from !== null
            ? number_format((float) $profile->price_from, 2, '.', '')
            : null;
    }

    private function prefillProfileFormFromUser(User $user): void
    {
        $userState = filled($user->state) ? Str::upper(trim((string) $user->state)) : '';
        $hasValidState = in_array($userState, BrazilLocations::stateCodes(), true);

        $this->business_name = $user->name;
        $this->profile_category = 'fotografia';
        $this->profile_categories = ['fotografia'];
        $this->state = $hasValidState ? $userState : 'SP';
        $this->city = $hasValidState && BrazilLocations::isValidCityForState($this->state, $user->city)
            ? trim((string) $user->city)
            : '';
        $this->whatsapp = '';
        $this->instagram = null;
        $this->description = null;
        $this->cover_image_url = null;
        $this->price_from = null;
    }

    protected function resetScheduleForm(): void
    {
        $this->editingEntryId = null;
        $this->couple_names = '';
        $this->event_date = null;
        $this->event_city = null;
        $this->event_venue = null;
        $this->contact_name = null;
        $this->contact_phone = null;
        $this->contact_email = null;
        $this->contracted_amount = '0.00';
        $this->paid_amount = '0.00';
        $this->status = WeddingVendor::STATUS_CONTRACTED;
        $this->notes = null;
        $this->resetValidation();
    }

    private function refreshCachedVendorProfile(User $user, VendorProfile $profile): void
    {
        $freshProfile = $profile->fresh();
        $user->setRelation('vendorProfile', $freshProfile);
        $this->cachedVendorProfile = $freshProfile;
        $this->vendorProfileLoaded = true;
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

            $orderedIds = $items->pluck('id')->all();
            [$orderedIds[$currentIndex], $orderedIds[$targetIndex]] = [$orderedIds[$targetIndex], $orderedIds[$currentIndex]];

            foreach ($orderedIds as $position => $id) {
                VendorPortfolioItem::query()
                    ->where('vendor_profile_id', $profile->id)
                    ->whereKey($id)
                    ->update(['display_order' => $position + 1]);
            }

            return true;
        });

        if ($moved) {
            $this->notify('Ordem do portfólio atualizada.');
        }
    }

    protected function notify(string $message): void
    {
        $this->statusMessage = $message;
        $this->dispatch('toast', message: $message);
    }
}
