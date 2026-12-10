<?php

namespace App\Livewire\Vendor;

use App\Livewire\Dashboard\UserPanel;
use App\Models\VendorBlockedDate;
use App\Models\VendorProfile;
use App\Models\WeddingVendor;
use App\Support\CalendarMonthBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

#[Title('Agenda de Próximos Noivos — Nosso Voto')]
class VendorSchedule extends UserPanel
{
    #[Url(as: 'visualizacao', except: 'list')]
    public string $viewMode = 'list';

    public int $calendarYear = 0;

    public int $calendarMonth = 0;

    public string $selectedDate = '';

    public bool $showBlockModal = false;

    public ?int $editingBlockId = null;

    public string $block_start_date = '';

    public ?string $block_end_date = null;

    public string $block_type = VendorBlockedDate::TYPE_INDISPONIVEL;

    public ?string $block_reason = null;

    public ?string $block_notes = null;

    public function mount(): void
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isVendor() || $user->isAdmin()), 403);

        parent::mount();

        if (! in_array($this->viewMode, ['list', 'calendar'], true)) {
            $this->viewMode = 'list';
        }

        $today = CarbonImmutable::now();
        $this->calendarYear = (int) $today->year;
        $this->calendarMonth = (int) $today->month;
        $this->selectedDate = $today->toDateString();
    }

    public function setViewMode(string $mode): void
    {
        $this->authorizeVendorAccess();
        $this->statusMessage = '';
        $this->viewMode = in_array($mode, ['list', 'calendar'], true) ? $mode : 'list';
    }

    public function previousMonth(): void
    {
        $this->authorizeVendorAccess();
        $this->statusMessage = '';
        $prev = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->subMonth();
        $this->calendarYear = (int) $prev->year;
        $this->calendarMonth = (int) $prev->month;
        $this->selectedDate = $prev->toDateString();
    }

    public function nextMonth(): void
    {
        $this->authorizeVendorAccess();
        $this->statusMessage = '';
        $next = CarbonImmutable::create($this->calendarYear, $this->calendarMonth, 1)->addMonth();
        $this->calendarYear = (int) $next->year;
        $this->calendarMonth = (int) $next->month;
        $this->selectedDate = $next->toDateString();
    }

    public function goToToday(): void
    {
        $this->authorizeVendorAccess();
        $this->statusMessage = '';
        $today = CarbonImmutable::now();
        $this->calendarYear = (int) $today->year;
        $this->calendarMonth = (int) $today->month;
        $this->selectedDate = $today->toDateString();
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

    public function selectDate(string $date): void
    {
        $this->authorizeVendorAccess();
        $this->statusMessage = '';
        $parsed = CarbonImmutable::parse($date);
        $this->selectedDate = $parsed->toDateString();
        $this->calendarYear = (int) $parsed->year;
        $this->calendarMonth = (int) $parsed->month;
    }

    public function openNewBlockModal(?string $presetDate = null): void
    {
        $this->authorizeVendorAccess();
        $this->statusMessage = '';
        $this->resetBlockForm($presetDate ?: $this->selectedDate);
        $this->showBlockModal = true;
    }

    public function openEditBlockModal(int $blockId): void
    {
        $profile = $this->requireVendorProfile();
        $this->statusMessage = '';

        $block = $profile->blockedDates()->findOrFail($blockId);

        $this->editingBlockId = $block->id;
        $this->block_start_date = $block->blocked_date->format('Y-m-d');
        $this->block_end_date = $block->blocked_date->format('Y-m-d');
        $this->block_type = $block->block_type;
        $this->block_reason = $block->reason;
        $this->block_notes = $block->notes;

        $this->resetValidation();
        $this->showBlockModal = true;
    }

    public function closeBlockModal(): void
    {
        $this->statusMessage = '';
        $this->showBlockModal = false;
        $this->resetBlockForm($this->selectedDate);
    }

    public function saveBlockedDates(): void
    {
        $user = $this->authorizeVendorAccess();
        $profile = $this->resolveOrCreateVendorProfile($user);

        if ($this->editingBlockId !== null) {
            $block = $profile->blockedDates()->findOrFail($this->editingBlockId);

            $validated = $this->validate([
                'block_start_date' => ['required', 'date'],
                'block_type' => ['required', Rule::in(VendorBlockedDate::BLOCK_TYPES)],
                'block_reason' => ['nullable', 'string', 'max:255'],
                'block_notes' => ['nullable', 'string', 'max:2000'],
            ], [
                'block_start_date.required' => 'Informe a data do bloqueio.',
                'block_start_date.date' => 'Informe uma data válida para o bloqueio.',
                'block_type.in' => 'Selecione um tipo de bloqueio válido.',
            ]);

            $targetDate = CarbonImmutable::parse($validated['block_start_date'])->toDateString();

            DB::transaction(function () use ($profile, $block, $targetDate, $validated): void {
                $conflicting = $profile->blockedDates()
                    ->whereDate('blocked_date', $targetDate)
                    ->whereKeyNot($block->id)
                    ->first();

                if ($conflicting !== null) {
                    $conflicting->delete();
                }

                $block->update([
                    'blocked_date' => $targetDate,
                    'block_type' => $validated['block_type'],
                    'reason' => filled($validated['block_reason']) ? trim((string) $validated['block_reason']) : null,
                    'notes' => filled($validated['block_notes']) ? trim((string) $validated['block_notes']) : null,
                ]);
            });

            $this->selectedDate = $targetDate;
            $parsed = CarbonImmutable::parse($targetDate);
            $this->calendarYear = (int) $parsed->year;
            $this->calendarMonth = (int) $parsed->month;

            $this->showBlockModal = false;
            $this->resetBlockForm($this->selectedDate);
            $this->notify('Bloqueio de disponibilidade atualizado com sucesso.');

            return;
        }

        $validated = $this->validate([
            'block_start_date' => ['required', 'date'],
            'block_end_date' => ['nullable', 'date', 'after_or_equal:block_start_date'],
            'block_type' => ['required', Rule::in(VendorBlockedDate::BLOCK_TYPES)],
            'block_reason' => ['nullable', 'string', 'max:255'],
            'block_notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'block_start_date.required' => 'Informe a data inicial do bloqueio.',
            'block_start_date.date' => 'Informe uma data inicial válida.',
            'block_end_date.date' => 'Informe uma data final válida.',
            'block_end_date.after_or_equal' => 'A data final deve ser igual ou posterior à data inicial.',
            'block_type.in' => 'Selecione um tipo de bloqueio válido.',
        ]);

        $start = CarbonImmutable::parse($validated['block_start_date'])->startOfDay();
        $end = filled($validated['block_end_date'])
            ? CarbonImmutable::parse($validated['block_end_date'])->startOfDay()
            : $start;

        $totalDays = (int) $start->diffInDays($end) + 1;

        if ($totalDays > VendorBlockedDate::MAX_RANGE_DAYS) {
            $this->addError(
                'block_end_date',
                'O intervalo máximo por bloqueio é de '.VendorBlockedDate::MAX_RANGE_DAYS.' dias corridos.',
            );

            return;
        }

        $now = now();
        $reason = filled($validated['block_reason']) ? trim((string) $validated['block_reason']) : null;
        $notes = filled($validated['block_notes']) ? trim((string) $validated['block_notes']) : null;

        $rows = [];
        $cursor = $start;

        while ($cursor->lessThanOrEqualTo($end)) {
            $rows[] = [
                'vendor_profile_id' => $profile->id,
                'blocked_date' => $cursor->toDateString(),
                'block_type' => $validated['block_type'],
                'reason' => $reason,
                'notes' => $notes,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $cursor = $cursor->addDay();
        }

        VendorBlockedDate::query()->upsert(
            $rows,
            ['vendor_profile_id', 'blocked_date'],
            ['block_type', 'reason', 'notes', 'updated_at'],
        );

        $this->selectedDate = $start->toDateString();
        $this->calendarYear = (int) $start->year;
        $this->calendarMonth = (int) $start->month;

        $this->showBlockModal = false;
        $this->resetBlockForm($this->selectedDate);

        $message = $totalDays === 1
            ? 'Data '.$start->format('d/m/Y').' bloqueada na sua agenda.'
            : "{$totalDays} dias bloqueados na sua agenda ({$start->format('d/m/Y')} a {$end->format('d/m/Y')}).";

        $this->notify($message);
    }

    public function deleteBlockedDate(int $blockId): void
    {
        $profile = $this->requireVendorProfile();
        $block = $profile->blockedDates()->findOrFail($blockId);
        $formattedDate = $block->blocked_date->format('d/m/Y');
        $block->delete();

        if ($this->editingBlockId === $blockId) {
            $this->showBlockModal = false;
            $this->resetBlockForm($this->selectedDate);
        }

        $this->notify("Bloqueio do dia {$formattedDate} removido com sucesso.");
    }

    public function unblockDate(string $date): void
    {
        $profile = $this->requireVendorProfile();
        $targetDate = CarbonImmutable::parse($date)->toDateString();

        $deleted = $profile->blockedDates()
            ->whereDate('blocked_date', $targetDate)
            ->delete();

        if ($deleted > 0) {
            $this->notify('Data '.CarbonImmutable::parse($targetDate)->format('d/m/Y').' desbloqueada na sua agenda.');
        }
    }

    public function render(): View
    {
        $data = $this->viewData(true);
        /** @var VendorProfile|null $vendorProfile */
        $vendorProfile = $data['vendorProfile'];

        $calendar = CalendarMonthBuilder::build(
            $this->calendarYear,
            $this->calendarMonth,
            $this->selectedDate,
        );

        $calendarEntriesByDate = collect();
        $undatedScheduleEntries = collect();
        $blockedDatesByDate = collect();
        $blockedDateConflict = null;
        $sameDayWeddingsCount = 0;

        if ($vendorProfile !== null) {
            if ($this->viewMode === 'calendar') {
                $rangeEntries = $this->resolveCalendarRangeEntries(
                    $vendorProfile,
                    $calendar['rangeStart'],
                    $calendar['rangeEnd'],
                );

                $calendarEntriesByDate = $rangeEntries->groupBy(
                    fn (WeddingVendor $entry): string => $entry->resolvedEventDate()?->format('Y-m-d') ?? ''
                )->forget('');

                $undatedScheduleEntries = $this->resolveUndatedEntries($vendorProfile);

                $blockedDatesByDate = $vendorProfile->blockedDates()
                    ->whereBetween('blocked_date', [$calendar['rangeStart'], $calendar['rangeEnd']])
                    ->orderBy('blocked_date')
                    ->get()
                    ->keyBy(fn (VendorBlockedDate $block): string => $block->blocked_date->format('Y-m-d'));
            }

            if ($this->showScheduleModal && filled($this->event_date)) {
                $targetDate = CarbonImmutable::parse($this->event_date)->toDateString();

                $blockedDateConflict = $vendorProfile->blockedDates()
                    ->whereDate('blocked_date', $targetDate)
                    ->first();

                $sameDayQuery = WeddingVendor::query()
                    ->leftJoin('weddings', 'weddings.id', '=', 'wedding_vendors.wedding_id')
                    ->where('wedding_vendors.vendor_profile_id', $vendorProfile->id)
                    ->whereRaw('COALESCE(wedding_vendors.event_date, weddings.wedding_date) = ?', [$targetDate]);

                if ($this->editingEntryId !== null) {
                    $sameDayQuery->where('wedding_vendors.id', '!=', $this->editingEntryId);
                }

                $sameDayWeddingsCount = $sameDayQuery->count();
            }
        }

        $selectedDateEntries = $calendarEntriesByDate->get($this->selectedDate, collect());
        $selectedDateBlock = $blockedDatesByDate->get($this->selectedDate);

        return view('livewire.vendor.vendor-schedule', [
            ...$data,
            'calendar' => $calendar,
            'calendarMonthOptions' => CalendarMonthBuilder::monthOptions(),
            'calendarYearOptions' => CalendarMonthBuilder::yearOptions($this->calendarYear),
            'calendarEntriesByDate' => $calendarEntriesByDate,
            'undatedScheduleEntries' => $undatedScheduleEntries,
            'blockedDatesByDate' => $blockedDatesByDate,
            'selectedDateFormatted' => CalendarMonthBuilder::formatBrazilianDate($this->selectedDate),
            'selectedDateEntries' => $selectedDateEntries,
            'selectedDateBlock' => $selectedDateBlock,
            'blockedDateConflict' => $blockedDateConflict,
            'sameDayWeddingsCount' => $sameDayWeddingsCount,
            'blockTypeLabels' => VendorBlockedDate::blockTypeLabels(),
        ]);
    }

    /**
     * @return Collection<int, WeddingVendor>
     */
    private function resolveCalendarRangeEntries(VendorProfile $profile, string $rangeStart, string $rangeEnd): Collection
    {
        $query = WeddingVendor::query()
            ->select('wedding_vendors.*')
            ->with('wedding')
            ->leftJoin('weddings', 'weddings.id', '=', 'wedding_vendors.wedding_id')
            ->where('wedding_vendors.vendor_profile_id', $profile->id)
            ->whereRaw('COALESCE(wedding_vendors.event_date, weddings.wedding_date) BETWEEN ? AND ?', [$rangeStart, $rangeEnd])
            ->orderByRaw('COALESCE(wedding_vendors.event_date, weddings.wedding_date) ASC')
            ->orderBy('wedding_vendors.id');

        $this->applyScheduleFilters($query);

        return $query->get();
    }

    /**
     * @return Collection<int, WeddingVendor>
     */
    private function resolveUndatedEntries(VendorProfile $profile): Collection
    {
        $query = WeddingVendor::query()
            ->select('wedding_vendors.*')
            ->with('wedding')
            ->leftJoin('weddings', 'weddings.id', '=', 'wedding_vendors.wedding_id')
            ->where('wedding_vendors.vendor_profile_id', $profile->id)
            ->whereRaw('COALESCE(wedding_vendors.event_date, weddings.wedding_date) IS NULL')
            ->orderBy('wedding_vendors.id');

        $this->applyScheduleFilters($query);

        return $query->get();
    }

    private function resetBlockForm(?string $defaultDate = null): void
    {
        $date = filled($defaultDate) ? $defaultDate : now()->toDateString();
        $this->editingBlockId = null;
        $this->block_start_date = $date;
        $this->block_end_date = $date;
        $this->block_type = VendorBlockedDate::TYPE_INDISPONIVEL;
        $this->block_reason = null;
        $this->block_notes = null;
        $this->resetValidation();
    }
}
