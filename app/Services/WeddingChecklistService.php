<?php

namespace App\Services;

use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingVendor;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class WeddingChecklistService
{
    private bool $suppressVendorSync = false;

    /**
     * Execute a callback while suppressing automatic vendor -> checklist re-sync.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function withoutVendorSync(callable $callback): mixed
    {
        $previous = $this->suppressVendorSync;
        $this->suppressVendorSync = true;

        try {
            return $callback();
        } finally {
            $this->suppressVendorSync = $previous;
        }
    }

    /**
     * Create or synchronize the contracting and payment checklist items for a vendor.
     */
    public function syncFromVendor(WeddingVendor $vendor): void
    {
        if ($this->suppressVendorSync || $vendor->wedding_id === null) {
            return;
        }

        $isEssential = $vendor->category !== 'outros';
        $contractPhase = $this->defaultContractPhaseForVendorCategory($vendor->category);

        $contractStatus = match ($vendor->status) {
            WeddingVendor::STATUS_CONTRACTED, WeddingVendor::STATUS_PAID => WeddingChecklistItem::STATUS_CONCLUIDO,
            default => WeddingChecklistItem::STATUS_EM_ANDAMENTO,
        };

        $this->upsertVendorChecklistItem(
            weddingId: (int) $vendor->wedding_id,
            vendorId: (int) $vendor->id,
            taskType: WeddingChecklistItem::TASK_TYPE_VENDOR_CONTRACT,
            title: "Fechar contrato: {$vendor->vendor_name}",
            category: WeddingChecklistItem::CATEGORY_FORNECEDORES_CONTRATOS,
            defaultPhase: $contractPhase,
            defaultEssential: $isEssential,
            status: $contractStatus,
            displayOrder: 10,
        );

        $contracted = (float) $vendor->contracted_amount;
        $paid = (float) $vendor->paid_amount;

        if ($vendor->status === WeddingVendor::STATUS_PAID || ($contracted > 0 && $paid >= $contracted)) {
            $paymentStatus = WeddingChecklistItem::STATUS_CONCLUIDO;
        } elseif ($paid > 0) {
            $paymentStatus = WeddingChecklistItem::STATUS_EM_ANDAMENTO;
        } else {
            $paymentStatus = WeddingChecklistItem::STATUS_PENDENTE;
        }

        $this->upsertVendorChecklistItem(
            weddingId: (int) $vendor->wedding_id,
            vendorId: (int) $vendor->id,
            taskType: WeddingChecklistItem::TASK_TYPE_VENDOR_PAYMENT,
            title: "Quitar pagamento: {$vendor->vendor_name}",
            category: WeddingChecklistItem::CATEGORY_PAGAMENTOS_FORNECEDORES,
            defaultPhase: WeddingChecklistItem::PHASE_SEMANA_GRANDE_DIA,
            defaultEssential: $isEssential,
            status: $paymentStatus,
            displayOrder: 20,
        );
    }

    /**
     * Transition a checklist item directly to pendente, em_andamento, or concluido.
     */
    public function applyStatusTransition(WeddingChecklistItem $item, string $status): WeddingChecklistItem
    {
        if (! in_array($status, WeddingChecklistItem::STATUSES, true)) {
            return $item;
        }

        $needed = max(1, (int) $item->quantity_needed);

        if ($status === WeddingChecklistItem::STATUS_PENDENTE) {
            $item->status = WeddingChecklistItem::STATUS_PENDENTE;
            $item->quantity_acquired = 0;
            $item->completed_at = null;
        } elseif ($status === WeddingChecklistItem::STATUS_EM_ANDAMENTO) {
            $item->status = WeddingChecklistItem::STATUS_EM_ANDAMENTO;
            $item->completed_at = null;

            if ($needed > 1) {
                $current = (int) $item->quantity_acquired;
                $item->quantity_acquired = ($current > 0 && $current < $needed) ? $current : 1;
            } else {
                $item->quantity_acquired = 0;
            }
        } else {
            $item->status = WeddingChecklistItem::STATUS_CONCLUIDO;
            $item->quantity_acquired = $needed;
            $item->completed_at = $item->completed_at ?? now();
        }

        $item->save();

        if ($item->wedding_vendor_id !== null && $item->isVendorTask()) {
            $this->syncVendorFromChecklistItem($item);
        }

        return $item;
    }

    /**
     * Persist a checklist item (create or update) with normalized status and quantity in a single write.
     *
     * @param  array<string, mixed>  $baseAttributes
     */
    public function persistItem(
        Wedding $wedding,
        array $baseAttributes,
        string $targetStatus,
        int $acquired,
        ?WeddingChecklistItem $existingItem = null,
    ): WeddingChecklistItem {
        $needed = max(1, (int) ($baseAttributes['quantity_needed'] ?? 1));
        $acquired = max(0, min($needed, $acquired));

        if ($existingItem !== null) {
            $previousStatus = $existingItem->status;
            $previousAcquired = (int) $existingItem->quantity_acquired;
            $previousNeeded = (int) $existingItem->quantity_needed;

            $item = $existingItem;
            $item->fill($baseAttributes);

            if ($targetStatus !== $previousStatus) {
                $this->applyNormalizedStatusAttributes($item, $targetStatus, $needed, $acquired);
            } elseif ($acquired !== $previousAcquired || $needed !== $previousNeeded) {
                $this->applyNormalizedQuantityAttributes($item, $needed, $acquired);
            } else {
                $this->applyNormalizedStatusAttributes($item, $targetStatus, $needed, $acquired);
            }

            $item->save();
        } else {
            $nextOrder = ((int) $wedding->checklistItems()->max('display_order')) + 10;
            $item = new WeddingChecklistItem([
                ...$baseAttributes,
                'wedding_id' => $wedding->id,
                'display_order' => $nextOrder,
            ]);

            if ($targetStatus === WeddingChecklistItem::STATUS_CONCLUIDO) {
                $this->applyNormalizedStatusAttributes($item, WeddingChecklistItem::STATUS_CONCLUIDO, $needed, $acquired);
            } elseif ($acquired > 0 && $acquired < $needed) {
                $this->applyNormalizedQuantityAttributes($item, $needed, $acquired);
            } elseif ($acquired >= $needed) {
                $this->applyNormalizedQuantityAttributes($item, $needed, $needed);
            } else {
                $this->applyNormalizedStatusAttributes($item, $targetStatus, $needed, $acquired);
            }

            $item->save();
        }

        if ($item->wedding_vendor_id !== null && $item->isVendorTask()) {
            $this->syncVendorFromChecklistItem($item);
        }

        return $item;
    }

    private function applyNormalizedStatusAttributes(
        WeddingChecklistItem $item,
        string $status,
        int $needed,
        int $acquired,
    ): void {
        if ($status === WeddingChecklistItem::STATUS_PENDENTE) {
            $item->status = WeddingChecklistItem::STATUS_PENDENTE;
            $item->quantity_acquired = 0;
            $item->completed_at = null;
        } elseif ($status === WeddingChecklistItem::STATUS_EM_ANDAMENTO) {
            $item->status = WeddingChecklistItem::STATUS_EM_ANDAMENTO;
            $item->completed_at = null;
            $item->quantity_acquired = $needed > 1
                ? (($acquired > 0 && $acquired < $needed) ? $acquired : 1)
                : 0;
        } else {
            $item->status = WeddingChecklistItem::STATUS_CONCLUIDO;
            $item->quantity_acquired = $needed;
            $item->completed_at = $item->completed_at ?? now();
        }
    }

    private function applyNormalizedQuantityAttributes(
        WeddingChecklistItem $item,
        int $needed,
        int $acquired,
    ): void {
        $item->quantity_acquired = $acquired;

        if ($acquired <= 0) {
            $item->status = WeddingChecklistItem::STATUS_PENDENTE;
            $item->completed_at = null;
        } elseif ($acquired < $needed) {
            $item->status = WeddingChecklistItem::STATUS_EM_ANDAMENTO;
            $item->completed_at = null;
        } else {
            $item->status = WeddingChecklistItem::STATUS_CONCLUIDO;
            $item->completed_at = $item->completed_at ?? now();
        }
    }

    /**
     * Toggle an item between concluido ("Já temos") and pendente.
     */
    public function toggleCompleted(WeddingChecklistItem $item): WeddingChecklistItem
    {
        $targetStatus = $item->status === WeddingChecklistItem::STATUS_CONCLUIDO
            ? WeddingChecklistItem::STATUS_PENDENTE
            : WeddingChecklistItem::STATUS_CONCLUIDO;

        return $this->applyStatusTransition($item, $targetStatus);
    }

    /**
     * Update acquired quantity and derive the resulting checklist status automatically.
     */
    public function updateQuantity(WeddingChecklistItem $item, int $newAcquired): WeddingChecklistItem
    {
        $needed = max(1, (int) $item->quantity_needed);
        $acquired = max(0, min($needed, $newAcquired));

        $item->quantity_acquired = $acquired;

        if ($acquired <= 0) {
            $item->status = WeddingChecklistItem::STATUS_PENDENTE;
            $item->completed_at = null;
        } elseif ($acquired < $needed) {
            $item->status = WeddingChecklistItem::STATUS_EM_ANDAMENTO;
            $item->completed_at = null;
        } else {
            $item->status = WeddingChecklistItem::STATUS_CONCLUIDO;
            $item->completed_at = $item->completed_at ?? now();
        }

        $item->save();

        if ($item->wedding_vendor_id !== null && $item->isVendorTask()) {
            $this->syncVendorFromChecklistItem($item);
        }

        return $item;
    }

    /**
     * Record a payment update against the linked vendor and keep checklist items synced.
     */
    public function recordVendorPayment(
        WeddingChecklistItem $item,
        float $paidAmount,
        ?float $contractedAmount = null,
    ): WeddingVendor {
        $vendor = $item->vendor()->firstOrFail();

        $contracted = $contractedAmount !== null
            ? round(max(0, $contractedAmount), 2)
            : round((float) $vendor->contracted_amount, 2);

        $paid = round(max(0, $paidAmount), 2);

        $newStatus = $vendor->status;

        if ($contracted > 0 && $paid >= $contracted) {
            $newStatus = WeddingVendor::STATUS_PAID;
        } elseif ($vendor->status === WeddingVendor::STATUS_PAID && $paid < $contracted) {
            $newStatus = WeddingVendor::STATUS_CONTRACTED;
        } elseif ($vendor->status === WeddingVendor::STATUS_QUOTING && $paid > 0) {
            $newStatus = WeddingVendor::STATUS_CONTRACTED;
        }

        $vendor->update([
            'contracted_amount' => number_format($contracted, 2, '.', ''),
            'paid_amount' => number_format($paid, 2, '.', ''),
            'status' => $newStatus,
        ]);

        return $vendor->fresh();
    }

    /**
     * Populate the curated Grande Dia starter checklist across all timeline phases.
     */
    public function seedDefaultSuggestions(Wedding $wedding): int
    {
        $vendors = $wedding->vendors()->get();

        foreach ($vendors as $vendor) {
            $this->syncFromVendor($vendor);
        }

        $existingVendorCategories = $vendors
            ->pluck('category')
            ->filter()
            ->unique()
            ->all();

        $existingTitles = $wedding->checklistItems()
            ->pluck('title')
            ->map(fn (string $title): string => Str::lower(trim($title)))
            ->all();

        $createdCount = 0;

        foreach ($this->defaultSuggestionsCatalog() as $order => $suggestion) {
            $vendorCategory = $suggestion['vendor_category'] ?? null;

            if ($vendorCategory !== null && in_array($vendorCategory, $existingVendorCategories, true)) {
                continue;
            }

            $normalizedTitle = Str::lower(trim($suggestion['title']));

            if (in_array($normalizedTitle, $existingTitles, true)) {
                continue;
            }

            $wedding->checklistItems()->create([
                'task_type' => $suggestion['task_type'],
                'title' => $suggestion['title'],
                'category' => $suggestion['category'],
                'timeline_phase' => $suggestion['timeline_phase'],
                'is_essential' => $suggestion['is_essential'],
                'status' => WeddingChecklistItem::STATUS_PENDENTE,
                'quantity_needed' => $suggestion['quantity_needed'] ?? 1,
                'quantity_acquired' => 0,
                'assigned_to' => $suggestion['assigned_to'] ?? WeddingChecklistItem::ASSIGNED_AMBOS,
                'notes' => $suggestion['notes'] ?? null,
                'display_order' => ($order + 1) * 10,
            ]);

            $existingTitles[] = $normalizedTitle;
            $createdCount++;
        }

        return $createdCount;
    }

    /**
     * Compute checklist progress metrics from an already-loaded collection (0 queries).
     *
     * @param  Collection<int, WeddingChecklistItem>  $items
     * @return array{
     *     total_items: int,
     *     completed_items: int,
     *     in_progress_items: int,
     *     pending_items: int,
     *     essential_total_items: int,
     *     essential_completed_items: int,
     *     optional_total_items: int,
     *     optional_completed_items: int,
     *     vendor_tasks_total: int,
     *     vendor_tasks_completed: int,
     *     completion_percentage: int,
     *     essential_completion_percentage: int,
     *     recommended_phase: ?string,
     *     overdue_essential_count: int,
     *     overdue_phases: list<string>,
     * }
     */
    public function summarizeCollection(Collection $items, ?Wedding $wedding = null): array
    {
        $recommendedPhase = $wedding?->recommendedChecklistPhase();

        $totalItems = $items->count();
        $completedItems = $items->where('status', WeddingChecklistItem::STATUS_CONCLUIDO)->count();
        $inProgressItems = $items->where('status', WeddingChecklistItem::STATUS_EM_ANDAMENTO)->count();
        $pendingItems = $items->where('status', WeddingChecklistItem::STATUS_PENDENTE)->count();

        $essentialItems = $items->where('is_essential', true);
        $essentialTotal = $essentialItems->count();
        $essentialCompleted = $essentialItems->where('status', WeddingChecklistItem::STATUS_CONCLUIDO)->count();

        $optionalItems = $items->where('is_essential', false);
        $optionalTotal = $optionalItems->count();
        $optionalCompleted = $optionalItems->where('status', WeddingChecklistItem::STATUS_CONCLUIDO)->count();

        $vendorItems = $items->filter(fn (WeddingChecklistItem $item): bool => $item->isVendorTask());
        $vendorTotal = $vendorItems->count();
        $vendorCompleted = $vendorItems->where('status', WeddingChecklistItem::STATUS_CONCLUIDO)->count();

        $overdueEssentials = $items->filter(
            fn (WeddingChecklistItem $item): bool => $item->isOverdueForRecommendedPhase($recommendedPhase)
        );

        return [
            'total_items' => $totalItems,
            'completed_items' => $completedItems,
            'in_progress_items' => $inProgressItems,
            'pending_items' => $pendingItems,
            'essential_total_items' => $essentialTotal,
            'essential_completed_items' => $essentialCompleted,
            'optional_total_items' => $optionalTotal,
            'optional_completed_items' => $optionalCompleted,
            'vendor_tasks_total' => $vendorTotal,
            'vendor_tasks_completed' => $vendorCompleted,
            'completion_percentage' => $totalItems > 0 ? (int) round(($completedItems / $totalItems) * 100) : 0,
            'essential_completion_percentage' => $essentialTotal > 0 ? (int) round(($essentialCompleted / $essentialTotal) * 100) : 0,
            'recommended_phase' => $recommendedPhase,
            'overdue_essential_count' => $overdueEssentials->count(),
            'overdue_phases' => $overdueEssentials->pluck('timeline_phase')->unique()->values()->all(),
        ];
    }

    /**
     * Compute checklist progress metrics for a wedding using a single SQL aggregate query.
     *
     * @return array{
     *     total_items: int,
     *     completed_items: int,
     *     in_progress_items: int,
     *     pending_items: int,
     *     essential_total_items: int,
     *     essential_completed_items: int,
     *     vendor_tasks_total: int,
     *     vendor_tasks_completed: int,
     *     completion_percentage: int,
     *     essential_completion_percentage: int,
     *     recommended_phase: ?string,
     *     overdue_essential_count: int,
     * }
     */
    public function summarizeForWedding(Wedding $wedding): array
    {
        $recommendedPhase = $wedding->recommendedChecklistPhase();
        $earlierPhases = $this->phasesEarlierThan($recommendedPhase);

        $bindings = [
            WeddingChecklistItem::STATUS_CONCLUIDO,
            WeddingChecklistItem::STATUS_EM_ANDAMENTO,
            WeddingChecklistItem::STATUS_PENDENTE,
            WeddingChecklistItem::STATUS_CONCLUIDO,
            WeddingChecklistItem::TASK_TYPE_VENDOR_CONTRACT,
            WeddingChecklistItem::TASK_TYPE_VENDOR_PAYMENT,
            WeddingChecklistItem::TASK_TYPE_VENDOR_CONTRACT,
            WeddingChecklistItem::TASK_TYPE_VENDOR_PAYMENT,
            WeddingChecklistItem::STATUS_CONCLUIDO,
        ];

        if ($earlierPhases !== []) {
            $placeholders = implode(', ', array_fill(0, count($earlierPhases), '?'));
            $overdueSql = "COALESCE(SUM(CASE WHEN is_essential = true AND status <> ? AND timeline_phase IN ({$placeholders}) THEN 1 ELSE 0 END), 0)";
            $bindings[] = WeddingChecklistItem::STATUS_CONCLUIDO;
            $bindings = [...$bindings, ...$earlierPhases];
        } else {
            $overdueSql = '0';
        }

        $row = $wedding->checklistItems()
            ->selectRaw(
                "COUNT(*) as total_items,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as completed_items,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as in_progress_items,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as pending_items,
                COALESCE(SUM(CASE WHEN is_essential = true THEN 1 ELSE 0 END), 0) as essential_total_items,
                COALESCE(SUM(CASE WHEN is_essential = true AND status = ? THEN 1 ELSE 0 END), 0) as essential_completed_items,
                COALESCE(SUM(CASE WHEN task_type IN (?, ?) THEN 1 ELSE 0 END), 0) as vendor_tasks_total,
                COALESCE(SUM(CASE WHEN task_type IN (?, ?) AND status = ? THEN 1 ELSE 0 END), 0) as vendor_tasks_completed,
                {$overdueSql} as overdue_essential_count",
                $bindings,
            )
            ->first();

        $totalItems = (int) ($row->total_items ?? 0);
        $completedItems = (int) ($row->completed_items ?? 0);
        $essentialTotal = (int) ($row->essential_total_items ?? 0);
        $essentialCompleted = (int) ($row->essential_completed_items ?? 0);

        return [
            'total_items' => $totalItems,
            'completed_items' => $completedItems,
            'in_progress_items' => (int) ($row->in_progress_items ?? 0),
            'pending_items' => (int) ($row->pending_items ?? 0),
            'essential_total_items' => $essentialTotal,
            'essential_completed_items' => $essentialCompleted,
            'vendor_tasks_total' => (int) ($row->vendor_tasks_total ?? 0),
            'vendor_tasks_completed' => (int) ($row->vendor_tasks_completed ?? 0),
            'completion_percentage' => $totalItems > 0 ? (int) round(($completedItems / $totalItems) * 100) : 0,
            'essential_completion_percentage' => $essentialTotal > 0 ? (int) round(($essentialCompleted / $essentialTotal) * 100) : 0,
            'recommended_phase' => $recommendedPhase,
            'overdue_essential_count' => (int) ($row->overdue_essential_count ?? 0),
        ];
    }

    /**
     * @return list<string>
     */
    private function phasesEarlierThan(?string $recommendedPhase): array
    {
        if ($recommendedPhase === null) {
            return [];
        }

        $targetOrder = WeddingChecklistItem::phaseOrder($recommendedPhase);
        $earlier = [];

        foreach (WeddingChecklistItem::TIMELINE_PHASES as $phase) {
            if (WeddingChecklistItem::phaseOrder($phase) < $targetOrder) {
                $earlier[] = $phase;
            }
        }

        return $earlier;
    }

    private function upsertVendorChecklistItem(
        int $weddingId,
        int $vendorId,
        string $taskType,
        string $title,
        string $category,
        string $defaultPhase,
        bool $defaultEssential,
        string $status,
        int $displayOrder,
    ): void {
        $item = WeddingChecklistItem::query()
            ->where('wedding_id', $weddingId)
            ->where('wedding_vendor_id', $vendorId)
            ->where('task_type', $taskType)
            ->first();

        $completedAt = $status === WeddingChecklistItem::STATUS_CONCLUIDO
            ? ($item?->completed_at ?? now())
            : null;

        $quantityAcquired = $status === WeddingChecklistItem::STATUS_CONCLUIDO ? 1 : 0;

        if ($item !== null) {
            $item->update([
                'title' => $title,
                'category' => $category,
                'status' => $status,
                'quantity_acquired' => $quantityAcquired,
                'completed_at' => $completedAt,
            ]);

            return;
        }

        WeddingChecklistItem::query()->create([
            'wedding_id' => $weddingId,
            'wedding_vendor_id' => $vendorId,
            'task_type' => $taskType,
            'title' => $title,
            'category' => $category,
            'timeline_phase' => $defaultPhase,
            'is_essential' => $defaultEssential,
            'status' => $status,
            'quantity_needed' => 1,
            'quantity_acquired' => $quantityAcquired,
            'assigned_to' => WeddingChecklistItem::ASSIGNED_AMBOS,
            'display_order' => $displayOrder,
            'completed_at' => $completedAt,
        ]);
    }

    private function syncVendorFromChecklistItem(WeddingChecklistItem $item): void
    {
        $vendor = $item->vendor()->first();

        if ($vendor === null) {
            return;
        }

        $this->withoutVendorSync(function () use ($item, $vendor): void {
            if ($item->task_type === WeddingChecklistItem::TASK_TYPE_VENDOR_CONTRACT) {
                if ($item->status === WeddingChecklistItem::STATUS_CONCLUIDO && $vendor->status === WeddingVendor::STATUS_QUOTING) {
                    $vendor->update(['status' => WeddingVendor::STATUS_CONTRACTED]);
                } elseif (
                    in_array($item->status, [WeddingChecklistItem::STATUS_EM_ANDAMENTO, WeddingChecklistItem::STATUS_PENDENTE], true)
                    && $vendor->status === WeddingVendor::STATUS_CONTRACTED
                ) {
                    $vendor->update(['status' => WeddingVendor::STATUS_QUOTING]);
                }

                return;
            }

            if ($item->task_type === WeddingChecklistItem::TASK_TYPE_VENDOR_PAYMENT) {
                if ($item->status === WeddingChecklistItem::STATUS_CONCLUIDO) {
                    $paid = max((float) $vendor->paid_amount, (float) $vendor->contracted_amount);

                    $vendor->update([
                        'paid_amount' => number_format($paid, 2, '.', ''),
                        'status' => WeddingVendor::STATUS_PAID,
                    ]);

                    WeddingChecklistItem::query()
                        ->where('wedding_id', $item->wedding_id)
                        ->where('wedding_vendor_id', $vendor->id)
                        ->where('task_type', WeddingChecklistItem::TASK_TYPE_VENDOR_CONTRACT)
                        ->update([
                            'status' => WeddingChecklistItem::STATUS_CONCLUIDO,
                            'quantity_acquired' => 1,
                            'completed_at' => now(),
                        ]);
                } elseif ($item->status === WeddingChecklistItem::STATUS_PENDENTE) {
                    $vendor->update([
                        'paid_amount' => '0.00',
                        'status' => $vendor->status === WeddingVendor::STATUS_PAID
                            ? WeddingVendor::STATUS_CONTRACTED
                            : $vendor->status,
                    ]);
                }
            }
        });
    }

    private function defaultContractPhaseForVendorCategory(string $category): string
    {
        return match ($category) {
            'espaco', 'cerimonialista', 'buffet', 'fotografia' => WeddingChecklistItem::PHASE_12_MESES,
            'decoracao', 'musica' => WeddingChecklistItem::PHASE_9_MESES,
            'maquiagem', 'penteado' => WeddingChecklistItem::PHASE_6_MESES,
            default => WeddingChecklistItem::PHASE_3_MESES,
        };
    }

    /**
     * Curated default Grande Dia suggestions across all 6 timeline phases.
     *
     * @return list<array{
     *     title: string,
     *     category: string,
     *     timeline_phase: string,
     *     is_essential: bool,
     *     task_type: string,
     *     vendor_category?: string,
     *     quantity_needed?: int,
     *     assigned_to?: string,
     *     notes?: string,
     * }>
     */
    private function defaultSuggestionsCatalog(): array
    {
        return [
            // 12+ meses antes
            [
                'title' => 'Definir orçamento, estilo e lista preliminar de convidados',
                'category' => WeddingChecklistItem::CATEGORY_CONVIDADOS_CONVITES,
                'timeline_phase' => WeddingChecklistItem::PHASE_12_MESES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
            ],
            [
                'title' => 'Fechar contrato: Espaço / Local da Cerimônia e Festa',
                'category' => WeddingChecklistItem::CATEGORY_FORNECEDORES_CONTRATOS,
                'timeline_phase' => WeddingChecklistItem::PHASE_12_MESES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'vendor_category' => 'espaco',
            ],
            [
                'title' => 'Fechar contrato: Cerimonialista / Assessoria',
                'category' => WeddingChecklistItem::CATEGORY_FORNECEDORES_CONTRATOS,
                'timeline_phase' => WeddingChecklistItem::PHASE_12_MESES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'vendor_category' => 'cerimonialista',
            ],
            [
                'title' => 'Fechar contrato: Buffet & Gastronomia',
                'category' => WeddingChecklistItem::CATEGORY_FORNECEDORES_CONTRATOS,
                'timeline_phase' => WeddingChecklistItem::PHASE_12_MESES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'vendor_category' => 'buffet',
            ],
            [
                'title' => 'Fechar contrato: Fotografia & Filmagem',
                'category' => WeddingChecklistItem::CATEGORY_FORNECEDORES_CONTRATOS,
                'timeline_phase' => WeddingChecklistItem::PHASE_12_MESES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'vendor_category' => 'fotografia',
            ],

            // 9 a 10 meses antes
            [
                'title' => 'Fechar contrato: Decoração & Flores',
                'category' => WeddingChecklistItem::CATEGORY_FORNECEDORES_CONTRATOS,
                'timeline_phase' => WeddingChecklistItem::PHASE_9_MESES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'vendor_category' => 'decoracao',
            ],
            [
                'title' => 'Fechar contrato: Música / Banda / DJ',
                'category' => WeddingChecklistItem::CATEGORY_FORNECEDORES_CONTRATOS,
                'timeline_phase' => WeddingChecklistItem::PHASE_9_MESES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'vendor_category' => 'musica',
            ],
            [
                'title' => 'Escolher Vestido e sapato da noiva',
                'category' => WeddingChecklistItem::CATEGORY_TRAJES_BELEZA,
                'timeline_phase' => WeddingChecklistItem::PHASE_9_MESES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'assigned_to' => WeddingChecklistItem::ASSIGNED_PARTNER_1,
            ],
            [
                'title' => 'Definir padrinhos, madrinhas e pajens',
                'category' => WeddingChecklistItem::CATEGORY_CONVIDADOS_CONVITES,
                'timeline_phase' => WeddingChecklistItem::PHASE_9_MESES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
            ],

            // 6 meses antes
            [
                'title' => 'Enviar Save the Date aos convidados',
                'category' => WeddingChecklistItem::CATEGORY_CONVIDADOS_CONVITES,
                'timeline_phase' => WeddingChecklistItem::PHASE_6_MESES,
                'is_essential' => false,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
            ],
            [
                'title' => 'Fechar Dia da Noiva (Maquiagem e Penteado)',
                'category' => WeddingChecklistItem::CATEGORY_TRAJES_BELEZA,
                'timeline_phase' => WeddingChecklistItem::PHASE_6_MESES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'vendor_category' => 'maquiagem',
            ],
            [
                'title' => 'Definir Bolo, Doces Finos e Bem-casados',
                'category' => WeddingChecklistItem::CATEGORY_RECEPCAO_FESTA,
                'timeline_phase' => WeddingChecklistItem::PHASE_6_MESES,
                'is_essential' => false,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
            ],
            [
                'title' => 'Escolher Traje e sapato do noivo',
                'category' => WeddingChecklistItem::CATEGORY_TRAJES_BELEZA,
                'timeline_phase' => WeddingChecklistItem::PHASE_6_MESES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'assigned_to' => WeddingChecklistItem::ASSIGNED_PARTNER_2,
            ],
            [
                'title' => 'Montar caixas e mimos dos padrinhos',
                'category' => WeddingChecklistItem::CATEGORY_CONVIDADOS_CONVITES,
                'timeline_phase' => WeddingChecklistItem::PHASE_6_MESES,
                'is_essential' => false,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'quantity_needed' => 8,
            ],

            // 3 a 4 meses antes
            [
                'title' => 'Entregar/enviar convites oficiais aos convidados',
                'category' => WeddingChecklistItem::CATEGORY_CONVIDADOS_CONVITES,
                'timeline_phase' => WeddingChecklistItem::PHASE_3_MESES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
            ],
            [
                'title' => 'Comprar e gravar as Alianças',
                'category' => WeddingChecklistItem::CATEGORY_TRAJES_BELEZA,
                'timeline_phase' => WeddingChecklistItem::PHASE_3_MESES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'notes' => 'Conferir numeração e gravação dos nomes/data.',
            ],
            [
                'title' => 'Dar entrada na documentação do cartório e religioso',
                'category' => WeddingChecklistItem::CATEGORY_DOCUMENTOS_CERIMONIA,
                'timeline_phase' => WeddingChecklistItem::PHASE_3_MESES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
            ],
            [
                'title' => 'Encomendar mimos de pista / chinelos personalizados',
                'category' => WeddingChecklistItem::CATEGORY_ITENS_GRANDE_DIA,
                'timeline_phase' => WeddingChecklistItem::PHASE_3_MESES,
                'is_essential' => false,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'quantity_needed' => 50,
            ],
            [
                'title' => 'Encomendar lembrancinhas dos convidados',
                'category' => WeddingChecklistItem::CATEGORY_ITENS_GRANDE_DIA,
                'timeline_phase' => WeddingChecklistItem::PHASE_3_MESES,
                'is_essential' => false,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'quantity_needed' => 80,
            ],

            // 1 mês antes (30 dias)
            [
                'title' => 'Confirmar RSVP final e enviar lista exata ao Buffet',
                'category' => WeddingChecklistItem::CATEGORY_CONVIDADOS_CONVITES,
                'timeline_phase' => WeddingChecklistItem::PHASE_1_MES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
            ],
            [
                'title' => 'Escrever os Votos de Casamento',
                'category' => WeddingChecklistItem::CATEGORY_DOCUMENTOS_CERIMONIA,
                'timeline_phase' => WeddingChecklistItem::PHASE_1_MES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'notes' => 'Imprimir ou passar a limpo em caderninho de votos.',
            ],
            [
                'title' => 'Montar Kit Toalete para os banheiros',
                'category' => WeddingChecklistItem::CATEGORY_ITENS_GRANDE_DIA,
                'timeline_phase' => WeddingChecklistItem::PHASE_1_MES,
                'is_essential' => false,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'quantity_needed' => 2,
            ],
            [
                'title' => 'Separar topo de bolo personalizado',
                'category' => WeddingChecklistItem::CATEGORY_ITENS_GRANDE_DIA,
                'timeline_phase' => WeddingChecklistItem::PHASE_1_MES,
                'is_essential' => false,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
            ],
            [
                'title' => 'Alinhar roteiro e cronograma final com a Cerimonialista',
                'category' => WeddingChecklistItem::CATEGORY_DOCUMENTOS_CERIMONIA,
                'timeline_phase' => WeddingChecklistItem::PHASE_1_MES,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'assigned_to' => WeddingChecklistItem::ASSIGNED_CERIMONIALISTA,
            ],

            // Semana do Casamento & Grande Dia
            [
                'title' => 'Quitar pagamento dos fornecedores essenciais pendentes',
                'category' => WeddingChecklistItem::CATEGORY_PAGAMENTOS_FORNECEDORES,
                'timeline_phase' => WeddingChecklistItem::PHASE_SEMANA_GRANDE_DIA,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'notes' => 'Conferir comprovantes e saldos finais antes do evento.',
            ],
            [
                'title' => 'Separar alianças, votos impressos e documentos para levar ao local',
                'category' => WeddingChecklistItem::CATEGORY_ITENS_GRANDE_DIA,
                'timeline_phase' => WeddingChecklistItem::PHASE_SEMANA_GRANDE_DIA,
                'is_essential' => true,
                'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
                'assigned_to' => WeddingChecklistItem::ASSIGNED_CERIMONIALISTA,
            ],
        ];
    }
}
