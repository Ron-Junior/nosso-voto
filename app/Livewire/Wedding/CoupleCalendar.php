<?php

namespace App\Livewire\Wedding;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingEvent;
use App\Services\WeddingCalendarService;
use App\Support\CalendarMonthBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Calendário do Casamento — Nosso Voto')]
class CoupleCalendar extends Component
{
    #[Url(as: 'visualizacao', except: 'calendar')]
    public string $viewMode = 'calendar';

    public int $calendarYear = 0;

    public int $calendarMonth = 0;

    public string $selectedDate = '';

    public string $typeFilter = 'all';

    public string $statusFilter = 'all';

    public bool $showEventModal = false;

    public ?int $editingEventId = null;

    public string $title = '';

    public string $event_type = WeddingEvent::TYPE_REUNIAO;

    public string $event_date = '';

    public ?string $start_time = null;

    public ?string $end_time = null;

    public ?string $location = null;

    public string $assigned_to = WeddingEvent::ASSIGNED_AMBOS;

    public string $status = WeddingEvent::STATUS_AGENDADO;

    public ?int $wedding_vendor_id = null;

    public ?string $notes = null;

    public string $statusMessage = '';

    private ?Wedding $cachedWedding = null;

    public function mount(): void
    {
        $user = $this->authorizeCoupleAccess();
        $this->resolveWedding($user);

        if (! in_array($this->viewMode, ['calendar', 'list'], true)) {
            $this->viewMode = 'calendar';
        }

        $today = CarbonImmutable::now();
        $this->calendarYear = (int) $today->year;
        $this->calendarMonth = (int) $today->month;
        $this->selectedDate = $today->toDateString();
        $this->event_date = $this->selectedDate;
    }

    public function setViewMode(string $mode): void
    {
        $this->authorizeCoupleAccess();
        $this->statusMessage = '';
        $this->viewMode = in_array($mode, ['calendar', 'list'], true) ? $mode : 'calendar';
    }

    public function previousMonth(): void
    {
        $this->authorizeCoupleAccess();
        $this->statusMessage = '';
        $prev = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->subMonth();
        $this->calendarYear = (int) $prev->year;
        $this->calendarMonth = (int) $prev->month;
        $this->selectedDate = $prev->toDateString();
    }

    public function nextMonth(): void
    {
        $this->authorizeCoupleAccess();
        $this->statusMessage = '';
        $next = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->addMonth();
        $this->calendarYear = (int) $next->year;
        $this->calendarMonth = (int) $next->month;
        $this->selectedDate = $next->toDateString();
    }

    public function goToToday(): void
    {
        $this->authorizeCoupleAccess();
        $this->statusMessage = '';
        $today = CarbonImmutable::now();
        $this->calendarYear = (int) $today->year;
        $this->calendarMonth = (int) $today->month;
        $this->selectedDate = $today->toDateString();
    }

    public function goToWeddingDate(): void
    {
        $wedding = $this->requireWedding();
        $this->statusMessage = '';

        if ($wedding->wedding_date === null) {
            return;
        }

        $weddingDate = $wedding->wedding_date;
        $this->viewMode = 'calendar';
        $this->calendarYear = (int) $weddingDate->year;
        $this->calendarMonth = (int) $weddingDate->month;
        $this->selectedDate = $weddingDate->format('Y-m-d');
    }

    public function updatedCalendarMonth(): void
    {
        $this->statusMessage = '';
        $this->calendarMonth = max(1, min(12, $this->calendarMonth));
        $this->selectedDate = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->toDateString();
    }

    public function updatedCalendarYear(): void
    {
        $this->statusMessage = '';
        $this->calendarYear = max(1970, min(2100, $this->calendarYear));
        $this->selectedDate = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->toDateString();
    }

    public function updatedTypeFilter(): void
    {
        $this->statusMessage = '';
    }

    public function updatedStatusFilter(): void
    {
        $this->statusMessage = '';
    }

    public function selectDate(string $date): void
    {
        $this->authorizeCoupleAccess();
        $this->statusMessage = '';
        $parsed = CarbonImmutable::parse($date);
        $this->selectedDate = $parsed->toDateString();
        $this->calendarYear = (int) $parsed->year;
        $this->calendarMonth = (int) $parsed->month;
    }

    public function openNewEventModal(?string $presetDate = null): void
    {
        $this->requireWedding();
        $this->statusMessage = '';
        $this->resetEventForm($presetDate ?: $this->selectedDate);
        $this->showEventModal = true;
    }

    public function openEditEventModal(int $eventId): void
    {
        $wedding = $this->requireWedding();
        $this->statusMessage = '';

        $event = $wedding->events()->findOrFail($eventId);

        $this->editingEventId = $event->id;
        $this->title = $event->title;
        $this->event_type = $event->event_type;
        $this->event_date = $event->event_date->format('Y-m-d');
        $this->start_time = $event->formattedStartTime();
        $this->end_time = $event->formattedEndTime();
        $this->location = $event->location;
        $this->assigned_to = $event->assigned_to;
        $this->status = $event->status;
        $this->wedding_vendor_id = $event->wedding_vendor_id;
        $this->notes = $event->notes;

        $this->resetValidation();
        $this->showEventModal = true;
    }

    public function closeEventModal(): void
    {
        $this->statusMessage = '';
        $this->showEventModal = false;
        $this->resetEventForm($this->selectedDate);
    }

    public function saveEvent(WeddingCalendarService $calendarService): void
    {
        $wedding = $this->requireWedding();

        $this->start_time = $calendarService->normalizeTime($this->start_time);
        $this->end_time = $calendarService->normalizeTime($this->end_time);
        $this->wedding_vendor_id = filled($this->wedding_vendor_id) ? (int) $this->wedding_vendor_id : null;

        $validated = $this->validate(
            $calendarService->validationRules($wedding, $this->start_time),
            $calendarService->validationMessages(),
        );

        $editing = $this->editingEventId !== null
            ? $wedding->events()->findOrFail($this->editingEventId)
            : null;

        $saved = $calendarService->saveEvent(
            $wedding,
            $validated,
            WeddingEvent::SIDE_COUPLE,
            $editing,
        );

        $this->selectedDate = $saved->event_date->format('Y-m-d');
        $this->calendarYear = (int) $saved->event_date->year;
        $this->calendarMonth = (int) $saved->event_date->month;

        $this->showEventModal = false;
        $this->resetEventForm($this->selectedDate);

        $this->notify($editing !== null
            ? 'Compromisso atualizado com sucesso.'
            : 'Compromisso adicionado ao calendário.');
    }

    public function toggleEventCompleted(int $eventId, WeddingCalendarService $calendarService): void
    {
        $wedding = $this->requireWedding();
        $event = $wedding->events()->findOrFail($eventId);
        $updated = $calendarService->toggleCompleted($event);

        $this->notify($updated->isCompleted()
            ? "Compromisso \"{$updated->title}\" marcado como concluído."
            : "Compromisso \"{$updated->title}\" reaberto como agendado.");
    }

    public function cancelEvent(int $eventId, WeddingCalendarService $calendarService): void
    {
        $wedding = $this->requireWedding();
        $event = $wedding->events()->findOrFail($eventId);
        $updated = $calendarService->cancel($event);

        $this->notify("Compromisso \"{$updated->title}\" cancelado.");
    }

    public function reopenEvent(int $eventId, WeddingCalendarService $calendarService): void
    {
        $wedding = $this->requireWedding();
        $event = $wedding->events()->findOrFail($eventId);
        $updated = $calendarService->reopen($event);

        $this->notify("Compromisso \"{$updated->title}\" reaberto como agendado.");
    }

    public function deleteEvent(int $eventId): void
    {
        $wedding = $this->requireWedding();
        $event = $wedding->events()->findOrFail($eventId);
        $eventTitle = $event->title;
        $event->delete();

        if ($this->editingEventId === $eventId) {
            $this->showEventModal = false;
            $this->resetEventForm($this->selectedDate);
        }

        $this->notify("Compromisso \"{$eventTitle}\" excluído do calendário.");
    }

    public function render(WeddingCalendarService $calendarService): View
    {
        $user = $this->authorizeCoupleAccess();
        $wedding = $this->resolveWedding($user);

        $calendar = CalendarMonthBuilder::build(
            $this->calendarYear,
            $this->calendarMonth,
            $this->selectedDate,
        );

        $weddingDateKey = $wedding->wedding_date?->format('Y-m-d');
        $eventsByDate = collect();
        $checklistByDate = collect();
        $listTimeline = collect();

        if ($this->viewMode === 'calendar') {
            $events = $calendarService->eventsForRange(
                $wedding,
                $calendar['rangeStart'],
                $calendar['rangeEnd'],
                $this->typeFilter,
                $this->statusFilter,
            );

            $checklistItems = $calendarService->checklistItemsForRange(
                $wedding,
                $calendar['rangeStart'],
                $calendar['rangeEnd'],
                $this->typeFilter,
                $this->statusFilter,
            );

            $eventsByDate = $events->groupBy(fn (WeddingEvent $event): string => $event->event_date->format('Y-m-d'));
            $checklistByDate = $checklistItems->groupBy(
                fn (WeddingChecklistItem $item): string => $item->due_date?->format('Y-m-d') ?? ''
            )->forget('');

            $monthEventsCount = $events->filter(
                fn (WeddingEvent $event): bool => $event->event_date->betweenIncluded($calendar['monthStart'], $calendar['monthEnd'])
            )->count();
            $monthCompletedCount = $events->filter(
                fn (WeddingEvent $event): bool => $event->isCompleted()
                    && $event->event_date->betweenIncluded($calendar['monthStart'], $calendar['monthEnd'])
            )->count();
            $monthChecklistCount = $checklistItems->filter(
                fn (WeddingChecklistItem $item): bool => $item->due_date !== null
                    && $item->due_date->betweenIncluded($calendar['monthStart'], $calendar['monthEnd'])
            )->count();
        } else {
            $listEvents = $calendarService->eventsForList($wedding, $this->typeFilter, $this->statusFilter);
            $listChecklist = $calendarService->checklistItemsForList($wedding, $this->typeFilter, $this->statusFilter);

            $listTimeline = $this->buildUnifiedListTimeline($wedding, $listEvents, $listChecklist);
            $monthEventsCount = $listEvents->count();
            $monthCompletedCount = $listEvents->where('status', WeddingEvent::STATUS_CONCLUIDO)->count();
            $monthChecklistCount = $listChecklist->count();
        }

        $selectedDateEvents = $eventsByDate->get($this->selectedDate, collect());
        $selectedDateChecklist = $checklistByDate->get($this->selectedDate, collect());
        $vendors = $wedding->vendors()->orderBy('vendor_name')->get();

        return view('livewire.wedding.couple-calendar', [
            'user' => $user,
            'wedding' => $wedding,
            'calendar' => $calendar,
            'calendarMonthOptions' => CalendarMonthBuilder::monthOptions(),
            'calendarYearOptions' => CalendarMonthBuilder::yearOptions($this->calendarYear),
            'weddingDateKey' => $weddingDateKey,
            'eventsByDate' => $eventsByDate,
            'checklistByDate' => $checklistByDate,
            'selectedDateFormatted' => CalendarMonthBuilder::formatBrazilianDate($this->selectedDate),
            'selectedDateEvents' => $selectedDateEvents,
            'selectedDateChecklist' => $selectedDateChecklist,
            'selectedDateIsWeddingDay' => $weddingDateKey !== null && $weddingDateKey === $this->selectedDate,
            'listTimeline' => $listTimeline,
            'monthEventsCount' => $monthEventsCount,
            'monthCompletedCount' => $monthCompletedCount,
            'monthChecklistCount' => $monthChecklistCount,
            'daysUntilWedding' => $wedding->daysUntilWedding(),
            'vendors' => $vendors,
            'eventTypeLabels' => WeddingEvent::eventTypeLabels(),
            'eventStatusLabels' => WeddingEvent::statusLabels(),
            'assignedToLabels' => WeddingEvent::assignedToLabels($wedding),
        ]);
    }

    /**
     * @param  Collection<int, WeddingEvent>  $events
     * @param  Collection<int, WeddingChecklistItem>  $checklistItems
     * @return Collection<int, array<string, mixed>>
     */
    private function buildUnifiedListTimeline(
        Wedding $wedding,
        Collection $events,
        Collection $checklistItems,
    ): Collection {
        $items = collect();

        if ($wedding->wedding_date !== null && $this->typeFilter === 'all' && $this->statusFilter === 'all') {
            $dateKey = $wedding->wedding_date->format('Y-m-d');
            $items->push([
                'kind' => 'wedding_day',
                'date' => $dateKey,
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

    private function resetEventForm(?string $defaultDate = null): void
    {
        $this->editingEventId = null;
        $this->title = '';
        $this->event_type = WeddingEvent::TYPE_REUNIAO;
        $this->event_date = filled($defaultDate) ? $defaultDate : now()->toDateString();
        $this->start_time = null;
        $this->end_time = null;
        $this->location = null;
        $this->assigned_to = WeddingEvent::ASSIGNED_AMBOS;
        $this->status = WeddingEvent::STATUS_AGENDADO;
        $this->wedding_vendor_id = null;
        $this->notes = null;
        $this->resetValidation();
    }

    private function notify(string $message): void
    {
        $this->statusMessage = $message;
        $this->dispatch('toast', message: $message);
    }
}
