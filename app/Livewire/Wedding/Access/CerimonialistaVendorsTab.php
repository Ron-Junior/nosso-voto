<?php

namespace App\Livewire\Wedding\Access;

use App\Models\Wedding;
use App\Models\WeddingVendor;
use App\Services\InviteTokenAccessResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class CerimonialistaVendorsTab extends Component
{
    #[Locked]
    public string $token = '';

    public string $categoryFilter = 'all';

    public string $statusFilter = 'all';

    public string $search = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->authorizeCerimonialistaAccess();
    }

    #[On('wedding-vendor-saved')]
    public function handleVendorSaved(): void
    {
        unset($this->vendors);
    }

    #[Computed]
    public function accessVendor(): WeddingVendor
    {
        $vendor = app(InviteTokenAccessResolver::class)->resolve($this->token);
        abort_unless($vendor->isCerimonialista(), 403);

        return $vendor;
    }

    #[Computed]
    public function wedding(): Wedding
    {
        return $this->accessVendor->wedding;
    }

    /**
     * Load the wedding's vendors matching the active search, category, and status filters.
     *
     * @return Collection<int, WeddingVendor>
     */
    #[Computed]
    public function vendors(): Collection
    {
        $query = $this->wedding->vendors()->orderBy('category')->orderBy('vendor_name');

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

    public function updatedCategoryFilter(): void
    {
        unset($this->vendors);
    }

    public function updatedStatusFilter(): void
    {
        unset($this->vendors);
    }

    public function updatedSearch(): void
    {
        unset($this->vendors);
    }

    public function updateVendorStatus(int $vendorId, string $status): void
    {
        $accessVendor = $this->authorizeCerimonialistaAccess();

        abort_unless(in_array($status, WeddingVendor::STATUSES, true), 422);

        $vendor = $accessVendor->wedding->vendors()->findOrFail($vendorId);
        $vendor->update(['status' => $status]);
        if ($vendor->id === $accessVendor->id) {
            unset($this->accessVendor, $this->wedding);
        }

        unset($this->vendors);
        $this->dispatch('access-vendors-updated');
        $this->dispatch('toast', message: "Status de {$vendor->vendor_name} atualizado para {$vendor->statusLabel()}.");
    }

    public function render(): View
    {
        return view('livewire.wedding.access.cerimonialista-vendors-tab', [
            'categoryLabels' => WeddingVendor::categoryLabels(),
            'statusLabels' => WeddingVendor::statusLabels(),
        ]);
    }

    private function authorizeCerimonialistaAccess(): WeddingVendor
    {
        return $this->accessVendor;
    }
}
