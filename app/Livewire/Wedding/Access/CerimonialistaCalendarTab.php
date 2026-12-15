<?php

namespace App\Livewire\Wedding\Access;

use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingEvent;
use App\Models\WeddingVendor;
use App\Services\InviteTokenAccessResolver;
use App\Services\WeddingCalendarService;
use App\Support\CalendarMonthBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection as SupportCollection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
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

    public function mount(string $token): void
    {
        $this->token = $token;

        $today = CarbonImmutable::now();
        $this->calendarYear = (int) $today->year;
        $this->calendarMonth = (int) $today->month;
        $this->calendarSelectedDate = $today->toDateString();

        $this->authorizeCerimonialistaAccess();
    }

    #[On('calendar-event-saved')]
    public function handleCalendarEventSaved(?string $date = null): void
    {
        if (filled($date)) {
            $parsed = CarbonImmutable::parse($date);
            $this->calendarSelectedDate = $parsed->toDateString();
            $this->calendarYear = (int) $parsed->year;
            $this->calendarMonth = (int) $parsed->month;
        }

        $this->invalidateCalendarCache();
    }

    #[Computed]
    public function accessVendor(): WeddingVendor
    {
        $vendor = app(InviteTokenAccessResolver::class)->resolve($this->token);
        abort_unless($vendor->isCerimonialista(), 403);

        return $vendor;
    }

    #[Computed]
    public function wedding(): Wedding
    {
        return $this->accessVendor->wedding;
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
        $this->calendarViewMode = in_array($mode, ['calendar', 'list'], true) ? $mode : 'calendar';
        $this->invalidateCalendarCache();
    }

    public function previousCalendarMonth(): void
    {
        $this->authorizeCerimonialistaAccess();
        $prev = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->subMonth();
        $this->calendarYear = (int) $prev->year;
        $this->calendarMonth = (int) $prev->month;
        $this->calendarSelectedDate = $prev->toDateString();
        $this->invalidateCalendarCache();
    }

    public function nextCalendarMonth(): void
    {
        $this->authorizeCerimonialistaAccess();
        $next = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->addMonth();
        $this->calendarYear = (int) $next->year;
        $this->calendarMonth = (int) $next->month;
        $this->calendarSelectedDate = $next->toDateString();
        $this->invalidateCalendarCache();
    }

    public function goToCalendarToday(): void
    {
        $this->authorizeCerimonialistaAccess();
        $today = CarbonImmutable::now();
        $this->calendarYear = (int) $today->year;
        $this->calendarMonth = (int) $today->month;
        $this->calendarSelectedDate = $today->toDateString();
        $this->invalidateCalendarCache();
    }

    public function goToWeddingDate(): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();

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
        $this->calendarMonth = max(1, min(12, $this->calendarMonth));
        $this->calendarSelectedDate = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->toDateString();
        $this->invalidateCalendarCache();
    }

    public function updatedCalendarYear(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->calendarYear = max(1970, min(2100, $this->calendarYear));
        $this->calendarSelectedDate = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->toDateString();
        $this->invalidateCalendarCache();
    }

    public function updatedCalendarTypeFilter(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->invalidateCalendarCache();
    }

    public function updatedCalendarStatusFilter(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->invalidateCalendarCache();
    }

    public function selectCalendarDate(string $date): void
    {
        $this->authorizeCerimonialistaAccess();
        $parsed = CarbonImmutable::parse($date);
        $this->calendarSelectedDate = $parsed->toDateString();
        $this->calendarYear = (int) $parsed->year;
        $this->calendarMonth = (int) $parsed->month;
        $this->invalidateCalendarCache();
    }

    public function toggleCalendarEventCompleted(int $eventId, WeddingCalendarService $calendarService): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();

        $event = $accessVendor->wedding->events()->findOrFail($eventId);
        $updated = $calendarService->toggleCompleted($event);

        $this->invalidateCalendarCache();
        $this->dispatch('access-calendar-updated');
        $this->dispatch('toast', message: $updated->isCompleted()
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
        $this->dispatch('toast', message: "Compromisso \"{$updated->title}\" cancelado.");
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
}
