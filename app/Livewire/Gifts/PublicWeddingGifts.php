<?php

namespace App\Livewire\Gifts;

use App\Models\GiftItem;
use App\Models\Wedding;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::public')]
#[Title('Lista de Presentes — Nosso Voto')]
class PublicWeddingGifts extends Component
{
    #[Locked]
    public string $slug = '';

    public string $categoryFilter = 'all';

    public string $statusMessage = '';

    public function mount(string $slug): void
    {
        $this->slug = $slug;
        $this->wedding;
    }

    #[Computed]
    public function wedding(): Wedding
    {
        return Wedding::query()
            ->where('slug', $this->slug)
            ->firstOrFail();
    }

    /**
     * @return Collection<int, GiftItem>
     */
    #[Computed]
    public function allActiveItems(): Collection
    {
        return $this->wedding->giftItems()
            ->active()
            ->orderByRaw('CASE WHEN quota_sold >= quota_total THEN 1 ELSE 0 END')
            ->orderBy('base_price')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function availableCategories(): array
    {
        return $this->allActiveItems
            ->pluck('category')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return \Illuminate\Support\Collection<int, GiftItem>
     */
    #[Computed]
    public function giftItems(): \Illuminate\Support\Collection
    {
        return $this->categoryFilter === 'all'
            ? $this->allActiveItems
            : $this->allActiveItems->where('category', $this->categoryFilter)->values();
    }

    public function selectCategory(string $category): void
    {
        $this->statusMessage = '';
        $this->categoryFilter = $category === 'all' || in_array($category, GiftItem::CATEGORIES, true)
            ? $category
            : 'all';

        unset($this->giftItems);
    }

    public function openCheckout(int $giftItemId): void
    {
        $item = $this->wedding->giftItems()
            ->active()
            ->findOrFail($giftItemId);

        if ($item->isSoldOut()) {
            $message = 'Este presente já teve todas as suas cotas escolhidas por outros convidados.';
            $this->statusMessage = $message;
            $this->dispatch('toast', message: $message);

            return;
        }

        $this->statusMessage = '';
        $this->dispatch('open-gift-checkout', giftItemId: $item->id);
    }

    #[On('gift-purchased')]
    public function refreshCatalog(): void
    {
        unset($this->allActiveItems, $this->availableCategories, $this->giftItems);
    }

    public function render(): View
    {
        $wedding = $this->wedding;

        return view('livewire.gifts.public-wedding-gifts', [
            'wedding' => $wedding,
            'categoryLabels' => GiftItem::categoryLabels(),
            'daysUntilWedding' => $wedding->daysUntilWedding(),
        ]);
    }
}
