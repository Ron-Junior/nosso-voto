<?php

namespace App\Livewire\Wedding;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingEvent;
use App\Models\WeddingVendor;
use App\Services\WeddingCalendarService;
use App\Services\WeddingChecklistService;
use App\Support\BrazilLocations;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Painel dos Noivos — Nosso Voto')]
class CoupleDashboard extends Component
{
    public string $partner_1_name = '';

    public string $partner_2_name = '';

    public ?string $wedding_date = null;

    public string $city = '';

    public string $state = '';

    public ?string $venue_name = null;

    public string $estimated_budget = '0.00';

    public string $categoryFilter = 'all';

    public string $statusFilter = 'all';

    public string $search = '';

    public function mount(): void
    {
        $user = $this->authorizeCoupleAccess();
        $wedding = $this->wedding;

        if ($wedding !== null) {
            $this->estimated_budget = number_format((float) $wedding->estimated_budget, 2, '.', '');

            return;
        }

        $this->prefillCoupleNamesFromUser($user);
    }

    #[On('wedding-settings-saved')]
    public function handleWeddingSettingsSaved(): void
    {
        unset($this->wedding, $this->vendorDashboardData, $this->checklistSummary, $this->upcomingEvents);
        $wedding = $this->wedding;

        if ($wedding !== null) {
            $this->estimated_budget = number_format((float) $wedding->estimated_budget, 2, '.', '');
        }

        $this->renderIsland('checklist-summary');
        $this->renderIsland('upcoming-events');
    }

    #[On('wedding-vendor-saved')]
    public function handleVendorSaved(): void
    {
        unset($this->vendorDashboardData, $this->checklistSummary);
        $this->renderIsland('checklist-summary');
    }

    public function updatedSearch(): void
    {
        unset($this->vendorDashboardData);
    }

    public function updatedCategoryFilter(): void
    {
        unset($this->vendorDashboardData);
    }

    public function updatedStatusFilter(): void
    {
        unset($this->vendorDashboardData);
    }

    public function updatedState(): void
    {
        $this->state = Str::upper(trim($this->state));

        if (! BrazilLocations::isValidCityForState($this->state, $this->city)) {
            $this->city = '';
        }
    }

    public function saveWedding(): void
    {
        $user = $this->authorizeCoupleAccess();

        $this->state = Str::upper(trim($this->state));
        $this->city = trim($this->city);

        $validated = $this->validate([
            'partner_1_name' => ['required', 'string', 'max:120'],
            'partner_2_name' => ['required', 'string', 'max:120'],
            'wedding_date' => ['nullable', 'date'],
            'state' => ['required', 'string', Rule::in(BrazilLocations::stateCodes())],
            'city' => ['required', 'string', Rule::in(BrazilLocations::citiesForState($this->state))],
            'venue_name' => ['nullable', 'string', 'max:255'],
            'estimated_budget' => ['required', 'numeric', 'min:0'],
        ], [
            'partner_1_name.required' => 'Informe o nome do primeiro noivo(a).',
            'partner_2_name.required' => 'Informe o nome do segundo noivo(a).',
            'wedding_date.date' => 'Informe uma data válida para o casamento.',
            'state.required' => 'Selecione o estado (UF) do casamento.',
            'state.in' => 'Selecione um estado (UF) válido.',
            'city.required' => 'Selecione a cidade do casamento.',
            'city.in' => 'Selecione uma cidade válida para o estado escolhido.',
            'estimated_budget.required' => 'Informe o orçamento pretendido.',
            'estimated_budget.numeric' => 'O orçamento deve ser um valor numérico.',
            'estimated_budget.min' => 'O orçamento não pode ser negativo.',
        ]);

        $payload = [
            'partner_1_name' => trim($validated['partner_1_name']),
            'partner_2_name' => trim($validated['partner_2_name']),
            'wedding_date' => filled($validated['wedding_date']) ? $validated['wedding_date'] : null,
            'city' => trim($validated['city']),
            'state' => Str::upper(trim($validated['state'])),
            'venue_name' => filled($validated['venue_name']) ? trim((string) $validated['venue_name']) : null,
            'estimated_budget' => $validated['estimated_budget'],
        ];

        $wedding = $this->wedding;

        if ($wedding !== null) {
            $wedding->update($payload);
            $message = 'Dados do casamento atualizados com sucesso.';
        } else {
            $wedding = Wedding::query()->create([
                'user_id' => $user->id,
                ...$payload,
            ]);
            $message = 'Casamento criado com sucesso! Agora você pode cadastrar seus fornecedores.';
        }

        $freshWedding = $wedding->fresh();
        $user->setRelation('wedding', $freshWedding);
        unset($this->wedding, $this->vendorDashboardData, $this->checklistSummary, $this->upcomingEvents);
        $this->renderIsland('checklist-summary');
        $this->renderIsland('upcoming-events');

        $this->estimated_budget = number_format((float) $freshWedding->estimated_budget, 2, '.', '');
        $this->reset(['partner_1_name', 'partner_2_name', 'wedding_date', 'city', 'state', 'venue_name']);
        $this->dispatch('toast', message: $message);
    }

    public function saveBudget(): void
    {
        $this->authorizeCoupleAccess();
        $wedding = $this->wedding;

        if ($wedding === null) {
            $this->dispatch('open-modal', modal: 'wedding.settings', title: 'Dados do Casamento', maxWidth: 'xl');

            return;
        }

        $validated = $this->validate([
            'estimated_budget' => ['required', 'numeric', 'min:0'],
        ], [
            'estimated_budget.required' => 'Informe o orçamento pretendido.',
            'estimated_budget.numeric' => 'O orçamento deve ser um valor numérico.',
            'estimated_budget.min' => 'O orçamento não pode ser negativo.',
        ]);

        $wedding->update([
            'estimated_budget' => $validated['estimated_budget'],
        ]);

        $freshWedding = $wedding->fresh();
        unset($this->wedding, $this->vendorDashboardData);
        $this->estimated_budget = number_format((float) $freshWedding->estimated_budget, 2, '.', '');
        $this->dispatch('toast', message: 'Orçamento pretendido atualizado com sucesso.');
    }

    public function deleteVendor(int $vendorId): void
    {
        $wedding = $this->requireWedding();
        $vendor = $wedding->vendors()->findOrFail($vendorId);
        $vendor->delete();
        unset($this->vendorDashboardData, $this->checklistSummary);
        $this->renderIsland('checklist-summary');

        $this->dispatch('toast', message: 'Fornecedor removido do planejamento.');
    }

    public function regenerateVendorInviteToken(int $vendorId): void
    {
        $wedding = $this->requireWedding();
        $vendor = $wedding->vendors()->findOrFail($vendorId);
        $vendor->regenerateInviteToken();
        unset($this->vendorDashboardData);

        $this->dispatch('toast', message: "Novo link de acesso gerado para {$vendor->vendor_name}.");
    }

    public function render(): View
    {
        $user = $this->authorizeCoupleAccess();
        $wedding = $this->wedding;
        $data = $this->vendorDashboardData;

        return view('livewire.wedding.couple-dashboard', [
            'user' => $user,
            'wedding' => $wedding,
            'daysUntilWedding' => $wedding?->daysUntilWedding(),
            'categoryLabels' => WeddingVendor::categoryLabels(),
            'statusLabels' => WeddingVendor::statusLabels(),
            'states' => $wedding === null ? BrazilLocations::states() : [],
            'citiesForSelectedState' => $wedding === null ? BrazilLocations::citiesForState($this->state) : [],
            ...$data,
        ]);
    }

    /**
     * @return array{
     *     vendors: Collection<int, WeddingVendor>,
     *     allVendorsCount: int,
     *     totalEstimatedVendors: float,
     *     totalContracted: float,
     *     totalPaid: float,
     *     remainingToPay: float,
     *     budgetBalance: float,
     *     isOverBudget: bool,
     * }
     */
    #[Computed]
    public function vendorDashboardData(): array
    {
        $wedding = $this->wedding;

        if ($wedding === null) {
            return [
                'vendors' => collect(),
                'allVendorsCount' => 0,
                'totalEstimatedVendors' => 0.0,
                'totalContracted' => 0.0,
                'totalPaid' => 0.0,
                'remainingToPay' => 0.0,
                'budgetBalance' => 0.0,
                'isOverBudget' => false,
            ];
        }

        $query = $wedding->vendors()->latest('id');
        $hasFilters = false;

        if ($this->categoryFilter !== 'all' && in_array($this->categoryFilter, WeddingVendor::CATEGORIES, true)) {
            $query->where('category', $this->categoryFilter);
            $hasFilters = true;
        }

        if ($this->statusFilter !== 'all' && in_array($this->statusFilter, WeddingVendor::STATUSES, true)) {
            $query->where('status', $this->statusFilter);
            $hasFilters = true;
        }

        if (filled($this->search)) {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($builder) use ($term): void {
                $builder->whereLike('vendor_name', $term, caseSensitive: false)
                    ->orWhereLike('contact_name', $term, caseSensitive: false)
                    ->orWhereLike('notes', $term, caseSensitive: false);
            });
            $hasFilters = true;
        }

        $vendors = $query->get();

        if (! $hasFilters) {
            $allVendorsCount = $vendors->count();
            $totalEstimatedVendors = round((float) $vendors->sum('estimated_amount'), 2);
            $totalContracted = round((float) $vendors->sum('contracted_amount'), 2);
            $totalPaid = round((float) $vendors->sum('paid_amount'), 2);
        } else {
            $totals = $wedding->vendors()
                ->selectRaw('COUNT(*) as total_count, COALESCE(SUM(estimated_amount), 0) as total_estimated, COALESCE(SUM(contracted_amount), 0) as total_contracted, COALESCE(SUM(paid_amount), 0) as total_paid')
                ->first();

            $allVendorsCount = (int) ($totals->total_count ?? 0);
            $totalEstimatedVendors = round((float) ($totals->total_estimated ?? 0), 2);
            $totalContracted = round((float) ($totals->total_contracted ?? 0), 2);
            $totalPaid = round((float) ($totals->total_paid ?? 0), 2);
        }

        return [
            'vendors' => $vendors,
            'allVendorsCount' => $allVendorsCount,
            'totalEstimatedVendors' => $totalEstimatedVendors,
            'totalContracted' => $totalContracted,
            'totalPaid' => $totalPaid,
            'remainingToPay' => round($totalContracted - $totalPaid, 2),
            'budgetBalance' => round((float) $wedding->estimated_budget - $totalContracted, 2),
            'isOverBudget' => $totalContracted > (float) $wedding->estimated_budget,
        ];
    }

    #[Computed]
    public function wedding(): ?Wedding
    {
        return $this->authorizeCoupleAccess()->wedding()->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function checklistSummary(): ?array
    {
        $wedding = $this->wedding;

        return $wedding !== null
            ? app(WeddingChecklistService::class)->summarizeForWedding($wedding)
            : null;
    }

    /**
     * @return Collection<int, WeddingEvent>
     */
    #[Computed]
    public function upcomingEvents(): Collection
    {
        $wedding = $this->wedding;

        return $wedding !== null
            ? app(WeddingCalendarService::class)->upcomingScheduledEvents($wedding, 3)
            : collect();
    }

    private function authorizeCoupleAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isCouple() || $user->isAdmin()), 403);

        return $user;
    }

    private function requireWedding(): Wedding
    {
        $wedding = $this->wedding;

        abort_if($wedding === null, 404);

        return $wedding;
    }

    private function prefillCoupleNamesFromUser(User $user): void
    {
        if (filled($user->state) && in_array(Str::upper(trim($user->state)), BrazilLocations::stateCodes(), true)) {
            $this->state = Str::upper(trim($user->state));
            $this->city = BrazilLocations::isValidCityForState($this->state, $user->city)
                ? trim((string) $user->city)
                : '';
        }

        if (str_contains($user->name, '&')) {
            [$first, $second] = array_map('trim', explode('&', $user->name, 2));
            $this->partner_1_name = $first;
            $this->partner_2_name = $second;

            return;
        }

        $this->partner_1_name = $user->name;
        $this->partner_2_name = '';
    }
}
