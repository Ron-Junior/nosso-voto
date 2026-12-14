<?php

namespace App\Livewire\Vendor;

use App\Models\User;
use App\Models\VendorBlockedDate;
use App\Models\VendorProfile;
use App\Models\WeddingVendor;
use App\Services\VendorScheduleService;
use App\Support\CalendarMonthBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Agenda de Próximos Noivos — Nosso Voto')]
class VendorSchedule extends Component
{
    #[Url(as: 'visualizacao', except: 'list')]
    public string $viewMode = 'list';

    public int $calendarYear = 0;

    public int $calendarMonth = 0;

    public string $selectedDate = '';

    public string $periodFilter = 'upcoming';

    public string $statusFilter = 'all';

    public string $search = '';

    public bool $showScheduleModal = false;

    public ?int $editingEntryId = null;

    public string $couple_names = '';

    public ?string $event_date = null;

    public ?string $event_city = null;

    public ?string $event_venue = null;

    public ?string $contact_name = null;

    public ?string $contact_phone = null;

    public ?string $contact_email = null;

    public string $contracted_amount = '0.00';

    public string $paid_amount = '0.00';

    public string $status = WeddingVendor::STATUS_CONTRACTED;

    public ?string $notes = null;

    public bool $showBlockModal = false;

    public ?int $editingBlockId = null;

    public string $block_start_date = '';

    public ?string $block_end_date = null;

    public string $block_type = VendorBlockedDate::TYPE_INDISPONIVEL;

    public ?string $block_reason = null;

    public ?string $block_notes = null;

    public string $statusMessage = '';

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

    public function setViewMode(string $mode): void
    {
        $this->authorizeVendorAccess();
        $this->statusMessage = '';
        $this->viewMode = in_array($mode, ['list', 'calendar'], true) ? $mode : 'list';
    }

    public function setPeriodFilter(string $period): void
    {
        $this->authorizeVendorAccess();
        $this->statusMessage = '';

        if (in_array($period, ['upcoming', 'past', 'all'], true)) {
            $this->periodFilter = $period;
        }
    }

    public function updatedPeriodFilter(): void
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

    public function openNewScheduleModal(?string $presetDate = null): void
    {
        $this->authorizeVendorAccess();
        $this->statusMessage = '';
        $this->resetScheduleForm();
        $this->event_date = filled($presetDate) ? $presetDate : null;
        $this->showScheduleModal = true;
    }

    public function closeScheduleModal(): void
    {
        $this->statusMessage = '';
        $this->showScheduleModal = false;
        $this->resetScheduleForm();
    }

    public function editScheduleEntry(int $entryId): void
    {
        $profile = $this->requireVendorProfile();
        $this->statusMessage = '';

        $entry = $profile->scheduleEntries()->with('wedding')->findOrFail($entryId);

        $this->editingEntryId = $entry->id;
        $resolvedNames = $entry->resolvedCoupleNames();
        $this->couple_names = $resolvedNames === 'Casal a definir' ? ($entry->couple_names ?? '') : $resolvedNames;
        $this->event_date = $entry->resolvedEventDate()?->format('Y-m-d');
        $this->event_city = $entry->resolvedEventCity();
        $this->event_venue = $entry->resolvedEventVenue();
        $this->contact_name = $entry->contact_name;
        $this->contact_phone = $entry->contact_phone;
        $this->contact_email = $entry->contact_email;
        $this->contracted_amount = number_format((float) $entry->contracted_amount, 2, '.', '');
        $this->paid_amount = number_format((float) $entry->paid_amount, 2, '.', '');
        $this->status = $entry->status;
        $this->notes = $entry->notes;

        $this->resetValidation();
        $this->showScheduleModal = true;
    }

    public function saveScheduleEntry(VendorScheduleService $scheduleService): void
    {
        $user = $this->authorizeVendorAccess();
        $profile = $scheduleService->resolveOrCreateProfileForUser($user, [
            'contact_phone' => $this->contact_phone,
        ]);
        unset($this->vendorProfile);

        $validated = $this->validate([
            'couple_names' => ['required', 'string', 'max:255'],
            'event_date' => ['nullable', 'date'],
            'event_city' => ['nullable', 'string', 'max:255'],
            'event_venue' => ['nullable', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contracted_amount' => ['required', 'numeric', 'min:0'],
            'paid_amount' => ['required', 'numeric', 'min:0'],
            'status' => ['required', Rule::in(WeddingVendor::STATUSES)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'couple_names.required' => 'Informe os nomes dos noivos (ex.: Ana & Lucas).',
            'event_date.date' => 'Informe uma data válida para o casamento.',
            'contact_email.email' => 'Informe um e-mail de contato válido.',
            'contracted_amount.required' => 'Informe o valor contratado.',
            'contracted_amount.numeric' => 'O valor contratado deve ser numérico.',
            'contracted_amount.min' => 'O valor contratado não pode ser negativo.',
            'paid_amount.required' => 'Informe o valor já recebido.',
            'paid_amount.numeric' => 'O valor recebido deve ser numérico.',
            'paid_amount.min' => 'O valor recebido não pode ser negativo.',
            'status.in' => 'Selecione um status válido.',
        ]);

        $payload = [
            'couple_names' => trim($validated['couple_names']),
            'event_date' => filled($validated['event_date']) ? $validated['event_date'] : null,
            'event_city' => filled($validated['event_city']) ? trim((string) $validated['event_city']) : null,
            'event_venue' => filled($validated['event_venue']) ? trim((string) $validated['event_venue']) : null,
            'contact_name' => filled($validated['contact_name']) ? trim((string) $validated['contact_name']) : null,
            'contact_phone' => filled($validated['contact_phone']) ? trim((string) $validated['contact_phone']) : null,
            'contact_email' => filled($validated['contact_email']) ? trim((string) $validated['contact_email']) : null,
            'contracted_amount' => $validated['contracted_amount'],
            'paid_amount' => $validated['paid_amount'],
            'status' => $validated['status'],
            'notes' => filled($validated['notes']) ? trim((string) $validated['notes']) : null,
        ];

        if ($this->editingEntryId !== null) {
            $entry = $profile->scheduleEntries()->findOrFail($this->editingEntryId);
            $entry->update($payload);
            $message = 'Casamento na agenda atualizado com sucesso.';
        } else {
            $profile->scheduleEntries()->create([
                ...$payload,
                'wedding_id' => null,
                'created_by_side' => WeddingVendor::SIDE_VENDOR,
                'vendor_name' => $profile->business_name,
                'category' => $profile->category,
                'estimated_amount' => 0,
            ]);
            $message = 'Casamento adicionado à agenda com sucesso.';
        }

        $this->showScheduleModal = false;
        $this->resetScheduleForm();
        unset($this->scheduleSummary, $this->scheduleEntries, $this->calendarData, $this->dateConflictInfo);
        $this->notify($message);
    }

    public function updateScheduleStatus(int $entryId, string $status): void
    {
        $profile = $this->requireVendorProfile();

        abort_unless(in_array($status, WeddingVendor::STATUSES, true), 422);

        $entry = $profile->scheduleEntries()->with('wedding')->findOrFail($entryId);
        $entry->update(['status' => $status]);
        unset($this->scheduleSummary, $this->scheduleEntries, $this->calendarData);

        $this->notify("Status de {$entry->resolvedCoupleNames()} atualizado para {$entry->statusLabel()}.");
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

        if ($this->editingEntryId === $entryId) {
            $this->showScheduleModal = false;
            $this->resetScheduleForm();
        }

        unset($this->scheduleSummary, $this->scheduleEntries, $this->calendarData);
        $this->notify($message);
    }

    public function regenerateEntryInviteToken(int $entryId): void
    {
        $profile = $this->requireVendorProfile();
        $entry = $profile->scheduleEntries()->with('wedding')->findOrFail($entryId);
        $entry->regenerateInviteToken();
        unset($this->scheduleEntries, $this->calendarData);

        $this->notify("Novo código de vínculo gerado para {$entry->resolvedCoupleNames()}.");
    }

    public function notifyInviteCopied(string $coupleNames): void
    {
        $this->authorizeVendorAccess();
        $this->notify("Código de vínculo de {$coupleNames} copiado para a área de transferência.");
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

    public function saveBlockedDates(VendorScheduleService $scheduleService): void
    {
        $user = $this->authorizeVendorAccess();
        $profile = $scheduleService->resolveOrCreateProfileForUser($user);
        unset($this->vendorProfile);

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
            unset($this->calendarData, $this->dateConflictInfo);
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
        unset($this->calendarData, $this->dateConflictInfo);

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

        unset($this->calendarData, $this->dateConflictInfo);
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
            unset($this->calendarData, $this->dateConflictInfo);
            $this->notify('Data '.CarbonImmutable::parse($targetDate)->format('d/m/Y').' desbloqueada na sua agenda.');
        }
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
     * @return Collection<int, WeddingVendor>
     */
    #[Computed]
    public function scheduleEntries(): Collection
    {
        $profile = $this->vendorProfile;

        if ($profile === null) {
            return collect();
        }

        return app(VendorScheduleService::class)->listEntries(
            $profile,
            $this->periodFilter,
            $this->statusFilter,
            $this->search,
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

    /**
     * @return array{blockedDateConflict: ?VendorBlockedDate, sameDayWeddingsCount: int}
     */
    #[Computed]
    public function dateConflictInfo(): array
    {
        $profile = $this->vendorProfile;

        if ($profile === null || ! $this->showScheduleModal || blank($this->event_date)) {
            return [
                'blockedDateConflict' => null,
                'sameDayWeddingsCount' => 0,
            ];
        }

        return app(VendorScheduleService::class)->dateConflictInfo(
            $profile,
            $this->event_date,
            $this->editingEntryId,
        );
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
            'blockTypeLabels' => VendorBlockedDate::blockTypeLabels(),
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

    private function resetScheduleForm(): void
    {
        $this->editingEntryId = null;
        $this->couple_names = '';
        $this->event_date = null;
        $this->event_city = null;
        $this->event_venue = null;
        $this->contact_name = null;
        $this->contact_phone = null;
        $this->contact_email = null;
        $this->contracted_amount = '0.00';
        $this->paid_amount = '0.00';
        $this->status = WeddingVendor::STATUS_CONTRACTED;
        $this->notes = null;
        $this->resetValidation();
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

    private function notify(string $message): void
    {
        $this->statusMessage = $message;
        $this->dispatch('toast', message: $message);
    }
}
