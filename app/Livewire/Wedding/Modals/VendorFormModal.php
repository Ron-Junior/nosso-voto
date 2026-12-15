<?php

namespace App\Livewire\Wedding\Modals;

use App\Models\Wedding;
use App\Models\WeddingVendor;
use App\Services\InviteTokenAccessResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class VendorFormModal extends Component
{
    #[Locked]
    public ?int $vendorId = null;

    #[Locked]
    public ?string $inviteToken = null;

    public string $vendor_name = '';

    public string $category = 'espaco';

    public ?string $contact_name = null;

    public ?string $contact_phone = null;

    public ?string $contact_email = null;

    public string $estimated_amount = '0.00';

    public string $contracted_amount = '0.00';

    public string $paid_amount = '0.00';

    public string $status = WeddingVendor::STATUS_QUOTING;

    public ?string $notes = null;

    public function mount(?int $vendorId = null, ?string $inviteToken = null): void
    {
        $this->inviteToken = filled($inviteToken) ? $inviteToken : null;
        $wedding = $this->wedding;

        if ($this->inviteToken !== null) {
            $this->category = 'buffet';
        }

        if ($vendorId !== null) {
            $vendor = $wedding->vendors()->findOrFail($vendorId);
            $this->vendorId = $vendor->id;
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

        $wedding = $user->wedding()->first();
        abort_if($wedding === null, 404);

        return $wedding;
    }

    public function save(): void
    {
        $wedding = $this->wedding;
        $isCerimonialista = $this->inviteToken !== null;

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

        $payload = [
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

        if ($this->vendorId !== null) {
            $vendor = $wedding->vendors()->findOrFail($this->vendorId);
            $vendor->update($payload);
            $message = $isCerimonialista
                ? "Fornecedor {$vendor->vendor_name} atualizado com sucesso."
                : 'Fornecedor atualizado com sucesso.';
        } else {
            $vendor = $wedding->vendors()->create([
                ...$payload,
                'vendor_profile_id' => null,
                'created_by_side' => WeddingVendor::SIDE_COUPLE,
            ]);
            $message = $isCerimonialista
                ? "Fornecedor {$vendor->vendor_name} adicionado ao casamento com sucesso."
                : 'Fornecedor cadastrado com sucesso.';
        }

        $this->dispatch('wedding-vendor-saved');

        if ($isCerimonialista) {
            $this->dispatch('access-vendors-updated');
        }

        $this->dispatch('toast', message: $message);
        $this->dispatch('close-modal');
    }

    public function render(): View
    {
        return view('livewire.wedding.modals.vendor-form-modal', [
            'categoryLabels' => WeddingVendor::categoryLabels(),
            'statusLabels' => WeddingVendor::statusLabels(),
            'isCerimonialista' => $this->inviteToken !== null,
        ]);
    }
}

