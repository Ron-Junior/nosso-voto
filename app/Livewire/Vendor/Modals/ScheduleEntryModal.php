<?php

namespace App\Livewire\Vendor\Modals;

use App\Models\User;
use App\Models\VendorBlockedDate;
use App\Models\VendorProfile;
use App\Models\WeddingVendor;
use App\Services\VendorScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ScheduleEntryModal extends Component
{
    #[Locked]
    public ?int $entryId = null;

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

    public function mount(?int $entryId = null, ?string $presetDate = null): void
    {
        $this->authorizeVendorAccess();

        if ($entryId !== null) {
            $profile = $this->vendorProfile;
            abort_if($profile === null, 404);

            $entry = $profile->scheduleEntries()->with('wedding')->findOrFail($entryId);

            $this->entryId = $entry->id;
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

            return;
        }

        $this->event_date = filled($presetDate) ? $presetDate : null;
    }

    #[Computed]
    public function vendorProfile(): ?VendorProfile
    {
        return $this->authorizeVendorAccess()->vendorProfile()->first();
    }

    /**
     * @return array{blockedDateConflict: ?VendorBlockedDate, sameDayWeddingsCount: int}
     */
    #[Computed]
    public function dateConflictInfo(): array
    {
        $profile = $this->vendorProfile;

        if ($profile === null || blank($this->event_date)) {
            return [
                'blockedDateConflict' => null,
                'sameDayWeddingsCount' => 0,
            ];
        }

        return app(VendorScheduleService::class)->dateConflictInfo(
            $profile,
            $this->event_date,
            $this->entryId,
        );
    }

    public function unblockDate(string $date): void
    {
        $profile = $this->vendorProfile;
        abort_if($profile === null, 404);

        $targetDate = CarbonImmutable::parse($date)->toDateString();

        $deleted = $profile->blockedDates()
            ->whereDate('blocked_date', $targetDate)
            ->delete();

        if ($deleted > 0) {
            unset($this->dateConflictInfo);
            $this->dispatch('vendor-schedule-updated');
            $this->dispatch('toast', message: 'Data '.CarbonImmutable::parse($targetDate)->format('d/m/Y').' desbloqueada na sua agenda.');
        }
    }

    public function save(VendorScheduleService $scheduleService): void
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

        if ($this->entryId !== null) {
            $entry = $profile->scheduleEntries()->findOrFail($this->entryId);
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

        $this->dispatch('vendor-schedule-updated');
        $this->dispatch('toast', message: $message);
        $this->dispatch('close-modal');
    }

    public function render(): View
    {
        return view('livewire.vendor.modals.schedule-entry-modal', [
            'statusLabels' => WeddingVendor::statusLabels(),
        ]);
    }

    private function authorizeVendorAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isVendor() || $user->isAdmin()), 403);

        return $user;
    }
}

