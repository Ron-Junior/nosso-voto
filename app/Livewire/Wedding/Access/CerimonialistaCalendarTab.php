<?php

namespace App\Livewire\Wedding\Access;

use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingEvent;
use App\Models\WeddingVendor;
use App\Services\WeddingCalendarService;
use App\Support\CalendarMonthBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CerimonialistaCalendarTab extends Component
{
    #[Locked]
    public string $token = '';

    public string $calendarViewMode = 'calendar';

    public int $calendarYear = 0;

    public int $calendarMonth = 0;

    public string $calendarSelectedDate = '';

    public string $calendarTypeFilter = 'all';

    public string $calendarStatusFilter = 'all';

    public bool $showCalendarEventModal = false;

    public ?int $editingCalendarEventId = null;

    public string $event_title = '';

    public string $event_type = WeddingEvent::TYPE_REUNIAO;

    public string $event_date = '';

    public ?string $event_start_time = null;

    public ?string $event_end_time = null;

    public ?string $event_location = null;

    public string $event_assigned_to = WeddingEvent::ASSIGNED_AMBOS;

    public string $event_status = WeddingEvent::STATUS_AGENDADO;

    public ?int $event_wedding_vendor_id = null;

    public ?string $event_notes = null;

    public string $statusMessage = '';

    public function mount(string $token): void
    {
        $this->token = $token;

        $today = CarbonImmutable::now();
        $this->calendarYear = (int) $today->year;
        $this->calendarMonth = (int) $today->month;
        $this->calendarSelectedDate = $today->toDateString();
        $this->event_date = $this->calendarSelectedDate;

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
     * Lazy-loaded only when the event create/edit modal is open.
     *
     * @return Collection<int, WeddingVendor>
     */
    #[Computed]
    public function vendorsForSelect(): Collection
    {
        return $this->wedding->vendors()->orderBy('vendor_name')->get();
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function calendar(): ?array
    {
        if ($this->calendarViewMode !== 'calendar') {
            return null;
        }

        return CalendarMonthBuilder::build(
            $this->calendarYear,
            $this->calendarMonth,
            $this->calendarSelectedDate,
        );
    }

    /**
     * @return array{eventsByDate: SupportCollection<string, SupportCollection<int, WeddingEvent>>, checklistByDate: SupportCollection<string, SupportCollection<int, WeddingChecklistItem>>}
     */
    #[Computed]
    public function calendarRangeData(): array
    {
        $calendar = $this->calendar;

        if ($calendar === null) {
            return [
                'eventsByDate' => collect(),
                'checklistByDate' => collect(),
            ];
        }

        $calendarService = app(WeddingCalendarService::class);
        $wedding = $this->wedding;

        $rangeEvents = $calendarService->eventsForRange(
            $wedding,
            $calendar['rangeStart'],
            $calendar['rangeEnd'],
            $this->calendarTypeFilter,
            $this->calendarStatusFilter,
        );

        $rangeChecklist = $calendarService->checklistItemsForRange(
            $wedding,
            $calendar['rangeStart'],
            $calendar['rangeEnd'],
            $this->calendarTypeFilter,
            $this->calendarStatusFilter,
        );

        return [
            'eventsByDate' => $rangeEvents->groupBy(
                fn (WeddingEvent $event): string => $event->event_date->format('Y-m-d')
            ),
            'checklistByDate' => $rangeChecklist->groupBy(
                fn (WeddingChecklistItem $item): string => $item->due_date?->format('Y-m-d') ?? ''
            )->forget(''),
        ];
    }

    /**
     * @return SupportCollection<int, array<string, mixed>>
     */
    #[Computed]
    public function listTimeline(): SupportCollection
    {
        if ($this->calendarViewMode !== 'list') {
            return collect();
        }

        $calendarService = app(WeddingCalendarService::class);
        $wedding = $this->wedding;

        $listEvents = $calendarService->eventsForList(
            $wedding,
            $this->calendarTypeFilter,
            $this->calendarStatusFilter,
        );

        $listChecklist = $calendarService->checklistItemsForList(
            $wedding,
            $this->calendarTypeFilter,
            $this->calendarStatusFilter,
        );

        return $this->buildCalendarListTimeline($wedding, $listEvents, $listChecklist);
    }

    public function goToChecklist(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->dispatch('access-switch-section', section: 'checklist');
    }

    public function setCalendarViewMode(string $mode): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->calendarViewMode = in_array($mode, ['calendar', 'list'], true) ? $mode : 'calendar';
        $this->invalidateCalendarCache();
    }

    public function previousCalendarMonth(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $prev = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->subMonth();
        $this->calendarYear = (int) $prev->year;
        $this->calendarMonth = (int) $prev->month;
        $this->calendarSelectedDate = $prev->toDateString();
        $this->invalidateCalendarCache();
    }

    public function nextCalendarMonth(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $next = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->addMonth();
        $this->calendarYear = (int) $next->year;
        $this->calendarMonth = (int) $next->month;
        $this->calendarSelectedDate = $next->toDateString();
        $this->invalidateCalendarCache();
    }

    public function goToCalendarToday(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $today = CarbonImmutable::now();
        $this->calendarYear = (int) $today->year;
        $this->calendarMonth = (int) $today->month;
        $this->calendarSelectedDate = $today->toDateString();
        $this->invalidateCalendarCache();
    }

    public function goToWeddingDate(): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';

        $weddingDate = $accessVendor->wedding->wedding_date;

        if ($weddingDate === null) {
            return;
        }

        $this->calendarViewMode = 'calendar';
        $this->calendarYear = (int) $weddingDate->year;
        $this->calendarMonth = (int) $weddingDate->month;
        $this->calendarSelectedDate = $weddingDate->format('Y-m-d');
        $this->invalidateCalendarCache();
    }

    public function updatedCalendarMonth(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->calendarMonth = max(1, min(12, $this->calendarMonth));
        $this->calendarSelectedDate = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->toDateString();
        $this->invalidateCalendarCache();
    }

    public function updatedCalendarYear(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->calendarYear = max(1970, min(2100, $this->calendarYear));
        $this->calendarSelectedDate = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->toDateString();
        $this->invalidateCalendarCache();
    }

    public function updatedCalendarTypeFilter(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->invalidateCalendarCache();
    }

    public function updatedCalendarStatusFilter(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->invalidateCalendarCache();
    }

    public function selectCalendarDate(string $date): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $parsed = CarbonImmutable::parse($date);
        $this->calendarSelectedDate = $parsed->toDateString();
        $this->calendarYear = (int) $parsed->year;
        $this->calendarMonth = (int) $parsed->month;
        $this->invalidateCalendarCache();
    }

    public function openNewCalendarEventModal(?string $presetDate = null): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->resetCalendarEventForm($presetDate ?: $this->calendarSelectedDate);
        $this->showCalendarEventModal = true;
    }

    public function openEditCalendarEventModal(int $eventId): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';

        $event = $accessVendor->wedding->events()->findOrFail($eventId);

        $this->editingCalendarEventId = $event->id;
        $this->event_title = $event->title;
        $this->event_type = $event->event_type;
        $this->event_date = $event->event_date->format('Y-m-d');
        $this->event_start_time = $event->formattedStartTime();
        $this->event_end_time = $event->formattedEndTime();
        $this->event_location = $event->location;
        $this->event_assigned_to = $event->assigned_to;
        $this->event_status = $event->status;
        $this->event_wedding_vendor_id = $event->wedding_vendor_id;
        $this->event_notes = $event->notes;

        $this->resetValidation();
        $this->showCalendarEventModal = true;
    }

    public function closeCalendarEventModal(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->showCalendarEventModal = false;
        $this->resetCalendarEventForm($this->calendarSelectedDate);
    }

    public function saveCalendarEvent(WeddingCalendarService $calendarService): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $wedding = $accessVendor->wedding;

        $this->event_start_time = $calendarService->normalizeTime($this->event_start_time);
        $this->event_end_time = $calendarService->normalizeTime($this->event_end_time);
        $this->event_wedding_vendor_id = filled($this->event_wedding_vendor_id)
            ? (int) $this->event_wedding_vendor_id
            : null;

        $fieldMap = [
            'title' => 'event_title',
            'event_type' => 'event_type',
            'event_date' => 'event_date',
            'start_time' => 'event_start_time',
            'end_time' => 'event_end_time',
            'wedding_vendor_id' => 'event_wedding_vendor_id',
            'location' => 'event_location',
            'assigned_to' => 'event_assigned_to',
            'status' => 'event_status',
            'notes' => 'event_notes',
        ];

        $validated = $this->validate(
            $calendarService->validationRules($wedding, $this->event_start_time, $fieldMap),
            $calendarService->validationMessages($fieldMap),
        );

        $editing = $this->editingCalendarEventId !== null
            ? $wedding->events()->findOrFail($this->editingCalendarEventId)
            : null;

        $saved = $calendarService->saveEvent(
            $wedding,
            [
                'title' => $validated['event_title'],
                'event_type' => $validated['event_type'],
                'event_date' => $validated['event_date'],
                'start_time' => $validated['event_start_time'] ?? null,
                'end_time' => $validated['event_end_time'] ?? null,
                'wedding_vendor_id' => $validated['event_wedding_vendor_id'] ?? null,
                'location' => $validated['event_location'] ?? null,
                'assigned_to' => $validated['event_assigned_to'],
                'status' => $validated['event_status'],
                'notes' => $validated['event_notes'] ?? null,
            ],
            WeddingEvent::SIDE_CERIMONIALISTA,
            $editing,
        );

        $this->calendarSelectedDate = $saved->event_date->format('Y-m-d');
        $this->calendarYear = (int) $saved->event_date->year;
        $this->calendarMonth = (int) $saved->event_date->month;

        $this->showCalendarEventModal = false;
        $this->resetCalendarEventForm($this->calendarSelectedDate);
        $this->invalidateCalendarCache();
        $this->dispatch('access-calendar-updated');

        $this->notify($editing !== null
            ? 'Compromisso atualizado no calendário do casal.'
            : 'Compromisso adicionado ao calendário do casal.');
    }

    public function toggleCalendarEventCompleted(int $eventId, WeddingCalendarService $calendarService): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();

        $event = $accessVendor->wedding->events()->findOrFail($eventId);
        $updated = $calendarService->toggleCompleted($event);

        $this->invalidateCalendarCache();
        $this->dispatch('access-calendar-updated');
        $this->notify($updated->isCompleted()
            ? "Compromisso \"{$updated->title}\" marcado como concluído!"
            : "Compromisso \"{$updated->title}\" reaberto como agendado.");
    }

    public function cancelCalendarEvent(int $eventId, WeddingCalendarService $calendarService): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();

        $event = $accessVendor->wedding->events()->findOrFail($eventId);
        $updated = $calendarService->cancel($event);

        $this->invalidateCalendarCache();
        $this->dispatch('access-calendar-updated');
        $this->notify("Compromisso \"{$updated->title}\" cancelado.");
    }

    public function render(): View
    {
        $wedding = $this->wedding;
        $weddingDateKey = $wedding->wedding_date?->format('Y-m-d');

        return view('livewire.wedding.access.cerimonialista-calendar-tab', [
            'calendarMonthOptions' => CalendarMonthBuilder::monthOptions(),
            'calendarYearOptions' => CalendarMonthBuilder::yearOptions($this->calendarYear),
            'weddingDateKey' => $weddingDateKey,
            'calendarSelectedDateFormatted' => CalendarMonthBuilder::formatBrazilianDate($this->calendarSelectedDate),
            'calendarSelectedDateIsWeddingDay' => $weddingDateKey !== null && $weddingDateKey === $this->calendarSelectedDate,
            'eventTypeLabels' => WeddingEvent::eventTypeLabels(),
            'eventStatusLabels' => WeddingEvent::statusLabels(),
            'eventAssignedToLabels' => WeddingEvent::assignedToLabels($wedding),
        ]);
    }

    private function authorizeCerimonialistaAccess(): WeddingVendor
    {
        return $this->accessVendor;
    }

    private function invalidateCalendarCache(): void
    {
        unset($this->calendar, $this->calendarRangeData, $this->listTimeline);
    }

    /**
     * @param  SupportCollection<int, WeddingEvent>  $events
     * @param  SupportCollection<int, WeddingChecklistItem>  $checklistItems
     * @return SupportCollection<int, array<string, mixed>>
     */
    private function buildCalendarListTimeline(
        Wedding $wedding,
        SupportCollection $events,
        SupportCollection $checklistItems,
    ): SupportCollection {
        $items = collect();

        if ($wedding->wedding_date !== null && $this->calendarTypeFilter === 'all' && $this->calendarStatusFilter === 'all') {
            $items->push([
                'kind' => 'wedding_day',
                'date' => $wedding->wedding_date->format('Y-m-d'),
                'sort_order' => 0,
                'time_sort' => '00:00',
                'wedding' => $wedding,
            ]);
        }

        foreach ($events as $event) {
            $items->push([
                'kind' => 'event',
                'date' => $event->event_date->format('Y-m-d'),
                'sort_order' => 1,
                'time_sort' => $event->formattedStartTime() ?? '99:99',
                'model' => $event,
            ]);
        }

        foreach ($checklistItems as $checklistItem) {
            if ($checklistItem->due_date === null) {
                continue;
            }

            $items->push([
                'kind' => 'checklist',
                'date' => $checklistItem->due_date->format('Y-m-d'),
                'sort_order' => 2,
                'time_sort' => '99:99',
                'model' => $checklistItem,
            ]);
        }

        return $items->sortBy([
            fn (array $row): string => $row['date'],
            fn (array $row): int => $row['sort_order'],
            fn (array $row): string => $row['time_sort'],
        ])->values();
    }

    private function resetCalendarEventForm(?string $defaultDate = null): void
    {
        $this->editingCalendarEventId = null;
        $this->event_title = '';
        $this->event_type = WeddingEvent::TYPE_REUNIAO;
        $this->event_date = filled($defaultDate) ? $defaultDate : now()->toDateString();
        $this->event_start_time = null;
        $this->event_end_time = null;
        $this->event_location = null;
        $this->event_assigned_to = WeddingEvent::ASSIGNED_AMBOS;
        $this->event_status = WeddingEvent::STATUS_AGENDADO;
        $this->event_wedding_vendor_id = null;
        $this->event_notes = null;
        $this->resetValidation();
    }

    private function notify(string $message): void
    {
        $this->statusMessage = $message;
        $this->dispatch('toast', message: $message);
    }
}

