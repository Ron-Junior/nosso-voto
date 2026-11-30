<?php

namespace App\Livewire\Wedding;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Services\WeddingChecklistService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Checklist do Grande Dia — Nosso Voto')]
class CoupleChecklist extends Component
{
    public string $phaseFilter = 'all';

    public string $essentialFilter = 'all';

    public string $statusFilter = 'all';

    public string $categoryFilter = 'all';

    public string $search = '';

    public bool $showItemModal = false;

    public ?int $editingItemId = null;

    public string $title = '';

    public string $timeline_phase = WeddingChecklistItem::PHASE_1_MES;

    public string $category = WeddingChecklistItem::CATEGORY_ITENS_GRANDE_DIA;

    public bool $is_essential = true;

    public ?int $wedding_vendor_id = null;

    public string $task_type = WeddingChecklistItem::TASK_TYPE_GENERAL;

    public int $quantity_needed = 1;

    public int $quantity_acquired = 0;

    public string $status = WeddingChecklistItem::STATUS_PENDENTE;

    public string $assigned_to = WeddingChecklistItem::ASSIGNED_AMBOS;

    public ?string $due_date = null;

    public ?string $notes = null;

    public bool $showPaymentModal = false;

    public ?int $paymentItemId = null;

    public string $paymentVendorName = '';

    public string $paymentContractedAmount = '0.00';

    public string $paymentPaidAmount = '0.00';

    public string $statusMessage = '';

    private ?Wedding $cachedWedding = null;

    public function mount(): void
    {
        $user = $this->authorizeCoupleAccess();
        $this->resolveWedding($user);
    }

    public function setPhaseFilter(string $phase): void
    {
        $this->authorizeCoupleAccess();
        $this->statusMessage = '';
        $this->phaseFilter = ($phase === 'all' || in_array($phase, WeddingChecklistItem::TIMELINE_PHASES, true))
            ? $phase
            : 'all';
    }

    public function setEssentialFilter(string $filter): void
    {
        $this->authorizeCoupleAccess();
        $this->statusMessage = '';
        $this->essentialFilter = in_array($filter, ['all', 'essential', 'optional'], true) ? $filter : 'all';
    }

    public function setStatusFilter(string $status): void
    {
        $this->authorizeCoupleAccess();
        $this->statusMessage = '';
        $this->statusFilter = ($status === 'all' || in_array($status, WeddingChecklistItem::STATUSES, true))
            ? $status
            : 'all';
    }

    public function updatedCategoryFilter(): void
    {
        $this->statusMessage = '';
    }

    public function updatedSearch(): void
    {
        $this->statusMessage = '';
    }

    public function loadDefaultSuggestions(): void
    {
        $wedding = $this->requireWedding();
        $created = app(WeddingChecklistService::class)->seedDefaultSuggestions($wedding);

        if ($created > 0) {
            $this->notify("Sugestões do Grande Dia carregadas ({$created} itens adicionados ao cronograma).");

            return;
        }

        $this->notify('Os itens sugeridos do Grande Dia já estão carregados no seu checklist.');
    }

    public function openNewItemModal(?string $presetPhase = null): void
    {
        $wedding = $this->requireWedding();
        $this->statusMessage = '';
        $this->resetItemForm($wedding, $presetPhase);
        $this->showItemModal = true;
    }

    public function openEditItemModal(int $itemId): void
    {
        $wedding = $this->requireWedding();
        $this->statusMessage = '';

        $item = $wedding->checklistItems()->findOrFail($itemId);

        $this->editingItemId = $item->id;
        $this->title = $item->title;
        $this->timeline_phase = $item->timeline_phase;
        $this->category = $item->category;
        $this->is_essential = (bool) $item->is_essential;
        $this->wedding_vendor_id = $item->wedding_vendor_id;
        $this->task_type = $item->task_type;
        $this->quantity_needed = max(1, (int) $item->quantity_needed);
        $this->quantity_acquired = max(0, (int) $item->quantity_acquired);
        $this->status = $item->status;
        $this->assigned_to = $item->assigned_to;
        $this->due_date = $item->due_date?->format('Y-m-d');
        $this->notes = $item->notes;

        $this->resetValidation();
        $this->showItemModal = true;
    }

    public function closeItemModal(): void
    {
        $this->statusMessage = '';
        $this->showItemModal = false;
        $this->resetItemForm();
    }

    public function saveItem(): void
    {
        $wedding = $this->requireWedding();
        $service = app(WeddingChecklistService::class);

        $vendorId = filled($this->wedding_vendor_id) ? (int) $this->wedding_vendor_id : null;

        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'timeline_phase' => ['required', Rule::in(WeddingChecklistItem::TIMELINE_PHASES)],
            'category' => ['required', Rule::in(WeddingChecklistItem::CATEGORIES)],
            'is_essential' => ['boolean'],
            'wedding_vendor_id' => [
                'nullable',
                'integer',
                Rule::exists('wedding_vendors', 'id')->where('wedding_id', $wedding->id),
            ],
            'task_type' => ['required', Rule::in(WeddingChecklistItem::TASK_TYPES)],
            'quantity_needed' => ['required', 'integer', 'min:1', 'max:100000'],
            'quantity_acquired' => ['required', 'integer', 'min:0', 'max:100000'],
            'status' => ['required', Rule::in(WeddingChecklistItem::STATUSES)],
            'assigned_to' => ['required', Rule::in(WeddingChecklistItem::ASSIGNED_OPTIONS)],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'title.required' => 'Informe o nome do item ou tarefa do checklist.',
            'timeline_phase.in' => 'Selecione uma fase válida do cronograma.',
            'category.in' => 'Selecione uma categoria válida.',
            'wedding_vendor_id.exists' => 'O fornecedor selecionado não pertence a este casamento.',
            'quantity_needed.min' => 'A quantidade necessária deve ser de pelo menos 1.',
            'quantity_acquired.min' => 'A quantidade adquirida não pode ser negativa.',
            'status.in' => 'Selecione um status válido.',
            'assigned_to.in' => 'Selecione um responsável válido.',
            'due_date.date' => 'Informe uma data válida para o prazo.',
        ]);

        $needed = max(1, (int) $validated['quantity_needed']);
        $acquired = max(0, min($needed, (int) $validated['quantity_acquired']));
        $taskType = $vendorId !== null ? $validated['task_type'] : WeddingChecklistItem::TASK_TYPE_GENERAL;

        $baseAttributes = [
            'wedding_vendor_id' => $vendorId,
            'task_type' => $taskType,
            'title' => trim($validated['title']),
            'timeline_phase' => $validated['timeline_phase'],
            'category' => $validated['category'],
            'is_essential' => (bool) $validated['is_essential'],
            'quantity_needed' => $needed,
            'quantity_acquired' => $acquired,
            'assigned_to' => $validated['assigned_to'],
            'due_date' => filled($validated['due_date']) ? $validated['due_date'] : null,
            'notes' => filled($validated['notes']) ? trim((string) $validated['notes']) : null,
        ];

        if ($this->editingItemId !== null) {
            $item = $wedding->checklistItems()->findOrFail($this->editingItemId);
            $previousStatus = $item->status;
            $previousAcquired = (int) $item->quantity_acquired;
            $previousNeeded = (int) $item->quantity_needed;

            $item->fill($baseAttributes);
            $item->save();

            if ($validated['status'] !== $previousStatus) {
                $service->applyStatusTransition($item, $validated['status']);
            } elseif ($acquired !== $previousAcquired || $needed !== $previousNeeded) {
                $service->updateQuantity($item, $acquired);
            } else {
                $service->applyStatusTransition($item, $validated['status']);
            }

            $message = 'Item do checklist atualizado com sucesso.';
        } else {
            $nextOrder = ((int) $wedding->checklistItems()->max('display_order')) + 10;

            $item = $wedding->checklistItems()->create([
                ...$baseAttributes,
                'status' => $validated['status'],
                'display_order' => $nextOrder,
            ]);

            if ($validated['status'] === WeddingChecklistItem::STATUS_CONCLUIDO) {
                $service->applyStatusTransition($item, WeddingChecklistItem::STATUS_CONCLUIDO);
            } elseif ($acquired > 0 && $acquired < $needed) {
                $service->updateQuantity($item, $acquired);
            } elseif ($acquired >= $needed) {
                $service->updateQuantity($item, $needed);
            } else {
                $service->applyStatusTransition($item, $validated['status']);
            }

            $message = 'Item adicionado ao checklist com sucesso.';
        }

        $this->showItemModal = false;
        $this->resetItemForm($wedding);
        $this->notify($message);
    }

    public function deleteItem(int $itemId): void
    {
        $wedding = $this->requireWedding();
        $item = $wedding->checklistItems()->findOrFail($itemId);
        $title = $item->title;
        $item->delete();

        if ($this->editingItemId === $itemId) {
            $this->showItemModal = false;
            $this->resetItemForm($wedding);
        }

        $this->notify("Item \"{$title}\" removido do checklist.");
    }

    public function toggleItemCompleted(int $itemId): void
    {
        $wedding = $this->requireWedding();
        $item = $wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->toggleCompleted($item);

        $message = $updated->status === WeddingChecklistItem::STATUS_CONCLUIDO
            ? "Item \"{$updated->title}\" marcado como Já Temos!"
            : "Item \"{$updated->title}\" reaberto como Precisa providenciar.";

        $this->notify($message);
    }

    public function setItemStatus(int $itemId, string $status): void
    {
        $wedding = $this->requireWedding();

        abort_unless(in_array($status, WeddingChecklistItem::STATUSES, true), 422);

        $item = $wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->applyStatusTransition($item, $status);

        $this->notify("Status de \"{$updated->title}\" atualizado para {$updated->statusLabel()}.");
    }

    public function incrementQuantity(int $itemId): void
    {
        $wedding = $this->requireWedding();
        $item = $wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->updateQuantity($item, (int) $item->quantity_acquired + 1);

        $this->notify("Quantidade de \"{$updated->title}\" atualizada ({$updated->quantity_acquired}/{$updated->quantity_needed}).");
    }

    public function decrementQuantity(int $itemId): void
    {
        $wedding = $this->requireWedding();
        $item = $wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->updateQuantity($item, (int) $item->quantity_acquired - 1);

        $this->notify("Quantidade de \"{$updated->title}\" atualizada ({$updated->quantity_acquired}/{$updated->quantity_needed}).");
    }

    public function openPaymentModal(int $itemId): void
    {
        $wedding = $this->requireWedding();
        $this->statusMessage = '';

        $item = $wedding->checklistItems()->with('vendor')->findOrFail($itemId);
        $vendor = $item->vendor;

        abort_if($vendor === null, 404);

        $this->paymentItemId = $item->id;
        $this->paymentVendorName = $vendor->vendor_name;
        $this->paymentContractedAmount = number_format((float) $vendor->contracted_amount, 2, '.', '');
        $this->paymentPaidAmount = number_format((float) $vendor->paid_amount, 2, '.', '');

        $this->resetValidation();
        $this->showPaymentModal = true;
    }

    public function closePaymentModal(): void
    {
        $this->statusMessage = '';
        $this->showPaymentModal = false;
        $this->paymentItemId = null;
        $this->paymentVendorName = '';
        $this->paymentContractedAmount = '0.00';
        $this->paymentPaidAmount = '0.00';
        $this->resetValidation();
    }

    public function saveVendorPayment(): void
    {
        $wedding = $this->requireWedding();

        $validated = $this->validate([
            'paymentContractedAmount' => ['required', 'numeric', 'min:0'],
            'paymentPaidAmount' => ['required', 'numeric', 'min:0'],
        ], [
            'paymentContractedAmount.required' => 'Informe o valor fechado do contrato.',
            'paymentContractedAmount.numeric' => 'O valor fechado deve ser numérico.',
            'paymentContractedAmount.min' => 'O valor fechado não pode ser negativo.',
            'paymentPaidAmount.required' => 'Informe o valor já pago.',
            'paymentPaidAmount.numeric' => 'O valor pago deve ser numérico.',
            'paymentPaidAmount.min' => 'O valor pago não pode ser negativo.',
        ]);

        $item = $wedding->checklistItems()->findOrFail((int) $this->paymentItemId);

        $vendor = app(WeddingChecklistService::class)->recordVendorPayment(
            $item,
            (float) $validated['paymentPaidAmount'],
            (float) $validated['paymentContractedAmount'],
        );

        $this->closePaymentModal();
        $this->notify("Pagamento de {$vendor->vendor_name} atualizado ({$vendor->statusLabel()}).");
    }

    public function render(): View
    {
        $user = $this->authorizeCoupleAccess();
        $wedding = $this->resolveWedding($user);
        $service = app(WeddingChecklistService::class);

        $allItems = $wedding->checklistItems()
            ->with('vendor')
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();

        $summary = $service->summarizeCollection($allItems, $wedding);
        $filteredItems = $this->applyFilters($allItems);

        $groupedPhases = [];

        foreach (WeddingChecklistItem::TIMELINE_PHASES as $phase) {
            if ($this->phaseFilter !== 'all' && $this->phaseFilter !== $phase) {
                continue;
            }

            $phaseItems = $filteredItems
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

            $groupedPhases[$phase] = $phaseItems;
        }

        $vendors = $wedding->vendors()->orderBy('vendor_name')->get();
        $hasGeneralItems = $allItems->contains(
            fn (WeddingChecklistItem $item): bool => $item->task_type === WeddingChecklistItem::TASK_TYPE_GENERAL
        );

        return view('livewire.wedding.couple-checklist', [
            'user' => $user,
            'wedding' => $wedding,
            'allItems' => $allItems,
            'filteredItems' => $filteredItems,
            'groupedPhases' => $groupedPhases,
            'hasGeneralItems' => $hasGeneralItems,
            'summary' => $summary,
            'vendors' => $vendors,
            'daysUntilWedding' => $wedding->daysUntilWedding(),
            'phaseLabels' => WeddingChecklistItem::timelinePhaseLabels(),
            'phaseShortLabels' => WeddingChecklistItem::timelinePhaseShortLabels(),
            'phaseDescriptions' => WeddingChecklistItem::timelinePhaseDescriptions(),
            'categoryLabels' => WeddingChecklistItem::categoryLabels(),
            'statusLabels' => WeddingChecklistItem::statusLabels(),
            'assignedToLabels' => WeddingChecklistItem::assignedToLabels($wedding),
            'taskTypeLabels' => WeddingChecklistItem::taskTypeLabels(),
        ]);
    }

    /**
     * @param  Collection<int, WeddingChecklistItem>  $items
     * @return Collection<int, WeddingChecklistItem>
     */
    private function applyFilters(Collection $items): Collection
    {
        return $items->filter(function (WeddingChecklistItem $item): bool {
            if ($this->phaseFilter !== 'all' && $item->timeline_phase !== $this->phaseFilter) {
                return false;
            }

            if ($this->essentialFilter === 'essential' && ! $item->is_essential) {
                return false;
            }

            if ($this->essentialFilter === 'optional' && $item->is_essential) {
                return false;
            }

            if ($this->statusFilter !== 'all' && $item->status !== $this->statusFilter) {
                return false;
            }

            if ($this->categoryFilter !== 'all' && $item->category !== $this->categoryFilter) {
                return false;
            }

            if (filled($this->search)) {
                $needle = Str::lower(trim($this->search));
                $haystack = Str::lower(implode(' ', array_filter([
                    $item->title,
                    $item->notes,
                    $item->vendor?->vendor_name,
                    $item->categoryLabel(),
                ])));

                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    private function authorizeCoupleAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isCouple() || $user->isAdmin()), 403);

        return $user;
    }

    private function resolveWedding(User $user): Wedding
    {
        if ($this->cachedWedding !== null) {
            return $this->cachedWedding;
        }

        return $this->cachedWedding = $user->resolveOrCreateWedding();
    }

    private function requireWedding(): Wedding
    {
        return $this->resolveWedding($this->authorizeCoupleAccess());
    }

    private function resetItemForm(?Wedding $wedding = null, ?string $presetPhase = null): void
    {
        $defaultPhase = ($presetPhase !== null && in_array($presetPhase, WeddingChecklistItem::TIMELINE_PHASES, true))
            ? $presetPhase
            : ($wedding?->recommendedChecklistPhase() ?? WeddingChecklistItem::PHASE_1_MES);

        $this->editingItemId = null;
        $this->title = '';
        $this->timeline_phase = $defaultPhase;
        $this->category = WeddingChecklistItem::CATEGORY_ITENS_GRANDE_DIA;
        $this->is_essential = true;
        $this->wedding_vendor_id = null;
        $this->task_type = WeddingChecklistItem::TASK_TYPE_GENERAL;
        $this->quantity_needed = 1;
        $this->quantity_acquired = 0;
        $this->status = WeddingChecklistItem::STATUS_PENDENTE;
        $this->assigned_to = WeddingChecklistItem::ASSIGNED_AMBOS;
        $this->due_date = null;
        $this->notes = null;
        $this->resetValidation();
    }

    private function notify(string $message): void
    {
        $this->statusMessage = $message;
        $this->dispatch('toast', message: $message);
    }
}
