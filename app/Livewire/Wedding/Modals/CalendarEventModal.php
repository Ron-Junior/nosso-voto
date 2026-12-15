<?php

namespace App\Livewire\Wedding\Modals;

use App\Models\Wedding;
use App\Models\WeddingEvent;
use App\Models\WeddingVendor;
use App\Services\InviteTokenAccessResolver;
use App\Services\WeddingCalendarService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CalendarEventModal extends Component
{
    #[Locked]
    public ?int $eventId = null;

    #[Locked]
    public ?string $inviteToken = null;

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

    public function mount(?int $eventId = null, ?string $defaultDate = null, ?string $inviteToken = null): void
    {
        $this->inviteToken = filled($inviteToken) ? $inviteToken : null;
        $wedding = $this->wedding;

        if ($eventId !== null) {
            $event = $wedding->events()->findOrFail($eventId);
            $this->eventId = $event->id;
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
        } else {
            $this->event_date = filled($defaultDate) ? $defaultDate : now()->toDateString();
        }
    }

    #[Computed]
    public function wedding(): Wedding
    {
        if ($this->inviteToken !== null) {
            $accessVendor = app(InviteTokenAccessResolver::class)->resolve($this->inviteToken);
            abort_unless($accessVendor->isCerimonialista(), 403);

            return $accessVendor->wedding;
        }

        $user = Auth::user();
        abort_unless($user !== null && ($user->isCouple() || $user->isAdmin()), 403);

        return $user->resolveOrCreateWedding();
    }

    /**
     * @return Collection<int, WeddingVendor>
     */
    #[Computed]
    public function vendors(): Collection
    {
        return $this->wedding->vendors()->orderBy('vendor_name')->get();
    }

    public function save(WeddingCalendarService $calendarService): void
    {
        $wedding = $this->wedding;
        $isCerimonialista = $this->inviteToken !== null;

        $this->start_time = $calendarService->normalizeTime($this->start_time);
        $this->end_time = $calendarService->normalizeTime($this->end_time);
        $this->wedding_vendor_id = filled($this->wedding_vendor_id) ? (int) $this->wedding_vendor_id : null;

        $validated = $this->validate(
            $calendarService->validationRules($wedding, $this->start_time),
            $calendarService->validationMessages(),
        );

        $editing = $this->eventId !== null
            ? $wedding->events()->findOrFail($this->eventId)
            : null;

        $saved = $calendarService->saveEvent(
            $wedding,
            $validated,
            $isCerimonialista ? WeddingEvent::SIDE_CERIMONIALISTA : WeddingEvent::SIDE_COUPLE,
            $editing,
        );

        $this->dispatch('calendar-event-saved', date: $saved->event_date->format('Y-m-d'));

        if ($isCerimonialista) {
            $this->dispatch('access-calendar-updated');
            $message = $editing !== null
                ? 'Compromisso atualizado no calendário do casal.'
                : 'Compromisso adicionado ao calendário do casal.';
        } else {
            $message = $editing !== null
                ? 'Compromisso atualizado com sucesso.'
                : 'Compromisso adicionado ao calendário.';
        }

        $this->dispatch('toast', message: $message);
        $this->dispatch('close-modal');
    }

    public function render(): View
    {
        return view('livewire.wedding.modals.calendar-event-modal', [
            'eventTypeLabels' => WeddingEvent::eventTypeLabels(),
            'eventStatusLabels' => WeddingEvent::statusLabels(),
            'assignedToLabels' => WeddingEvent::assignedToLabels($this->wedding),
        ]);
    }
}

