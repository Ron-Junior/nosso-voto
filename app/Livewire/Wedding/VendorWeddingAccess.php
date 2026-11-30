<?php

namespace App\Livewire\Wedding;

use App\Models\PinterestInspiration;
use App\Models\PlatformSetting;
use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingVendor;
use App\Services\WeddingChecklistService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Acesso do Profissional — Nosso Voto')]
class VendorWeddingAccess extends Component
{
    public string $token = '';

    public bool $showVendorModal = false;

    public ?int $editingVendorId = null;

    public string $vendor_name = '';

    public string $category = 'buffet';

    public ?string $contact_name = null;

    public ?string $contact_phone = null;

    public ?string $contact_email = null;

    public string $estimated_amount = '0.00';

    public string $contracted_amount = '0.00';

    public string $paid_amount = '0.00';

    public string $status = WeddingVendor::STATUS_QUOTING;

    public ?string $notes = null;

    public string $categoryFilter = 'all';

    public string $statusFilter = 'all';

    public string $search = '';

    public string $inspirationCategoryFilter = 'all';

    #[Url(as: 'aba', except: 'vendors')]
    public string $activeSection = 'vendors';

    public string $checklistPhaseFilter = 'all';

    public string $checklistEssentialFilter = 'all';

    public string $checklistStatusFilter = 'all';

    public string $statusMessage = '';

    private ?WeddingVendor $cachedAccessVendor = null;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->activeSection = in_array($this->activeSection, ['vendors', 'checklist', 'inspirations'], true)
            ? $this->activeSection
            : 'vendors';
        $this->resolveAccessVendor();
    }

    public function openNewVendorModal(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->resetVendorForm();
        $this->showVendorModal = true;
    }

    public function editVendor(int $vendorId): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';

        $vendor = $accessVendor->wedding->vendors()->findOrFail($vendorId);
        $this->fillVendorForm($vendor);

        $this->resetValidation();
        $this->showVendorModal = true;
    }

    public function closeVendorModal(): void
    {
        $this->statusMessage = '';
        $this->showVendorModal = false;
        $this->resetVendorForm();
    }

    public function updatedCategoryFilter(): void
    {
        $this->statusMessage = '';
    }

    public function updatedStatusFilter(): void
    {
        $this->statusMessage = '';
    }

    public function updatedSearch(): void
    {
        $this->statusMessage = '';
    }

    public function updatedInspirationCategoryFilter(): void
    {
        $this->statusMessage = '';
    }

    public function selectInspirationCategory(string $category): void
    {
        $accessVendor = $this->resolveAccessVendor();
        $allowed = $accessVendor->pinterestCategories();

        if ($accessVendor->isCerimonialista()) {
            $this->activeSection = 'inspirations';
        }

        $this->statusMessage = '';
        $this->inspirationCategoryFilter = in_array($category, $allowed, true) ? $category : 'all';
    }

    public function payPinterestUnlock(): void
    {
        $this->unlockPinterestMoodboard();
    }

    public function unlockPinterestMoodboard(): void
    {
        $accessVendor = $this->resolveAccessVendor();

        abort_unless(
            $accessVendor->supportsPinterestMoodboard() && $accessVendor->is_pinterest_authorized,
            403,
        );

        if ($accessVendor->isCerimonialista()) {
            $this->activeSection = 'inspirations';
        }

        $accessVendor->forceFill(['has_paid_pinterest_unlock' => true])->save();

        $this->notify('Acesso às inspirações do Pinterest desbloqueado com sucesso.');
    }

    public function saveVendor(): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $wedding = $accessVendor->wedding;
        $payload = $this->validateVendorPayload();

        if ($this->editingVendorId !== null) {
            $vendor = $wedding->vendors()->findOrFail($this->editingVendorId);
            $vendor->update($payload);
            if ($vendor->id === $accessVendor->id) {
                $this->cachedAccessVendor = null;
            }
            $message = "Fornecedor {$vendor->vendor_name} atualizado com sucesso.";
        } else {
            $vendor = $wedding->vendors()->create([
                ...$payload,
                'vendor_profile_id' => null,
                'created_by_side' => WeddingVendor::SIDE_COUPLE,
            ]);
            $message = "Fornecedor {$vendor->vendor_name} adicionado ao casamento com sucesso.";
        }

        $this->showVendorModal = false;
        $this->resetVendorForm();
        $this->notify($message);
    }

    public function updateVendorStatus(int $vendorId, string $status): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();

        abort_unless(in_array($status, WeddingVendor::STATUSES, true), 422);

        $vendor = $accessVendor->wedding->vendors()->findOrFail($vendorId);
        $vendor->update(['status' => $status]);
        if ($vendor->id === $accessVendor->id) {
            $this->cachedAccessVendor = null;
        }

        $this->notify("Status de {$vendor->vendor_name} atualizado para {$vendor->statusLabel()}.");
    }

    public function setActiveSection(string $section): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->activeSection = in_array($section, ['vendors', 'checklist', 'inspirations'], true) ? $section : 'vendors';
    }

    public function setChecklistPhaseFilter(string $phase): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->activeSection = 'checklist';
        $this->checklistPhaseFilter = ($phase === 'all' || in_array($phase, WeddingChecklistItem::TIMELINE_PHASES, true))
            ? $phase
            : 'all';
    }

    public function setChecklistEssentialFilter(string $filter): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->activeSection = 'checklist';
        $this->checklistEssentialFilter = in_array($filter, ['all', 'essential', 'optional'], true) ? $filter : 'all';
    }

    public function setChecklistStatusFilter(string $status): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->activeSection = 'checklist';
        $this->checklistStatusFilter = ($status === 'all' || in_array($status, WeddingChecklistItem::STATUSES, true))
            ? $status
            : 'all';
    }

    public function toggleChecklistItemCompleted(int $itemId): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $this->activeSection = 'checklist';
        $item = $accessVendor->wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->toggleCompleted($item);

        $message = $updated->status === WeddingChecklistItem::STATUS_CONCLUIDO
            ? "Item \"{$updated->title}\" conferido e marcado como Já Temos!"
            : "Item \"{$updated->title}\" reaberto como Precisa providenciar.";

        $this->notify($message);
    }

    public function updateChecklistItemStatus(int $itemId, string $status): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $this->activeSection = 'checklist';

        abort_unless(in_array($status, WeddingChecklistItem::STATUSES, true), 422);

        $item = $accessVendor->wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->applyStatusTransition($item, $status);

        $this->notify("Status de \"{$updated->title}\" atualizado para {$updated->statusLabel()}.");
    }

    public function incrementChecklistItemQuantity(int $itemId): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $this->activeSection = 'checklist';
        $item = $accessVendor->wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->updateQuantity($item, (int) $item->quantity_acquired + 1);

        $this->notify("Quantidade de \"{$updated->title}\" atualizada ({$updated->quantity_acquired}/{$updated->quantity_needed}).");
    }

    public function decrementChecklistItemQuantity(int $itemId): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $this->activeSection = 'checklist';
        $item = $accessVendor->wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->updateQuantity($item, (int) $item->quantity_acquired - 1);

        $this->notify("Quantidade de \"{$updated->title}\" atualizada ({$updated->quantity_acquired}/{$updated->quantity_needed}).");
    }

    public function render(): View
    {
        $accessVendor = $this->resolveAccessVendor();
        $wedding = $accessVendor->wedding;
        $isCerimonialista = $accessVendor->isCerimonialista();

        $vendors = collect();
        $summary = [
            'totalVendorsCount' => 0,
            'quotingCount' => 0,
            'contractedCount' => 0,
            'paidCount' => 0,
            'totalContracted' => 0.0,
            'totalPaid' => 0.0,
            'remainingToPay' => 0.0,
        ];

        if ($isCerimonialista) {
            $vendors = $this->filteredWeddingVendors($wedding);
            $hasFilters = ($this->categoryFilter !== 'all' && in_array($this->categoryFilter, WeddingVendor::CATEGORIES, true))
                || ($this->statusFilter !== 'all' && in_array($this->statusFilter, WeddingVendor::STATUSES, true))
                || filled($this->search);

            $summary = $hasFilters
                ? $this->buildExecutiveSummary($wedding)
                : $this->summarizeVendors($vendors);

            $checklistService = app(WeddingChecklistService::class);
            if ($this->activeSection === 'checklist') {
                $allChecklistItems = $wedding->checklistItems()
                    ->with('vendor')
                    ->orderBy('display_order')
                    ->orderBy('id')
                    ->get();

                $checklistSummary = $checklistService->summarizeCollection($allChecklistItems, $wedding);
                $checklistGroupedPhases = $this->groupFilteredChecklistItems($allChecklistItems);
            } else {
                $checklistSummary = $checklistService->summarizeForWedding($wedding);
                $checklistGroupedPhases = [];
            }
        } else {
            $checklistSummary = null;
            $checklistGroupedPhases = [];
        }

        $supportsPinterestMoodboard = $accessVendor->supportsPinterestMoodboard();
        $settings = $supportsPinterestMoodboard ? PlatformSetting::current() : null;
        $allowedPinterestCategories = $accessVendor->pinterestCategories();
        $pinterestCountsByCategory = [];
        $pinterestTotalCount = 0;
        $pinterestInspirations = collect();
        $requiresPinterestUnlock = false;
        $canViewPinterestInspirations = false;

        if ($supportsPinterestMoodboard) {
            $groupedCounts = $wedding->pinterestInspirations()
                ->whereIn('category', $allowedPinterestCategories)
                ->selectRaw('category, COUNT(*) as total')
                ->groupBy('category')
                ->pluck('total', 'category');

            foreach ($allowedPinterestCategories as $cat) {
                $pinterestCountsByCategory[$cat] = (int) ($groupedCounts[$cat] ?? 0);
            }

            $pinterestTotalCount = array_sum($pinterestCountsByCategory);
            $requiresPinterestUnlock = $accessVendor->requiresPinterestPaywallUnlock($settings);
            $canViewPinterestInspirations = $accessVendor->canViewPinterestInspirations($settings);

            if ($canViewPinterestInspirations && (! $isCerimonialista || $this->activeSection === 'inspirations')) {
                $inspirationsQuery = $wedding->pinterestInspirations()
                    ->whereIn('category', $allowedPinterestCategories)
                    ->latest('id');

                if (count($allowedPinterestCategories) > 1 && in_array($this->inspirationCategoryFilter, $allowedPinterestCategories, true)) {
                    $inspirationsQuery->where('category', $this->inspirationCategoryFilter);
                }

                $pinterestInspirations = $inspirationsQuery->get();
            }
        }

        return view('livewire.wedding.vendor-wedding-access', [
            'accessVendor' => $accessVendor,
            'wedding' => $wedding,
            'isCerimonialista' => $isCerimonialista,
            'vendors' => $vendors,
            'daysUntilWedding' => $wedding->daysUntilWedding(),
            'categoryLabels' => WeddingVendor::categoryLabels(),
            'statusLabels' => WeddingVendor::statusLabels(),
            'settings' => $settings,
            'supportsPinterestMoodboard' => $supportsPinterestMoodboard,
            'allowedPinterestCategories' => $allowedPinterestCategories,
            'pinterestCountsByCategory' => $pinterestCountsByCategory,
            'pinterestTotalCount' => $pinterestTotalCount,
            'pinterestInspirations' => $pinterestInspirations,
            'requiresPinterestUnlock' => $requiresPinterestUnlock,
            'canViewPinterestInspirations' => $canViewPinterestInspirations,
            'inspirationCategoryLabels' => PinterestInspiration::categoryLabels(),
            'checklistSummary' => $checklistSummary,
            'checklistGroupedPhases' => $checklistGroupedPhases,
            'checklistPhaseLabels' => WeddingChecklistItem::timelinePhaseLabels(),
            'checklistPhaseShortLabels' => WeddingChecklistItem::timelinePhaseShortLabels(),
            'checklistStatusLabels' => WeddingChecklistItem::statusLabels(),
            ...$summary,
        ]);
    }

    /**
     * Filter and group checklist items by timeline phase for the Cerimonialista panel.
     *
     * @param  Collection<int, WeddingChecklistItem>  $items
     * @return array<string, Collection<int, WeddingChecklistItem>>
     */
    private function groupFilteredChecklistItems(Collection $items): array
    {
        $filtered = $items->filter(function (WeddingChecklistItem $item): bool {
            if ($this->checklistPhaseFilter !== 'all' && $item->timeline_phase !== $this->checklistPhaseFilter) {
                return false;
            }

            if ($this->checklistEssentialFilter === 'essential' && ! $item->is_essential) {
                return false;
            }

            if ($this->checklistEssentialFilter === 'optional' && $item->is_essential) {
                return false;
            }

            if ($this->checklistStatusFilter !== 'all' && $item->status !== $this->checklistStatusFilter) {
                return false;
            }

            return true;
        });

        $grouped = [];

        foreach (WeddingChecklistItem::TIMELINE_PHASES as $phase) {
            if ($this->checklistPhaseFilter !== 'all' && $this->checklistPhaseFilter !== $phase) {
                continue;
            }

            $phaseItems = $filtered
                ->where('timeline_phase', $phase)
                ->sortBy([
                    fn (WeddingChecklistItem $item): int => $item->is_essential ? 0 : 1,
                    fn (WeddingChecklistItem $item): int => (int) $item->display_order,
                    fn (WeddingChecklistItem $item): int => (int) $item->id,
                ])
                ->values();

            if ($phaseItems->isEmpty()) {
                continue;
            }

            $grouped[$phase] = $phaseItems;
        }

        return $grouped;
    }

    private function resolveAccessVendor(): WeddingVendor
    {
        if ($this->cachedAccessVendor !== null) {
            return $this->cachedAccessVendor;
        }

        $vendor = WeddingVendor::query()
            ->with('wedding')
            ->where('invite_token', $this->token)
            ->firstOrFail();

        abort_if($vendor->wedding === null, 404);

        return $this->cachedAccessVendor = $vendor;
    }

    private function authorizeCerimonialistaAccess(): WeddingVendor
    {
        $vendor = $this->resolveAccessVendor();

        abort_unless($vendor->isCerimonialista(), 403);

        return $vendor;
    }

    /**
     * Compute contract counts and financial totals directly from an unfiltered vendor collection.
     *
     * @param  Collection<int, WeddingVendor>  $vendors
     * @return array{
     *     totalVendorsCount: int,
     *     quotingCount: int,
     *     contractedCount: int,
     *     paidCount: int,
     *     totalContracted: float,
     *     totalPaid: float,
     *     remainingToPay: float,
     * }
     */
    private function summarizeVendors(Collection $vendors): array
    {
        $totalContracted = round((float) $vendors->sum('contracted_amount'), 2);
        $totalPaid = round((float) $vendors->sum('paid_amount'), 2);

        return [
            'totalVendorsCount' => $vendors->count(),
            'quotingCount' => $vendors->where('status', WeddingVendor::STATUS_QUOTING)->count(),
            'contractedCount' => $vendors->where('status', WeddingVendor::STATUS_CONTRACTED)->count(),
            'paidCount' => $vendors->where('status', WeddingVendor::STATUS_PAID)->count(),
            'totalContracted' => $totalContracted,
            'totalPaid' => $totalPaid,
            'remainingToPay' => round($totalContracted - $totalPaid, 2),
        ];
    }

    /**
     * Compute contract counts and financial totals across all wedding vendors.
     *
     * @return array{
     *     totalVendorsCount: int,
     *     quotingCount: int,
     *     contractedCount: int,
     *     paidCount: int,
     *     totalContracted: float,
     *     totalPaid: float,
     *     remainingToPay: float,
     * }
     */
    private function buildExecutiveSummary(Wedding $wedding): array
    {
        $row = $wedding->vendors()
            ->selectRaw(
                'COUNT(*) as total_count,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as quoting_count,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as contracted_count,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as paid_count,
                COALESCE(SUM(contracted_amount), 0) as total_contracted,
                COALESCE(SUM(paid_amount), 0) as total_paid',
                [
                    WeddingVendor::STATUS_QUOTING,
                    WeddingVendor::STATUS_CONTRACTED,
                    WeddingVendor::STATUS_PAID,
                ],
            )
            ->first();

        $totalContracted = round((float) ($row->total_contracted ?? 0), 2);
        $totalPaid = round((float) ($row->total_paid ?? 0), 2);

        return [
            'totalVendorsCount' => (int) ($row->total_count ?? 0),
            'quotingCount' => (int) ($row->quoting_count ?? 0),
            'contractedCount' => (int) ($row->contracted_count ?? 0),
            'paidCount' => (int) ($row->paid_count ?? 0),
            'totalContracted' => $totalContracted,
            'totalPaid' => $totalPaid,
            'remainingToPay' => round($totalContracted - $totalPaid, 2),
        ];
    }

    /**
     * Load the wedding's vendors matching the active search, category, and status filters.
     *
     * @return Collection<int, WeddingVendor>
     */
    private function filteredWeddingVendors(Wedding $wedding): Collection
    {
        $query = $wedding->vendors()->orderBy('category')->orderBy('vendor_name');

        if ($this->categoryFilter !== 'all' && in_array($this->categoryFilter, WeddingVendor::CATEGORIES, true)) {
            $query->where('category', $this->categoryFilter);
        }

        if ($this->statusFilter !== 'all' && in_array($this->statusFilter, WeddingVendor::STATUSES, true)) {
            $query->where('status', $this->statusFilter);
        }

        if (filled($this->search)) {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($builder) use ($term): void {
                $builder->whereLike('vendor_name', $term, caseSensitive: false)
                    ->orWhereLike('contact_name', $term, caseSensitive: false)
                    ->orWhereLike('contact_email', $term, caseSensitive: false)
                    ->orWhereLike('notes', $term, caseSensitive: false);
            });
        }

        return $query->get();
    }

    /**
     * Validate and normalize vendor input fields before persisting.
     *
     * @return array<string, mixed>
     */
    private function validateVendorPayload(): array
    {
        $validated = $this->validate([
            'vendor_name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(WeddingVendor::CATEGORIES)],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'estimated_amount' => ['required', 'numeric', 'min:0'],
            'contracted_amount' => ['required', 'numeric', 'min:0'],
            'paid_amount' => ['required', 'numeric', 'min:0'],
            'status' => ['required', Rule::in(WeddingVendor::STATUSES)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'vendor_name.required' => 'Informe o nome do fornecedor.',
            'category.in' => 'Selecione uma categoria válida.',
            'contact_email.email' => 'Informe um e-mail de contato válido.',
            'estimated_amount.required' => 'Informe o teto previsto.',
            'estimated_amount.numeric' => 'O teto previsto deve ser numérico.',
            'estimated_amount.min' => 'O teto previsto não pode ser negativo.',
            'contracted_amount.required' => 'Informe o valor fechado.',
            'contracted_amount.numeric' => 'O valor fechado deve ser numérico.',
            'contracted_amount.min' => 'O valor fechado não pode ser negativo.',
            'paid_amount.required' => 'Informe o valor já pago.',
            'paid_amount.numeric' => 'O valor pago deve ser numérico.',
            'paid_amount.min' => 'O valor pago não pode ser negativo.',
            'status.in' => 'Selecione um status válido.',
        ]);

        return [
            'vendor_name' => trim($validated['vendor_name']),
            'category' => $validated['category'],
            'contact_name' => filled($validated['contact_name']) ? trim((string) $validated['contact_name']) : null,
            'contact_phone' => filled($validated['contact_phone']) ? trim((string) $validated['contact_phone']) : null,
            'contact_email' => filled($validated['contact_email']) ? trim((string) $validated['contact_email']) : null,
            'estimated_amount' => $validated['estimated_amount'],
            'contracted_amount' => $validated['contracted_amount'],
            'paid_amount' => $validated['paid_amount'],
            'status' => $validated['status'],
            'notes' => filled($validated['notes']) ? trim((string) $validated['notes']) : null,
        ];
    }

    private function fillVendorForm(WeddingVendor $vendor): void
    {
        $this->editingVendorId = $vendor->id;
        $this->vendor_name = $vendor->vendor_name;
        $this->category = $vendor->category;
        $this->contact_name = $vendor->contact_name;
        $this->contact_phone = $vendor->contact_phone;
        $this->contact_email = $vendor->contact_email;
        $this->estimated_amount = number_format((float) $vendor->estimated_amount, 2, '.', '');
        $this->contracted_amount = number_format((float) $vendor->contracted_amount, 2, '.', '');
        $this->paid_amount = number_format((float) $vendor->paid_amount, 2, '.', '');
        $this->status = $vendor->status;
        $this->notes = $vendor->notes;
    }

    private function resetVendorForm(): void
    {
        $this->editingVendorId = null;
        $this->vendor_name = '';
        $this->category = 'buffet';
        $this->contact_name = null;
        $this->contact_phone = null;
        $this->contact_email = null;
        $this->estimated_amount = '0.00';
        $this->contracted_amount = '0.00';
        $this->paid_amount = '0.00';
        $this->status = WeddingVendor::STATUS_QUOTING;
        $this->notes = null;
        $this->resetValidation();
    }

    private function notify(string $message): void
    {
        $this->statusMessage = $message;
        $this->dispatch('toast', message: $message);
    }
}
