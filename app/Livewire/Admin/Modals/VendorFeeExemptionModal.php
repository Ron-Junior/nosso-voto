<?php

namespace App\Livewire\Admin\Modals;

use App\Models\VendorFeeExemption;
use App\Models\VendorProfile;
use App\Services\VendorFeeExemptionService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class VendorFeeExemptionModal extends Component
{
    #[Locked]
    public int $vendorProfileId = 0;

    /**
     * @var list<string>
     */
    public array $selectedFeeTypes = [];

    public string $expiresAt = '';

    public string $reason = '';

    public function mount(int $vendorProfileId = 0): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);
        abort_if($vendorProfileId <= 0, 404);

        $this->vendorProfileId = $vendorProfileId;

        $activeExemptions = $this->vendorProfile->activeFeeExemptions()->get();

        $this->selectedFeeTypes = $activeExemptions
            ->pluck('fee_type')
            ->values()
            ->all();

        $firstExpiring = $activeExemptions
            ->whereNotNull('expires_at')
            ->sortBy('expires_at')
            ->first();

        $this->expiresAt = $firstExpiring?->expires_at?->format('Y-m-d') ?? '';
        $this->reason = (string) ($activeExemptions->sortByDesc('granted_at')->first()?->reason ?? '');
    }

    #[Computed]
    public function vendorProfile(): VendorProfile
    {
        return VendorProfile::query()
            ->with('user')
            ->findOrFail($this->vendorProfileId);
    }

    /**
     * @return Collection<int, VendorFeeExemption>
     */
    #[Computed]
    public function recentHistory(): Collection
    {
        return VendorFeeExemption::query()
            ->with(['grantedBy', 'revokedBy'])
            ->where('vendor_profile_id', $this->vendorProfileId)
            ->latest('granted_at')
            ->latest('id')
            ->limit(10)
            ->get();
    }

    public function save(VendorFeeExemptionService $service): void
    {
        $admin = Auth::user();
        abort_unless($admin?->isAdmin(), 403);

        $rules = [
            'selectedFeeTypes' => ['array'],
            'selectedFeeTypes.*' => ['string', Rule::in(VendorFeeExemption::FEE_TYPES)],
            'expiresAt' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];

        if ($this->selectedFeeTypes !== [] && filled($this->expiresAt)) {
            $rules['expiresAt'][] = 'after_or_equal:today';
        }

        $validated = $this->validate($rules, [
            'selectedFeeTypes.*.in' => 'Selecione apenas módulos válidos.',
            'expiresAt.date' => 'Informe uma data de validade válida.',
            'expiresAt.after_or_equal' => 'A data de expiração não pode estar no passado.',
            'reason.max' => 'O motivo interno deve ter no máximo 255 caracteres.',
        ]);

        $expiresAt = ($validated['selectedFeeTypes'] !== [] && filled($validated['expiresAt'] ?? null))
            ? Carbon::parse($validated['expiresAt'])->endOfDay()
            : null;

        $profile = $this->vendorProfile;

        $service->syncExemptions(
            $profile,
            $validated['selectedFeeTypes'],
            $expiresAt,
            $validated['reason'] ?? null,
            $admin,
        );

        unset($this->vendorProfile, $this->recentHistory);

        $message = $validated['selectedFeeTypes'] === []
            ? "Isenções de {$profile->business_name} atualizadas (nenhuma ativa)."
            : "Isenções de {$profile->business_name} salvas com sucesso.";

        $this->dispatch('vendor-fee-exemptions-updated');
        $this->dispatch('toast', message: $message);
        $this->dispatch('close-modal');
    }

    public function render(): View
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        return view('livewire.admin.modals.vendor-fee-exemption-modal', [
            'vendorProfile' => $this->vendorProfile,
            'recentHistory' => $this->recentHistory,
            'feeTypeLabels' => VendorFeeExemption::feeTypeLabels(),
            'allFeeTypes' => VendorFeeExemption::FEE_TYPES,
        ]);
    }
}
