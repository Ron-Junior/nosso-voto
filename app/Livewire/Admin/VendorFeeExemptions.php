<?php

namespace App\Livewire\Admin;

use App\Models\VendorFeeExemption;
use App\Models\VendorProfile;
use App\Services\VendorFeeExemptionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Fornecedores & Isenções — Admin Nosso Voto')]
class VendorFeeExemptions extends Component
{
    use WithPagination;

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    #[Url(as: 'status', except: 'all')]
    public string $statusFilter = 'all';

    #[Url(as: 'modulo', except: 'all')]
    public string $feeTypeFilter = 'all';

    public function mount(): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        if (! in_array($this->statusFilter, ['all', 'exempt', 'non_exempt', 'expiring_soon', 'hidden'], true)) {
            $this->statusFilter = 'all';
        }

        $this->resetPage();
    }

    public function updatedFeeTypeFilter(): void
    {
        if ($this->feeTypeFilter !== 'all' && ! in_array($this->feeTypeFilter, VendorFeeExemption::FEE_TYPES, true)) {
            $this->feeTypeFilter = 'all';
        }

        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->statusFilter = 'all';
        $this->feeTypeFilter = 'all';
        $this->resetPage();
    }

    #[On('vendor-fee-exemptions-updated')]
    public function handleExemptionsUpdated(): void
    {
        unset($this->vendors, $this->summaryMetrics);
        $this->renderIsland('exemptions-summary');
    }

    public function revokeAll(int $vendorProfileId, VendorFeeExemptionService $service): void
    {
        $admin = Auth::user();
        abort_unless($admin?->isAdmin(), 403);

        $profile = VendorProfile::query()->findOrFail($vendorProfileId);
        $revokedCount = $service->revokeAll($profile, $admin);

        unset($this->vendors, $this->summaryMetrics);
        $this->renderIsland('exemptions-summary');

        $message = $revokedCount > 0
            ? "Todas as isenções ativas de {$profile->business_name} foram revogadas."
            : "Nenhuma isenção ativa encontrada para {$profile->business_name}.";

        $this->dispatch('toast', message: $message);
    }

    public function toggleDirectoryVisibility(int $vendorProfileId): void
    {
        $admin = Auth::user();
        abort_unless($admin?->isAdmin(), 403);

        $profile = VendorProfile::query()->findOrFail($vendorProfileId);
        $nowHidden = ! $profile->is_hidden_from_directory;

        $profile->forceFill([
            'is_hidden_from_directory' => $nowHidden,
        ])->save();

        unset($this->vendors);

        $message = $nowHidden
            ? "{$profile->business_name} foi ocultado da Vitrine pública. O link direto do perfil continua funcionando."
            : "{$profile->business_name} voltou a aparecer na Vitrine pública.";

        $this->dispatch('toast', message: $message);
    }

    /**
     * @return array{
     *     totalVendors: int,
     *     exemptVendors: int,
     *     verifiedExemptVendors: int,
     *     expiringSoonVendors: int,
     * }
     */
    #[Computed]
    public function summaryMetrics(): array
    {
        $now = now();

        return [
            'totalVendors' => VendorProfile::query()->count(),
            'exemptVendors' => VendorProfile::query()->withActiveFeeExemption(null, $now)->count(),
            'verifiedExemptVendors' => VendorProfile::query()
                ->withActiveFeeExemption(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO, $now)
                ->count(),
            'expiringSoonVendors' => VendorProfile::query()
                ->whereHas('activeFeeExemptions', fn ($query) => $query->expiringSoon(7, $now))
                ->count(),
        ];
    }

    #[Computed]
    public function vendors(): LengthAwarePaginator
    {
        $now = now();

        $query = VendorProfile::query()
            ->with(['user', 'activeFeeExemptions.grantedBy']);

        if (filled($this->search)) {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($builder) use ($term): void {
                $builder->whereLike('business_name', $term, caseSensitive: false)
                    ->orWhereLike('city', $term, caseSensitive: false)
                    ->orWhereHas('user', function ($userQuery) use ($term): void {
                        $userQuery->whereLike('name', $term, caseSensitive: false)
                            ->orWhereLike('email', $term, caseSensitive: false);
                    });
            });
        }

        if ($this->statusFilter === 'exempt') {
            $query->withActiveFeeExemption(null, $now);
        } elseif ($this->statusFilter === 'non_exempt') {
            $query->whereDoesntHave('activeFeeExemptions', fn ($q) => $q->active($now));
        } elseif ($this->statusFilter === 'expiring_soon') {
            $query->whereHas('activeFeeExemptions', fn ($q) => $q->expiringSoon(7, $now));
        } elseif ($this->statusFilter === 'hidden') {
            $query->where('is_hidden_from_directory', true);
        }

        if ($this->feeTypeFilter !== 'all' && in_array($this->feeTypeFilter, VendorFeeExemption::FEE_TYPES, true)) {
            $query->withActiveFeeExemption($this->feeTypeFilter, $now);
        }

        return $query
            ->orderBy('business_name')
            ->orderBy('id')
            ->paginate(15);
    }

    public function render(): View
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        return view('livewire.admin.vendor-fee-exemptions', [
            'vendors' => $this->vendors,
            'feeTypeLabels' => VendorFeeExemption::feeTypeLabels(),
        ]);
    }
}
