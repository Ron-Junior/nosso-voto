<?php

namespace App\Livewire\Vendor;

use App\Models\User;
use App\Models\VendorBlockedDate;
use App\Models\VendorProfile;
use App\Models\WeddingVendor;
use App\Services\VendorScheduleService;
use App\Support\CalendarMonthBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator as PaginatorImplementation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Agenda de Próximos Noivos — Nosso Voto')]
class VendorSchedule extends Component
{
    use WithPagination;

    #[Url(as: 'visualizacao', except: 'list')]
    public string $viewMode = 'list';

    public int $calendarYear = 0;

    public int $calendarMonth = 0;

    public string $selectedDate = '';

    public string $periodFilter = 'upcoming';

    public string $statusFilter = 'all';

    public string $search = '';

    public function mount(): void
    {
        $this->authorizeVendorAccess();

        if (! in_array($this->viewMode, ['list', 'calendar'], true)) {
            $this->viewMode = 'list';
        }

        $today = CarbonImmutable::now();
        $this->calendarYear = (int) $today->year;
        $this->calendarMonth = (int) $today->month;
        $this->selectedDate = $today->toDateString();
    }

    #[On('vendor-schedule-updated')]
    public function refreshSchedule(?string $focusDate = null): void
    {
        if (filled($focusDate)) {
            $parsed = CarbonImmutable::parse($focusDate);
            $this->selectedDate = $parsed->toDateString();
            $this->calendarYear = (int) $parsed->year;
            $this->calendarMonth = (int) $parsed->month;
        }

        unset($this->vendorProfile, $this->scheduleSummary, $this->scheduleEntries, $this->calendarData);
        $this->renderIsland('schedule-summary');
    }

    public function setViewMode(string $mode): void
    {
        $this->authorizeVendorAccess();
        $this->viewMode = in_array($mode, ['list', 'calendar'], true) ? $mode : 'list';
        $this->resetPage('schedulePage');
    }

    public function setPeriodFilter(string $period): void
    {
        $this->authorizeVendorAccess();

        if (in_array($period, ['upcoming', 'past', 'all'], true)) {
            $this->periodFilter = $period;
            $this->resetPage('schedulePage');
        }
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage('schedulePage');
    }

    public function updatedSearch(): void
    {
        $this->resetPage('schedulePage');
    }

    public function previousMonth(): void
    {
        $this->authorizeVendorAccess();
        $prev = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->subMonth();
        $this->calendarYear = (int) $prev->year;
        $this->calendarMonth = (int) $prev->month;
        $this->selectedDate = $prev->toDateString();
    }

    public function nextMonth(): void
    {
        $this->authorizeVendorAccess();
        $next = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->addMonth();
        $this->calendarYear = (int) $next->year;
        $this->calendarMonth = (int) $next->month;
        $this->selectedDate = $next->toDateString();
    }

    public function goToToday(): void
    {
        $this->authorizeVendorAccess();
        $today = CarbonImmutable::now();
        $this->calendarYear = (int) $today->year;
        $this->calendarMonth = (int) $today->month;
        $this->selectedDate = $today->toDateString();
    }

    public function updatedCalendarMonth(): void
    {
        $this->calendarMonth = max(1, min(12, $this->calendarMonth));
        $this->selectedDate = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->toDateString();
    }

    public function updatedCalendarYear(): void
    {
        $this->calendarYear = max(1970, min(2100, $this->calendarYear));
        $this->selectedDate = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->toDateString();
    }

    public function selectDate(string $date): void
    {
        $this->authorizeVendorAccess();
        $parsed = CarbonImmutable::parse($date);
        $this->selectedDate = $parsed->toDateString();
        $this->calendarYear = (int) $parsed->year;
        $this->calendarMonth = (int) $parsed->month;
    }

    public function updateScheduleStatus(int $entryId, string $status): void
    {
        $profile = $this->requireVendorProfile();

        abort_unless(in_array($status, WeddingVendor::STATUSES, true), 422);

        $entry = $profile->scheduleEntries()->with('wedding')->findOrFail($entryId);
        $entry->update(['status' => $status]);
        unset($this->scheduleSummary, $this->scheduleEntries, $this->calendarData);
        $this->renderIsland('schedule-summary');

        $this->dispatch('toast', message: "Status de {$entry->resolvedCoupleNames()} atualizado para {$entry->statusLabel()}.");
    }

    public function deleteScheduleEntry(int $entryId): void
    {
        $profile = $this->requireVendorProfile();
        $entry = $profile->scheduleEntries()->findOrFail($entryId);

        if ($entry->wedding_id === null || $entry->created_by_side === WeddingVendor::SIDE_VENDOR) {
            $entry->delete();
            $message = 'Casamento removido da sua agenda.';
        } else {
            $entry->update(['vendor_profile_id' => null]);
            $message = 'Casamento desvinculado da sua agenda.';
        }

        unset($this->scheduleSummary, $this->scheduleEntries, $this->calendarData);
        $this->renderIsland('schedule-summary');
        $this->dispatch('toast', message: $message);
    }

    public function regenerateEntryInviteToken(int $entryId): void
    {
        $profile = $this->requireVendorProfile();
        $entry = $profile->scheduleEntries()->with('wedding')->findOrFail($entryId);
        $entry->regenerateInviteToken();
        unset($this->scheduleEntries, $this->calendarData);

        $this->dispatch('toast', message: "Novo código de vínculo gerado para {$entry->resolvedCoupleNames()}.");
    }

    public function notifyInviteCopied(string $coupleNames): void
    {
        $this->authorizeVendorAccess();
        $this->dispatch('toast', message: "Código de vínculo de {$coupleNames} copiado para a área de transferência.");
    }

    public function deleteBlockedDate(int $blockId): void
    {
        $profile = $this->requireVendorProfile();
        $block = $profile->blockedDates()->findOrFail($blockId);
        $formattedDate = $block->blocked_date->format('d/m/Y');
        $block->delete();

        unset($this->calendarData);
        $this->dispatch('toast', message: "Bloqueio do dia {$formattedDate} removido com sucesso.");
    }

    #[Computed]
    public function vendorProfile(): ?VendorProfile
    {
        return $this->authorizeVendorAccess()->vendorProfile()->first();
    }

    /**
     * @return array{
     *     totalEntriesCount: int,
     *     upcomingCount: int,
     *     pastCount: int,
     *     totalContracted: float,
     *     totalPaid: float,
     *     remainingToReceive: float,
     * }
     */
    #[Computed]
    public function scheduleSummary(): array
    {
        return app(VendorScheduleService::class)->buildSummary($this->vendorProfile);
    }

    /**
     * @return LengthAwarePaginator<int, WeddingVendor>
     */
    #[Computed]
    public function scheduleEntries(): LengthAwarePaginator
    {
        $profile = $this->vendorProfile;

        if ($profile === null) {
            return new PaginatorImplementation([], 0, 15, 1, ['pageName' => 'schedulePage']);
        }

        return app(VendorScheduleService::class)->paginateEntries(
            $profile,
            $this->periodFilter,
            $this->statusFilter,
            $this->search,
            15,
            'schedulePage',
        );
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function calendar(): array
    {
        return CalendarMonthBuilder::build(
            $this->calendarYear,
            $this->calendarMonth,
            $this->selectedDate,
        );
    }

    /**
     * @return array{
     *     entriesByDate: Collection<string, Collection<int, WeddingVendor>>,
     *     undatedEntries: Collection<int, WeddingVendor>,
     *     blockedDatesByDate: Collection<string, VendorBlockedDate>,
     * }
     */
    #[Computed]
    public function calendarData(): array
    {
        $profile = $this->vendorProfile;

        if ($profile === null) {
            return [
                'entriesByDate' => collect(),
                'undatedEntries' => collect(),
                'blockedDatesByDate' => collect(),
            ];
        }

        $calendar = $this->calendar;
        $service = app(VendorScheduleService::class);

        $rangeEntries = $service->calendarRangeEntries(
            $profile,
            $calendar['rangeStart'],
            $calendar['rangeEnd'],
            $this->statusFilter,
            $this->search,
        );

        $entriesByDate = $rangeEntries->groupBy(
            fn (WeddingVendor $entry): string => $entry->resolvedEventDate()?->format('Y-m-d') ?? ''
        )->forget('');

        $undatedEntries = $service->undatedEntries(
            $profile,
            $this->statusFilter,
            $this->search,
        );

        $blockedDatesByDate = $profile->blockedDates()
            ->whereBetween('blocked_date', [$calendar['rangeStart'], $calendar['rangeEnd']])
            ->orderBy('blocked_date')
            ->get()
            ->keyBy(fn (VendorBlockedDate $block): string => $block->blocked_date->format('Y-m-d'));

        return [
            'entriesByDate' => $entriesByDate,
            'undatedEntries' => $undatedEntries,
            'blockedDatesByDate' => $blockedDatesByDate,
        ];
    }

    public function render(): View
    {
        $user = $this->authorizeVendorAccess();
        $vendorProfile = $this->vendorProfile;

        return view('livewire.vendor.vendor-schedule', [
            'user' => $user,
            'vendorProfile' => $vendorProfile,
            'scheduleSummary' => $this->scheduleSummary,
            'statusLabels' => WeddingVendor::statusLabels(),
            'calendarMonthOptions' => $this->viewMode === 'calendar' ? CalendarMonthBuilder::monthOptions() : [],
            'calendarYearOptions' => $this->viewMode === 'calendar' ? CalendarMonthBuilder::yearOptions($this->calendarYear) : [],
            'selectedDateFormatted' => CalendarMonthBuilder::formatBrazilianDate($this->selectedDate),
        ]);
    }

    private function authorizeVendorAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isVendor() || $user->isAdmin()), 403);

        return $user;
    }

    private function requireVendorProfile(): VendorProfile
    {
        $profile = $this->vendorProfile;

        abort_if($profile === null, 404);

        return $profile;
    }
}
