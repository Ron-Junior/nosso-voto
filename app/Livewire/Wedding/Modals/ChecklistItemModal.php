<?php

namespace App\Livewire\Wedding\Modals;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingVendor;
use App\Services\WeddingChecklistService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ChecklistItemModal extends Component
{
    #[Locked]
    public ?int $itemId = null;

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

    public function mount(?int $itemId = null, ?string $presetPhase = null): void
    {
        $wedding = $this->wedding;

        if ($itemId !== null) {
            $item = $wedding->checklistItems()->findOrFail($itemId);
            $this->itemId = $item->id;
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

            return;
        }

        $this->timeline_phase = ($presetPhase !== null && in_array($presetPhase, WeddingChecklistItem::TIMELINE_PHASES, true))
            ? $presetPhase
            : $wedding->recommendedChecklistPhase();
    }

    #[Computed]
    public function wedding(): Wedding
    {
        return $this->authorizeCoupleAccess()->resolveOrCreateWedding();
    }

    /**
     * @return Collection<int, WeddingVendor>
     */
    #[Computed]
    public function vendors(): Collection
    {
        return $this->wedding->vendors()->orderBy('vendor_name')->get();
    }

    public function save(): void
    {
        $wedding = $this->wedding;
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

        if ($this->itemId !== null) {
            $item = $wedding->checklistItems()->findOrFail($this->itemId);
            $service->persistItem($wedding, $baseAttributes, $validated['status'], $acquired, $item);
            $message = 'Item do checklist atualizado com sucesso.';
        } else {
            $service->persistItem($wedding, $baseAttributes, $validated['status'], $acquired);
            $message = 'Item adicionado ao checklist com sucesso.';
        }

        $this->dispatch('checklist-updated');
        $this->dispatch('toast', message: $message);
        $this->dispatch('close-modal');
    }

    public function render(): View
    {
        return view('livewire.wedding.modals.checklist-item-modal', [
            'phaseLabels' => WeddingChecklistItem::timelinePhaseLabels(),
            'categoryLabels' => WeddingChecklistItem::categoryLabels(),
            'statusLabels' => WeddingChecklistItem::statusLabels(),
            'assignedToLabels' => WeddingChecklistItem::assignedToLabels($this->wedding),
        ]);
    }

    private function authorizeCoupleAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isCouple() || $user->isAdmin()), 403);

        return $user;
    }
}

