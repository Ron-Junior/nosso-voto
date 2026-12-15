<?php

namespace App\Livewire\Wedding\Modals;

use App\Models\User;
use App\Models\Wedding;
use App\Services\WeddingChecklistService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ChecklistPaymentModal extends Component
{
    #[Locked]
    public int $itemId;

    #[Locked]
    public string $vendorName = '';

    public string $contractedAmount = '0.00';

    public string $paidAmount = '0.00';

    public function mount(int $itemId): void
    {
        $wedding = $this->wedding;
        $item = $wedding->checklistItems()->with('vendor')->findOrFail($itemId);
        $vendor = $item->vendor;

        abort_if($vendor === null, 404);

        $this->itemId = $item->id;
        $this->vendorName = $vendor->vendor_name;
        $this->contractedAmount = number_format((float) $vendor->contracted_amount, 2, '.', '');
        $this->paidAmount = number_format((float) $vendor->paid_amount, 2, '.', '');
    }

    #[Computed]
    public function wedding(): Wedding
    {
        return $this->authorizeCoupleAccess()->resolveOrCreateWedding();
    }

    public function save(): void
    {
        $wedding = $this->wedding;

        $validated = $this->validate([
            'contractedAmount' => ['required', 'numeric', 'min:0'],
            'paidAmount' => ['required', 'numeric', 'min:0'],
        ], [
            'contractedAmount.required' => 'Informe o valor fechado do contrato.',
            'contractedAmount.numeric' => 'O valor fechado deve ser numérico.',
            'contractedAmount.min' => 'O valor fechado não pode ser negativo.',
            'paidAmount.required' => 'Informe o valor já pago.',
            'paidAmount.numeric' => 'O valor pago deve ser numérico.',
            'paidAmount.min' => 'O valor pago não pode ser negativo.',
        ]);

        $item = $wedding->checklistItems()->findOrFail($this->itemId);

        $vendor = app(WeddingChecklistService::class)->recordVendorPayment(
            $item,
            (float) $validated['paidAmount'],
            (float) $validated['contractedAmount'],
        );

        $this->dispatch('checklist-updated');
        $this->dispatch('toast', message: "Pagamento de {$vendor->vendor_name} atualizado ({$vendor->statusLabel()}).");
        $this->dispatch('close-modal');
    }

    public function render(): View
    {
        return view('livewire.wedding.modals.checklist-payment-modal');
    }

    private function authorizeCoupleAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isCouple() || $user->isAdmin()), 403);

        return $user;
    }
}

