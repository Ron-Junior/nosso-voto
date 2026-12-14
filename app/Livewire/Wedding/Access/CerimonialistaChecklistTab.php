<?php

namespace App\Livewire\Wedding\Access;

use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingVendor;
use App\Services\WeddingChecklistService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CerimonialistaChecklistTab extends Component
{
    #[Locked]
    public string $token = '';

    public string $checklistPhaseFilter = 'all';

    public string $checklistEssentialFilter = 'all';

    public string $checklistStatusFilter = 'all';

    public string $statusMessage = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->authorizeCerimonialistaAccess();
    }

    #[Computed]
    public function accessVendor(): WeddingVendor
    {
        $vendor = WeddingVendor::query()
            ->with('wedding')
            ->where('invite_token', $this->token)
            ->firstOrFail();

        abort_if($vendor->wedding === null, 404);
        abort_unless($vendor->isCerimonialista(), 403);

        return $vendor;
    }

    #[Computed]
    public function wedding(): Wedding
    {
        return $this->accessVendor->wedding;
    }

    /**
     * @return Collection<int, WeddingChecklistItem>
     */
    #[Computed]
    public function allItems(): Collection
    {
        return $this->wedding->checklistItems()
            ->with('vendor')
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array<string, int|float>
     */
    #[Computed]
    public function checklistSummary(): array
    {
        return app(WeddingChecklistService::class)->summarizeCollection($this->allItems, $this->wedding);
    }

    /**
     * @return array<string, \Illuminate\Support\Collection<int, WeddingChecklistItem>>
     */
    #[Computed]
    public function groupedPhases(): array
    {
        return $this->groupFilteredChecklistItems($this->allItems);
    }

    public function setChecklistPhaseFilter(string $phase): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->checklistPhaseFilter = ($phase === 'all' || in_array($phase, WeddingChecklistItem::TIMELINE_PHASES, true))
            ? $phase
            : 'all';
        unset($this->groupedPhases);
    }

    public function setChecklistEssentialFilter(string $filter): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->checklistEssentialFilter = in_array($filter, ['all', 'essential', 'optional'], true) ? $filter : 'all';
        unset($this->groupedPhases);
    }

    public function setChecklistStatusFilter(string $status): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->checklistStatusFilter = ($status === 'all' || in_array($status, WeddingChecklistItem::STATUSES, true))
            ? $status
            : 'all';
        unset($this->groupedPhases);
    }

    public function toggleChecklistItemCompleted(int $itemId): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $item = $accessVendor->wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->toggleCompleted($item);

        $message = $updated->status === WeddingChecklistItem::STATUS_CONCLUIDO
            ? "Item \"{$updated->title}\" conferido e marcado como Já Temos!"
            : "Item \"{$updated->title}\" reaberto como Precisa providenciar.";

        $this->invalidateChecklistCache();
        $this->dispatch('access-checklist-updated');
        $this->notify($message);
    }

    public function updateChecklistItemStatus(int $itemId, string $status): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();

        abort_unless(in_array($status, WeddingChecklistItem::STATUSES, true), 422);

        $item = $accessVendor->wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->applyStatusTransition($item, $status);

        $this->invalidateChecklistCache();
        $this->dispatch('access-checklist-updated');
        $this->notify("Status de \"{$updated->title}\" atualizado para {$updated->statusLabel()}.");
    }

    public function incrementChecklistItemQuantity(int $itemId): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $item = $accessVendor->wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->updateQuantity($item, (int) $item->quantity_acquired + 1);

        $this->invalidateChecklistCache();
        $this->dispatch('access-checklist-updated');
        $this->notify("Quantidade de \"{$updated->title}\" atualizada ({$updated->quantity_acquired}/{$updated->quantity_needed}).");
    }

    public function decrementChecklistItemQuantity(int $itemId): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $item = $accessVendor->wedding->checklistItems()->findOrFail($itemId);
        $updated = app(WeddingChecklistService::class)->updateQuantity($item, (int) $item->quantity_acquired - 1);

        $this->invalidateChecklistCache();
        $this->dispatch('access-checklist-updated');
        $this->notify("Quantidade de \"{$updated->title}\" atualizada ({$updated->quantity_acquired}/{$updated->quantity_needed}).");
    }

    public function render(): View
    {
        return view('livewire.wedding.access.cerimonialista-checklist-tab', [
            'checklistPhaseLabels' => WeddingChecklistItem::timelinePhaseLabels(),
            'checklistPhaseShortLabels' => WeddingChecklistItem::timelinePhaseShortLabels(),
            'checklistStatusLabels' => WeddingChecklistItem::statusLabels(),
        ]);
    }

    private function authorizeCerimonialistaAccess(): WeddingVendor
    {
        return $this->accessVendor;
    }

    private function invalidateChecklistCache(): void
    {
        unset($this->allItems, $this->checklistSummary, $this->groupedPhases);
    }

    /**
     * Filter and group checklist items by timeline phase for the Cerimonialista panel.
     *
     * @param  Collection<int, WeddingChecklistItem>  $items
     * @return array<string, \Illuminate\Support\Collection<int, WeddingChecklistItem>>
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

    private function notify(string $message): void
    {
        $this->statusMessage = $message;
        $this->dispatch('toast', message: $message);
    }
}

