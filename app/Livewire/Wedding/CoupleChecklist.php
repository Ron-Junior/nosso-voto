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
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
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

    public function mount(): void
    {
        $this->authorizeCoupleAccess();
        $wedding = $this->wedding;
    }

    #[On('checklist-updated')]
    public function refreshChecklist(): void
    {
        unset($this->wedding);
    }

    public function setPhaseFilter(string $phase): void
    {
        $this->authorizeCoupleAccess();
        $this->phaseFilter = ($phase === 'all' || in_array($phase, WeddingChecklistItem::TIMELINE_PHASES, true))
            ? $phase
            : 'all';
    }

    public function setEssentialFilter(string $filter): void
    {
        $this->authorizeCoupleAccess();
        $this->essentialFilter = in_array($filter, ['all', 'essential', 'optional'], true) ? $filter : 'all';
    }

    public function setStatusFilter(string $status): void
    {
        $this->authorizeCoupleAccess();
        $this->statusFilter = ($status === 'all' || in_array($status, WeddingChecklistItem::STATUSES, true))
            ? $status
            : 'all';
    }

    public function loadDefaultSuggestions(): void
    {
        $wedding = $this->requireWedding();
        $created = app(WeddingChecklistService::class)->seedDefaultSuggestions($wedding);

        if ($created > 0) {
            $this->dispatch('toast', message: "Sugestões do Grande Dia carregadas ({$created} itens adicionados ao cronograma).");

            return;
        }

        $this->dispatch('toast', message: 'Os itens sugeridos do Grande Dia já estão carregados no seu checklist.');
    }

    public function deleteItem(int $itemId): void
    {
        $wedding = $this->requireWedding();
        $item = $wedding->checklistItems()->findOrFail($itemId);
        $title = $item->title;
        $item->delete();

        $this->dispatch('toast', message: "Item \"{$title}\" removido do checklist.");
    }

    public function toggleItemCompleted(int $itemId): void
    {
        $wedding = $this->requireWedding();
        $item = $wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->toggleCompleted($item);

        $message = $updated->status === WeddingChecklistItem::STATUS_CONCLUIDO
            ? "Item \"{$updated->title}\" marcado como Já Temos!"
            : "Item \"{$updated->title}\" reaberto como Precisa providenciar.";

        $this->dispatch('toast', message: $message);
    }

    public function setItemStatus(int $itemId, string $status): void
    {
        $wedding = $this->requireWedding();

        abort_unless(in_array($status, WeddingChecklistItem::STATUSES, true), 422);

        $item = $wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->applyStatusTransition($item, $status);

        $this->dispatch('toast', message: "Status de \"{$updated->title}\" atualizado para {$updated->statusLabel()}.");
    }

    public function incrementQuantity(int $itemId): void
    {
        $wedding = $this->requireWedding();
        $item = $wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->updateQuantity($item, (int) $item->quantity_acquired + 1);

        $this->dispatch('toast', message: "Quantidade de \"{$updated->title}\" atualizada ({$updated->quantity_acquired}/{$updated->quantity_needed}).");
    }

    public function decrementQuantity(int $itemId): void
    {
        $wedding = $this->requireWedding();
        $item = $wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->updateQuantity($item, (int) $item->quantity_acquired - 1);

        $this->dispatch('toast', message: "Quantidade de \"{$updated->title}\" atualizada ({$updated->quantity_acquired}/{$updated->quantity_needed}).");
    }

    public function render(): View
    {
        $user = $this->authorizeCoupleAccess();
        $wedding = $this->wedding;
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

        $hasGeneralItems = $allItems->contains(
            fn (WeddingChecklistItem $item): bool => $item->task_type === WeddingChecklistItem::TASK_TYPE_GENERAL
        );

        return view('livewire.wedding.couple-checklist', [
            'user' => $user,
            'wedding' => $wedding,
            'groupedPhases' => $groupedPhases,
            'hasGeneralItems' => $hasGeneralItems,
            'summary' => $summary,
            'daysUntilWedding' => $wedding->daysUntilWedding(),
            'phaseLabels' => WeddingChecklistItem::timelinePhaseLabels(),
            'phaseShortLabels' => WeddingChecklistItem::timelinePhaseShortLabels(),
            'phaseDescriptions' => WeddingChecklistItem::timelinePhaseDescriptions(),
            'categoryLabels' => WeddingChecklistItem::categoryLabels(),
            'statusLabels' => WeddingChecklistItem::statusLabels(),
            'assignedToLabels' => WeddingChecklistItem::assignedToLabels($wedding),
        ]);
    }

    #[Computed]
    public function wedding(): Wedding
    {
        return $this->authorizeCoupleAccess()->resolveOrCreateWedding();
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

    private function requireWedding(): Wedding
    {
        return $this->wedding;
    }
}
