<?php

namespace App\Livewire\Gifts;

use App\Exceptions\GiftQuotaExhaustedException;
use App\Models\GiftItem;
use App\Models\GiftPurchase;
use App\Models\Wedding;
use App\Services\GiftWalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::public')]
#[Title('Lista de Presentes — Nosso Voto')]
class PublicWeddingGifts extends Component
{
    public string $slug = '';

    public string $categoryFilter = 'all';

    public bool $showCheckoutModal = false;

    public string $checkoutStep = 'form';

    public ?int $selectedGiftId = null;

    public ?int $activePurchaseId = null;

    public string $guest_name = '';

    public ?string $guest_email = null;

    public ?string $guest_message = null;

    public string $payment_method = GiftPurchase::METHOD_PIX;

    public string $pixCopyPaste = '';

    public string $statusMessage = '';

    private ?Wedding $cachedWedding = null;

    public function mount(string $slug): void
    {
        $this->slug = $slug;
        $this->resolveWedding();
    }

    public function selectCategory(string $category): void
    {
        $this->statusMessage = '';
        $this->categoryFilter = $category === 'all' || in_array($category, GiftItem::CATEGORIES, true)
            ? $category
            : 'all';
    }

    public function openCheckout(int $giftItemId): void
    {
        $wedding = $this->resolveWedding();
        $item = $wedding->giftItems()
            ->active()
            ->findOrFail($giftItemId);

        if ($item->isSoldOut()) {
            $this->notify('Este presente já teve todas as suas cotas escolhidas por outros convidados.');

            return;
        }

        $this->selectedGiftId = $item->id;
        $this->activePurchaseId = null;
        $this->checkoutStep = 'form';
        $this->guest_name = '';
        $this->guest_email = null;
        $this->guest_message = null;
        $this->payment_method = GiftPurchase::METHOD_PIX;
        $this->pixCopyPaste = '';
        $this->statusMessage = '';
        $this->resetValidation();
        $this->showCheckoutModal = true;
    }

    public function closeCheckout(): void
    {
        $this->showCheckoutModal = false;
        $this->checkoutStep = 'form';
        $this->selectedGiftId = null;
        $this->activePurchaseId = null;
        $this->pixCopyPaste = '';
        $this->resetValidation();
    }

    public function startCheckout(GiftWalletService $giftWalletService): void
    {
        $wedding = $this->resolveWedding();

        abort_if($this->selectedGiftId === null, 404);

        $item = $wedding->giftItems()
            ->active()
            ->findOrFail($this->selectedGiftId);

        $validated = $this->validate([
            'guest_name' => ['required', 'string', 'max:120'],
            'guest_email' => ['nullable', 'email', 'max:255'],
            'guest_message' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['required', Rule::in(GiftPurchase::PAYMENT_METHODS)],
        ], [
            'guest_name.required' => 'Informe seu nome para os noivos saberem quem enviou o presente.',
            'guest_email.email' => 'Informe um e-mail válido.',
            'payment_method.in' => 'Escolha uma forma de pagamento válida.',
        ]);

        try {
            $purchase = $giftWalletService->createPendingPurchase($wedding, $item, [
                'guest_name' => $validated['guest_name'],
                'guest_email' => $validated['guest_email'],
                'guest_message' => $validated['guest_message'],
                'payment_method' => $validated['payment_method'],
            ]);
        } catch (GiftQuotaExhaustedException|InvalidArgumentException $exception) {
            $this->addError('checkout', $exception->getMessage());

            return;
        }

        $this->activePurchaseId = $purchase->id;
        $this->pixCopyPaste = $purchase->payment_method === GiftPurchase::METHOD_PIX
            ? $giftWalletService->generatePixPayload($purchase)
            : '';
        $this->checkoutStep = 'payment';
    }

    public function confirmSimulatedPayment(GiftWalletService $giftWalletService): void
    {
        abort_unless(config('services.payments.driver') === 'simulated', 403);
        abort_if($this->activePurchaseId === null, 404);

        $wedding = $this->resolveWedding();
        $purchase = $wedding->giftPurchases()->findOrFail($this->activePurchaseId);

        try {
            $giftWalletService->confirmPurchase($purchase);
        } catch (GiftQuotaExhaustedException $exception) {
            $this->addError('checkout', $exception->getMessage());

            return;
        }

        $this->checkoutStep = 'confirmed';
        $this->notify('Presente confirmado com sucesso! Os noivos receberam sua mensagem.');
    }

    public function notifyPixCopied(): void
    {
        $this->notify('Código Pix copiado para a área de transferência.');
    }

    public function render(): View
    {
        $wedding = $this->resolveWedding();

        $allActiveItems = $wedding->giftItems()
            ->active()
            ->orderByRaw('CASE WHEN quota_sold >= quota_total THEN 1 ELSE 0 END')
            ->orderBy('base_price')
            ->orderBy('id')
            ->get();

        $availableCategories = $allActiveItems
            ->pluck('category')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $giftItems = $this->categoryFilter === 'all'
            ? $allActiveItems
            : $allActiveItems->where('category', $this->categoryFilter)->values();

        $selectedGift = $this->selectedGiftId !== null
            ? ($allActiveItems->firstWhere('id', $this->selectedGiftId) ?? $wedding->giftItems()->find($this->selectedGiftId))
            : null;

        $activePurchase = $this->activePurchaseId !== null
            ? $wedding->giftPurchases()->find($this->activePurchaseId)
            : null;

        return view('livewire.gifts.public-wedding-gifts', [
            'wedding' => $wedding,
            'giftItems' => $giftItems,
            'availableCategories' => $availableCategories,
            'categoryLabels' => GiftItem::categoryLabels(),
            'selectedGift' => $selectedGift,
            'activePurchase' => $activePurchase,
            'daysUntilWedding' => $wedding->daysUntilWedding(),
            'isSimulatedGateway' => config('services.payments.driver') === 'simulated',
        ]);
    }

    private function resolveWedding(): Wedding
    {
        if ($this->cachedWedding !== null) {
            return $this->cachedWedding;
        }

        return $this->cachedWedding = Wedding::query()
            ->where('slug', $this->slug)
            ->firstOrFail();
    }

    private function notify(string $message): void
    {
        $this->statusMessage = $message;
        $this->dispatch('toast', message: $message);
    }
}
