<?php

namespace App\Livewire\Vendor\Modals;

use App\Models\User;
use App\Models\VendorBlockedDate;
use App\Models\VendorProfile;
use App\Services\VendorScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class BlockDatesModal extends Component
{
    #[Locked]
    public ?int $blockId = null;

    public string $block_start_date = '';

    public ?string $block_end_date = null;

    public string $block_type = VendorBlockedDate::TYPE_INDISPONIVEL;

    public ?string $block_reason = null;

    public ?string $block_notes = null;

    public function mount(?int $blockId = null, ?string $presetDate = null): void
    {
        $this->authorizeVendorAccess();

        if ($blockId !== null) {
            $profile = $this->vendorProfile;
            abort_if($profile === null, 404);

            $block = $profile->blockedDates()->findOrFail($blockId);

            $this->blockId = $block->id;
            $this->block_start_date = $block->blocked_date->format('Y-m-d');
            $this->block_end_date = $block->blocked_date->format('Y-m-d');
            $this->block_type = $block->block_type;
            $this->block_reason = $block->reason;
            $this->block_notes = $block->notes;

            return;
        }

        $date = filled($presetDate) ? $presetDate : now()->toDateString();
        $this->block_start_date = $date;
        $this->block_end_date = $date;
    }

    #[Computed]
    public function vendorProfile(): ?VendorProfile
    {
        return $this->authorizeVendorAccess()->vendorProfile()->first();
    }

    public function save(VendorScheduleService $scheduleService): void
    {
        $user = $this->authorizeVendorAccess();
        $profile = $scheduleService->resolveOrCreateProfileForUser($user);
        unset($this->vendorProfile);

        if ($this->blockId !== null) {
            $block = $profile->blockedDates()->findOrFail($this->blockId);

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

            $this->dispatch('vendor-schedule-updated', focusDate: $targetDate);
            $this->dispatch('toast', message: 'Bloqueio de disponibilidade atualizado com sucesso.');
            $this->dispatch('close-modal');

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

        $message = $totalDays === 1
            ? 'Data '.$start->format('d/m/Y').' bloqueada na sua agenda.'
            : "{$totalDays} dias bloqueados na sua agenda ({$start->format('d/m/Y')} a {$end->format('d/m/Y')}).";

        $this->dispatch('vendor-schedule-updated', focusDate: $start->toDateString());
        $this->dispatch('toast', message: $message);
        $this->dispatch('close-modal');
    }

    public function render(): View
    {
        return view('livewire.vendor.modals.block-dates-modal', [
            'blockTypeLabels' => VendorBlockedDate::blockTypeLabels(),
        ]);
    }

    private function authorizeVendorAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isVendor() || $user->isAdmin()), 403);

        return $user;
    }
}

