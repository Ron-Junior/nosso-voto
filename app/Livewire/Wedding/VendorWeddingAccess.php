<?php

namespace App\Livewire\Wedding;

use App\Models\PinterestInspiration;
use App\Models\PlatformSetting;
use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingEvent;
use App\Models\WeddingVendor;
use App\Services\WeddingCalendarService;
use App\Services\WeddingChecklistService;
use App\Support\CalendarMonthBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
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

    // Cerimonialista Calendar Section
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

    private ?WeddingVendor $cachedAccessVendor = null;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->activeSection = in_array($this->activeSection, ['vendors', 'checklist', 'calendar', 'inspirations'], true)
            ? $this->activeSection
            : 'vendors';

        $today = CarbonImmutable::now();
        $this->calendarYear = (int) $today->year;
        $this->calendarMonth = (int) $today->month;
        $this->calendarSelectedDate = $today->toDateString();
        $this->event_date = $this->calendarSelectedDate;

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
        $this->activeSection = in_array($section, ['vendors', 'checklist', 'calendar', 'inspirations'], true)
            ? $section
            : 'vendors';
    }

    public function setCalendarViewMode(string $mode): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->activeSection = 'calendar';
        $this->calendarViewMode = in_array($mode, ['calendar', 'list'], true) ? $mode : 'calendar';
    }

    public function previousCalendarMonth(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->activeSection = 'calendar';
        $prev = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->subMonth();
        $this->calendarYear = (int) $prev->year;
        $this->calendarMonth = (int) $prev->month;
        $this->calendarSelectedDate = $prev->toDateString();
    }

    public function nextCalendarMonth(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->activeSection = 'calendar';
        $next = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->addMonth();
        $this->calendarYear = (int) $next->year;
        $this->calendarMonth = (int) $next->month;
        $this->calendarSelectedDate = $next->toDateString();
    }

    public function goToCalendarToday(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->activeSection = 'calendar';
        $today = CarbonImmutable::now();
        $this->calendarYear = (int) $today->year;
        $this->calendarMonth = (int) $today->month;
        $this->calendarSelectedDate = $today->toDateString();
    }

    public function goToWeddingDate(): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->activeSection = 'calendar';

        $weddingDate = $accessVendor->wedding->wedding_date;

        if ($weddingDate === null) {
            return;
        }

        $this->calendarViewMode = 'calendar';
        $this->calendarYear = (int) $weddingDate->year;
        $this->calendarMonth = (int) $weddingDate->month;
        $this->calendarSelectedDate = $weddingDate->format('Y-m-d');
    }

    public function updatedCalendarMonth(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->calendarMonth = max(1, min(12, $this->calendarMonth));
        $this->calendarSelectedDate = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->toDateString();
    }

    public function updatedCalendarYear(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->calendarYear = max(1970, min(2100, $this->calendarYear));
        $this->calendarSelectedDate = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->toDateString();
    }

    public function updatedCalendarTypeFilter(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
    }

    public function updatedCalendarStatusFilter(): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
    }

    public function selectCalendarDate(string $date): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->activeSection = 'calendar';
        $parsed = CarbonImmutable::parse($date);
        $this->calendarSelectedDate = $parsed->toDateString();
        $this->calendarYear = (int) $parsed->year;
        $this->calendarMonth = (int) $parsed->month;
    }

    public function openNewCalendarEventModal(?string $presetDate = null): void
    {
        $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->activeSection = 'calendar';
        $this->resetCalendarEventForm($presetDate ?: $this->calendarSelectedDate);
        $this->showCalendarEventModal = true;
    }

    public function openEditCalendarEventModal(int $eventId): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $this->statusMessage = '';
        $this->activeSection = 'calendar';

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
        $this->activeSection = 'calendar';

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

        $this->notify($editing !== null
            ? 'Compromisso atualizado no calendário do casal.'
            : 'Compromisso adicionado ao calendário do casal.');
    }

    public function toggleCalendarEventCompleted(int $eventId, WeddingCalendarService $calendarService): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $this->activeSection = 'calendar';

        $event = $accessVendor->wedding->events()->findOrFail($eventId);
        $updated = $calendarService->toggleCompleted($event);

        $this->notify($updated->isCompleted()
            ? "Compromisso \"{$updated->title}\" marcado como concluído!"
            : "Compromisso \"{$updated->title}\" reaberto como agendado.");
    }

    public function cancelCalendarEvent(int $eventId, WeddingCalendarService $calendarService): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();
        $this->activeSection = 'calendar';

        $event = $accessVendor->wedding->events()->findOrFail($eventId);
        $updated = $calendarService->cancel($event);

        $this->notify("Compromisso \"{$updated->title}\" cancelado.");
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

    public function render(WeddingCalendarService $calendarService): View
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

        $calendarScheduledCount = 0;
        $calendar = null;
        $calendarEventsByDate = collect();
        $calendarChecklistByDate = collect();
        $calendarListTimeline = collect();
        $calendarVendorsForSelect = collect();
        $weddingDateKey = null;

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

            $calendarScheduledCount = $wedding->events()
                ->where('status', WeddingEvent::STATUS_AGENDADO)
                ->count();

            if ($this->activeSection === 'calendar') {
                $calendar = CalendarMonthBuilder::build(
                    $this->calendarYear,
                    $this->calendarMonth,
                    $this->calendarSelectedDate,
                );
                $weddingDateKey = $wedding->wedding_date?->format('Y-m-d');
                $calendarVendorsForSelect = $wedding->vendors()->orderBy('vendor_name')->get();

                if ($this->calendarViewMode === 'calendar') {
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

                    $calendarEventsByDate = $rangeEvents->groupBy(
                        fn (WeddingEvent $event): string => $event->event_date->format('Y-m-d')
                    );
                    $calendarChecklistByDate = $rangeChecklist->groupBy(
                        fn (WeddingChecklistItem $item): string => $item->due_date?->format('Y-m-d') ?? ''
                    )->forget('');
                } else {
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
                    $calendarListTimeline = $this->buildCalendarListTimeline($wedding, $listEvents, $listChecklist);
                }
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
            'calendarScheduledCount' => $calendarScheduledCount,
            'calendar' => $calendar,
            'calendarMonthOptions' => CalendarMonthBuilder::monthOptions(),
            'calendarYearOptions' => CalendarMonthBuilder::yearOptions($this->calendarYear),
            'weddingDateKey' => $weddingDateKey,
            'calendarEventsByDate' => $calendarEventsByDate,
            'calendarChecklistByDate' => $calendarChecklistByDate,
            'calendarSelectedDateFormatted' => CalendarMonthBuilder::formatBrazilianDate($this->calendarSelectedDate),
            'calendarSelectedDateEvents' => $calendarEventsByDate->get($this->calendarSelectedDate, collect()),
            'calendarSelectedDateChecklist' => $calendarChecklistByDate->get($this->calendarSelectedDate, collect()),
            'calendarSelectedDateIsWeddingDay' => $weddingDateKey !== null && $weddingDateKey === $this->calendarSelectedDate,
            'calendarListTimeline' => $calendarListTimeline,
            'calendarVendorsForSelect' => $calendarVendorsForSelect,
            'eventTypeLabels' => WeddingEvent::eventTypeLabels(),
            'eventStatusLabels' => WeddingEvent::statusLabels(),
            'eventAssignedToLabels' => WeddingEvent::assignedToLabels($wedding),
            ...$summary,
        ]);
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
