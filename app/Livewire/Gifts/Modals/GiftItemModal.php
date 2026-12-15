<?php

namespace App\Livewire\Gifts\Modals;

use App\Models\GiftItem;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\Wedding;
use App\Services\GiftWalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class GiftItemModal extends Component
{
    #[Locked]
    public ?int $giftId = null;

    public bool $feeAcknowledgedCheckbox = false;

    public string $title = '';

    public string $category = GiftItem::CATEGORY_LUA_DE_MEL;

    public ?string $description = null;

    public ?string $image_url = null;

    public string $base_price = '200.00';

    public int $quota_total = 1;

    public bool $is_active = true;

    public function mount(?int $giftId = null): void
    {
        $wedding = $this->wedding;
        $this->feeAcknowledgedCheckbox = $wedding->hasAcknowledgedGiftFee();

        if ($giftId !== null) {
            $item = $wedding->giftItems()->findOrFail($giftId);

            $this->giftId = $item->id;
            $this->title = $item->title;
            $this->category = filled($item->category) ? $item->category : GiftItem::CATEGORY_OUTROS;
            $this->description = $item->description;
            $this->image_url = $item->image_url;
            $this->base_price = number_format((float) $item->base_price, 2, '.', '');
            $this->quota_total = (int) $item->quota_total;
            $this->is_active = (bool) $item->is_active;
        }
    }

    #[Computed]
    public function wedding(): Wedding
    {
        return $this->authorizeCoupleAccess()->resolveOrCreateWedding();
    }

    #[Computed]
    public function feePercent(): float
    {
        return round((float) PlatformSetting::current()->platform_gift_fee_percent, 2);
    }

    /**
     * @return array{gross_amount: float, fee_percent: float, platform_fee_amount: float, net_couple_amount: float, fee_mode: string}
     */
    #[Computed]
    public function previewBreakdown(): array
    {
        $previewBasePrice = is_numeric($this->base_price) ? max(0.0, (float) $this->base_price) : 0.0;

        return app(GiftWalletService::class)->calculateBreakdown($previewBasePrice, $this->feePercent);
    }

    public function save(): void
    {
        $wedding = $this->wedding;

        if (! $wedding->hasAcknowledgedGiftFee()) {
            if (! $this->feeAcknowledgedCheckbox) {
                $this->addError(
                    'feeAcknowledgedCheckbox',
                    'Confirme que está ciente da taxa automática da plataforma antes de cadastrar presentes.',
                );

                return;
            }

            $wedding->forceFill([
                'gift_fee_mode' => Wedding::GIFT_FEE_MODE_ABSORB,
                'gift_fee_acknowledged_at' => now(),
            ])->save();

            unset($this->wedding);
            $wedding = $this->wedding;
        }

        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(GiftItem::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:1500'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'base_price' => ['required', 'numeric', 'min:10', 'max:100000'],
            'quota_total' => ['required', 'integer', 'min:1', 'max:500'],
            'is_active' => ['boolean'],
        ], [
            'title.required' => 'Informe o título do presente ou cota.',
            'category.in' => 'Selecione uma categoria válida.',
            'image_url.url' => 'Informe uma URL de imagem válida.',
            'base_price.required' => 'Informe o valor do presente.',
            'base_price.numeric' => 'O valor do presente deve ser numérico.',
            'base_price.min' => 'O valor mínimo do presente é de R$ 10,00.',
            'quota_total.required' => 'Informe a quantidade de cotas.',
            'quota_total.integer' => 'A quantidade de cotas deve ser um número inteiro.',
            'quota_total.min' => 'Informe pelo menos 1 cota.',
        ]);

        $payload = [
            'title' => trim($validated['title']),
            'category' => $validated['category'],
            'description' => filled($validated['description']) ? trim((string) $validated['description']) : null,
            'image_url' => filled($validated['image_url']) ? trim((string) $validated['image_url']) : null,
            'base_price' => round((float) $validated['base_price'], 2),
            'quota_total' => (int) $validated['quota_total'],
            'is_active' => (bool) $validated['is_active'],
        ];

        if ($this->giftId !== null) {
            $item = $wedding->giftItems()->findOrFail($this->giftId);

            if ($payload['quota_total'] < (int) $item->quota_sold) {
                $this->addError(
                    'quota_total',
                    "Este presente já possui {$item->quota_sold} cota(s) vendida(s); a quantidade total não pode ser menor.",
                );

                return;
            }

            $item->update($payload);
            $message = 'Presente atualizado com sucesso.';
        } else {
            $wedding->giftItems()->create([
                ...$payload,
                'quota_sold' => 0,
            ]);
            $message = 'Presente adicionado à sua lista com sucesso.';
        }

        $this->dispatch('gifts-updated');
        $this->dispatch('toast', message: $message);
        $this->dispatch('close-modal');
    }

    public function render(): View
    {
        return view('livewire.gifts.modals.gift-item-modal', [
            'wedding' => $this->wedding,
            'feePercent' => $this->feePercent,
            'categoryLabels' => GiftItem::categoryLabels(),
        ]);
    }

    private function authorizeCoupleAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isCouple() || $user->isAdmin()), 403);

        return $user;
    }
}

