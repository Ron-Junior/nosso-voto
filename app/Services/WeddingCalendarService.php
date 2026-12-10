<?php

namespace App\Services;

use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingEvent;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class WeddingCalendarService
{
    public function normalizeTime(?string $time): ?string
    {
        if (blank($time)) {
            return null;
        }

        $trimmed = trim((string) $time);

        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $trimmed) === 1) {
            return substr($trimmed, 0, 5);
        }

        return $trimmed;
    }

    /**
     * @param  array<string, string>  $fieldMap
     * @return array<string, mixed>
     */
    public function validationRules(Wedding $wedding, ?string $normalizedStartTime, array $fieldMap = []): array
    {
        $f = fn (string $key): string => $fieldMap[$key] ?? $key;
        $endTimeField = $f('end_time');

        return [
            $f('title') => ['required', 'string', 'max:255'],
            $f('event_type') => ['required', Rule::in(WeddingEvent::EVENT_TYPES)],
            $f('event_date') => ['required', 'date'],
            $f('start_time') => ['nullable', "required_with:{$endTimeField}", 'date_format:H:i'],
            $endTimeField => [
                'nullable',
                'date_format:H:i',
                function (string $attribute, mixed $value, Closure $fail) use ($normalizedStartTime): void {
                    if (blank($value) || blank($normalizedStartTime)) {
                        return;
                    }

                    if ((string) $value <= $normalizedStartTime) {
                        $fail('O horário de término deve ser posterior ao horário de início.');
                    }
                },
            ],
            $f('wedding_vendor_id') => [
                'nullable',
                'integer',
                Rule::exists('wedding_vendors', 'id')->where('wedding_id', $wedding->id),
            ],
            $f('location') => ['nullable', 'string', 'max:255'],
            $f('assigned_to') => ['required', Rule::in(WeddingEvent::ASSIGNED_OPTIONS)],
            $f('status') => ['required', Rule::in(WeddingEvent::STATUSES)],
            $f('notes') => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @param  array<string, string>  $fieldMap
     * @return array<string, string>
     */
    public function validationMessages(array $fieldMap = []): array
    {
        $f = fn (string $key): string => $fieldMap[$key] ?? $key;

        return [
            $f('title').'.required' => 'Informe o título do compromisso.',
            $f('event_type').'.in' => 'Selecione um tipo de compromisso válido.',
            $f('event_date').'.required' => 'Informe a data do compromisso.',
            $f('event_date').'.date' => 'Informe uma data válida para o compromisso.',
            $f('start_time').'.required_with' => 'Informe o horário de início quando preencher o horário de término.',
            $f('start_time').'.date_format' => 'Informe o horário de início no formato HH:MM.',
            $f('end_time').'.date_format' => 'Informe o horário de término no formato HH:MM.',
            $f('wedding_vendor_id').'.exists' => 'O fornecedor selecionado não pertence a este casamento.',
            $f('assigned_to').'.in' => 'Selecione um responsável válido.',
            $f('status').'.in' => 'Selecione um status válido.',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveEvent(
        Wedding $wedding,
        array $data,
        string $createdBySide,
        ?WeddingEvent $editing = null,
    ): WeddingEvent {
        $status = (string) ($data['status'] ?? WeddingEvent::STATUS_AGENDADO);
        $completedAt = $status === WeddingEvent::STATUS_CONCLUIDO
            ? ($editing?->completed_at ?? now())
            : null;

        $attributes = [
            'wedding_vendor_id' => filled($data['wedding_vendor_id'] ?? null) ? (int) $data['wedding_vendor_id'] : null,
            'title' => trim((string) $data['title']),
            'event_type' => (string) $data['event_type'],
            'event_date' => $data['event_date'],
            'start_time' => $this->normalizeTime($data['start_time'] ?? null),
            'end_time' => $this->normalizeTime($data['end_time'] ?? null),
            'location' => filled($data['location'] ?? null) ? trim((string) $data['location']) : null,
            'assigned_to' => (string) $data['assigned_to'],
            'status' => $status,
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
            'completed_at' => $completedAt,
        ];

        if ($editing !== null) {
            $editing->update($attributes);

            return $editing->fresh(['vendor']);
        }

        $safeSide = in_array($createdBySide, WeddingEvent::CREATED_BY_SIDES, true)
            ? $createdBySide
            : WeddingEvent::SIDE_COUPLE;

        $created = $wedding->events()->create([
            ...$attributes,
            'created_by_side' => $safeSide,
        ]);

        return $created->fresh(['vendor']);
    }

    public function toggleCompleted(WeddingEvent $event): WeddingEvent
    {
        if ($event->isCompleted()) {
            return $this->reopen($event);
        }

        $event->forceFill([
            'status' => WeddingEvent::STATUS_CONCLUIDO,
            'completed_at' => now(),
        ])->save();

        return $event->fresh(['vendor']);
    }

    public function cancel(WeddingEvent $event): WeddingEvent
    {
        $event->forceFill([
            'status' => WeddingEvent::STATUS_CANCELADO,
            'completed_at' => null,
        ])->save();

        return $event->fresh(['vendor']);
    }

    public function reopen(WeddingEvent $event): WeddingEvent
    {
        $event->forceFill([
            'status' => WeddingEvent::STATUS_AGENDADO,
            'completed_at' => null,
        ])->save();

        return $event->fresh(['vendor']);
    }

    /**
     * @return Collection<int, WeddingEvent>
     */
    public function eventsForRange(
        Wedding $wedding,
        string $rangeStart,
        string $rangeEnd,
        string $typeFilter = 'all',
        string $statusFilter = 'all',
    ): Collection {
        if ($typeFilter === 'checklist') {
            return collect();
        }

        $query = $wedding->events()
            ->with('vendor')
            ->whereBetween('event_date', [$rangeStart, $rangeEnd])
            ->orderBy('event_date')
            ->orderByRaw('start_time ASC NULLS LAST')
            ->orderBy('id');

        if ($typeFilter !== 'all' && in_array($typeFilter, WeddingEvent::EVENT_TYPES, true)) {
            $query->where('event_type', $typeFilter);
        }

        if ($statusFilter !== 'all' && in_array($statusFilter, WeddingEvent::STATUSES, true)) {
            $query->where('status', $statusFilter);
        }

        return $query->get();
    }

    /**
     * @return Collection<int, WeddingEvent>
     */
    public function eventsForList(
        Wedding $wedding,
        string $typeFilter = 'all',
        string $statusFilter = 'all',
    ): Collection {
        if ($typeFilter === 'checklist') {
            return collect();
        }

        $query = $wedding->events()
            ->with('vendor')
            ->orderBy('event_date')
            ->orderByRaw('start_time ASC NULLS LAST')
            ->orderBy('id');

        if ($typeFilter !== 'all' && in_array($typeFilter, WeddingEvent::EVENT_TYPES, true)) {
            $query->where('event_type', $typeFilter);
        }

        if ($statusFilter !== 'all' && in_array($statusFilter, WeddingEvent::STATUSES, true)) {
            $query->where('status', $statusFilter);
        }

        return $query->get();
    }

    /**
     * @return Collection<int, WeddingChecklistItem>
     */
    public function checklistItemsForRange(
        Wedding $wedding,
        string $rangeStart,
        string $rangeEnd,
        string $typeFilter = 'all',
        string $statusFilter = 'all',
    ): Collection {
        if (! Schema::hasTable('wedding_checklist_items')) {
            return collect();
        }

        if ($typeFilter !== 'all' && $typeFilter !== 'checklist') {
            return collect();
        }

        if ($statusFilter === WeddingEvent::STATUS_CANCELADO) {
            return collect();
        }

        $query = $wedding->checklistItems()
            ->with('vendor')
            ->whereNotNull('due_date')
            ->whereBetween('due_date', [$rangeStart, $rangeEnd])
            ->orderBy('due_date')
            ->orderBy('display_order')
            ->orderBy('id');

        if ($statusFilter === WeddingEvent::STATUS_CONCLUIDO) {
            $query->where('status', WeddingChecklistItem::STATUS_CONCLUIDO);
        } elseif ($statusFilter === WeddingEvent::STATUS_AGENDADO) {
            $query->where('status', '!=', WeddingChecklistItem::STATUS_CONCLUIDO);
        }

        return $query->get();
    }

    /**
     * @return Collection<int, WeddingChecklistItem>
     */
    public function checklistItemsForList(
        Wedding $wedding,
        string $typeFilter = 'all',
        string $statusFilter = 'all',
    ): Collection {
        if (! Schema::hasTable('wedding_checklist_items')) {
            return collect();
        }

        if ($typeFilter !== 'all' && $typeFilter !== 'checklist') {
            return collect();
        }

        if ($statusFilter === WeddingEvent::STATUS_CANCELADO) {
            return collect();
        }

        $query = $wedding->checklistItems()
            ->with('vendor')
            ->whereNotNull('due_date')
            ->orderBy('due_date')
            ->orderBy('display_order')
            ->orderBy('id');

        if ($statusFilter === WeddingEvent::STATUS_CONCLUIDO) {
            $query->where('status', WeddingChecklistItem::STATUS_CONCLUIDO);
        } elseif ($statusFilter === WeddingEvent::STATUS_AGENDADO) {
            $query->where('status', '!=', WeddingChecklistItem::STATUS_CONCLUIDO);
        }

        return $query->get();
    }

    /**
     * @return Collection<int, WeddingEvent>
     */
    public function upcomingScheduledEvents(Wedding $wedding, int $limit = 3): Collection
    {
        return $wedding->events()
            ->with('vendor')
            ->where('status', WeddingEvent::STATUS_AGENDADO)
            ->whereDate('event_date', '>=', now()->toDateString())
            ->orderBy('event_date')
            ->orderByRaw('start_time ASC NULLS LAST')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }
}
