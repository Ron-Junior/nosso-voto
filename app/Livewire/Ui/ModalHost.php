<?php

namespace App\Livewire\Ui;

use App\Livewire\Admin\Modals\VendorFeeExemptionModal;
use App\Livewire\Gifts\Modals\GiftItemModal;
use App\Livewire\Vendor\Modals\BlockDatesModal;
use App\Livewire\Vendor\Modals\ScheduleEntryModal;
use App\Livewire\Vendor\Modals\VendorVerificationCheckoutModal;
use App\Livewire\Wedding\Modals\CalendarEventModal;
use App\Livewire\Wedding\Modals\ChecklistItemModal;
use App\Livewire\Wedding\Modals\ChecklistPaymentModal;
use App\Livewire\Wedding\Modals\InspirationFormModal;
use App\Livewire\Wedding\Modals\VendorFormModal;
use App\Livewire\Wedding\Modals\WeddingSettingsModal;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class ModalHost extends Component
{
    /**
     * Strict allowlist mapping modal aliases to Livewire component classes.
     *
     * @var array<string, class-string<Component>>
     */
    public const ALLOWED_MODALS = [
        'admin.vendor-fee-exemption' => VendorFeeExemptionModal::class,
        'gifts.item-form' => GiftItemModal::class,
        'vendor.block-dates' => BlockDatesModal::class,
        'vendor.schedule-entry' => ScheduleEntryModal::class,
        'vendor.verification-checkout' => VendorVerificationCheckoutModal::class,
        'wedding.calendar-event' => CalendarEventModal::class,
        'wedding.checklist-item' => ChecklistItemModal::class,
        'wedding.checklist-payment' => ChecklistPaymentModal::class,
        'wedding.inspiration-form' => InspirationFormModal::class,
        'wedding.vendor-form' => VendorFormModal::class,
        'wedding.settings' => WeddingSettingsModal::class,
    ];

    public ?string $activeModal = null;

    public string $title = '';

    public ?string $subtitle = null;

    public string $maxWidth = '2xl';

    /**
     * @var array<string, mixed>
     */
    public array $params = [];

    public int $instanceId = 0;

    /**
     * @param  array<string, mixed>  $params
     */
    #[On('open-modal')]
    public function open(
        string $modal,
        string $title = '',
        array $params = [],
        string $maxWidth = '2xl',
        ?string $subtitle = null,
    ): void {
        abort_unless(array_key_exists($modal, static::ALLOWED_MODALS), 404);

        $this->activeModal = $modal;
        $this->title = $title;
        $this->subtitle = $subtitle;
        $this->maxWidth = in_array($maxWidth, ['md', 'lg', 'xl', '2xl', '3xl'], true) ? $maxWidth : '2xl';
        $this->params = $params;
        $this->instanceId++;
        unset($this->modalClass);
    }

    #[On('close-modal')]
    public function close(): void
    {
        $this->activeModal = null;
        $this->title = '';
        $this->subtitle = null;
        $this->maxWidth = '2xl';
        $this->params = [];
        unset($this->modalClass);
    }

    #[Computed]
    public function modalClass(): ?string
    {
        if ($this->activeModal === null) {
            return null;
        }

        return static::ALLOWED_MODALS[$this->activeModal] ?? null;
    }

    public function render(): View
    {
        return view('livewire.ui.modal-host');
    }
}
