<?php

namespace App\Livewire\Gifts;

use App\Exceptions\InsufficientWalletBalanceException;
use App\Models\GiftItem;
use App\Models\GiftPurchase;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\WalletWithdrawal;
use App\Models\Wedding;
use App\Services\GiftWalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Lista de Presentes & Carteira Pix — Nosso Voto')]
class CoupleGiftsWallet extends Component
{
    public bool $feeAcknowledgedCheckbox = false;

    public bool $showGiftModal = false;

    public ?int $editingGiftId = null;

    public string $title = '';

    public string $category = GiftItem::CATEGORY_LUA_DE_MEL;

    public ?string $description = null;

    public ?string $image_url = null;

    public string $base_price = '200.00';

    public int $quota_total = 1;

    public bool $is_active = true;

    public string $pix_key_type = Wedding::PIX_KEY_CPF;

    public string $pix_key = '';

    public string $withdrawal_amount = '';

    public string $statusMessage = '';

    public function mount(): void
    {
        $this->authorizeCoupleAccess();
        $wedding = $this->wedding;

        $this->feeAcknowledgedCheckbox = $wedding->hasAcknowledgedGiftFee();
        $this->pix_key_type = filled($wedding->pix_key_type) ? $wedding->pix_key_type : Wedding::PIX_KEY_CPF;
        $this->pix_key = (string) ($wedding->pix_key ?? '');
    }

    public function acknowledgeGiftFee(): void
    {
        $wedding = $this->requireWedding();

        if (! $this->feeAcknowledgedCheckbox) {
            $this->addError(
                'feeAcknowledgedCheckbox',
                'Marque a confirmação de ciência sobre o desconto automático da taxa para continuar.',
            );

            return;
        }

        if (! $wedding->hasAcknowledgedGiftFee()) {
            $wedding->forceFill([
                'gift_fee_mode' => Wedding::GIFT_FEE_MODE_ABSORB,
                'gift_fee_acknowledged_at' => now(),
            ])->save();

            unset($this->wedding);
        }

        $this->resetErrorBag('feeAcknowledgedCheckbox');
        $this->notify('Ciência da taxa automática confirmada. Você já pode gerenciar seus presentes!');
    }

    public function openNewGiftModal(): void
    {
        $wedding = $this->requireWedding();
        $this->statusMessage = '';
        $this->resetGiftForm();
        $this->feeAcknowledgedCheckbox = $wedding->hasAcknowledgedGiftFee();
        $this->showGiftModal = true;
    }

    public function editGiftItem(int $giftItemId): void
    {
        $wedding = $this->requireWedding();
        $this->statusMessage = '';
        $item = $wedding->giftItems()->findOrFail($giftItemId);

        $this->editingGiftId = $item->id;
        $this->title = $item->title;
        $this->category = filled($item->category) ? $item->category : GiftItem::CATEGORY_OUTROS;
        $this->description = $item->description;
        $this->image_url = $item->image_url;
        $this->base_price = number_format((float) $item->base_price, 2, '.', '');
        $this->quota_total = (int) $item->quota_total;
        $this->is_active = (bool) $item->is_active;

        $this->resetValidation();
        $this->showGiftModal = true;
    }

    public function closeGiftModal(): void
    {
        $this->statusMessage = '';
        $this->showGiftModal = false;
        $this->resetGiftForm();
    }

    public function saveGiftItem(): void
    {
        $wedding = $this->requireWedding();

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

        if ($this->editingGiftId !== null) {
            $item = $wedding->giftItems()->findOrFail($this->editingGiftId);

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

        $this->showGiftModal = false;
        $this->resetGiftForm();
        unset($this->giftItems);
        $this->renderIsland('gift-items');
        $this->notify($message);
    }

    public function toggleGiftItemActive(int $giftItemId): void
    {
        $wedding = $this->requireWedding();
        $item = $wedding->giftItems()->findOrFail($giftItemId);

        $item->update(['is_active' => ! $item->is_active]);
        unset($this->giftItems);
        $this->renderIsland('gift-items');

        $this->notify(
            $item->is_active
                ? "Presente \"{$item->title}\" ativado na lista pública."
                : "Presente \"{$item->title}\" pausado na lista pública.",
        );
    }

    public function deleteGiftItem(int $giftItemId): void
    {
        $wedding = $this->requireWedding();
        $item = $wedding->giftItems()->findOrFail($giftItemId);

        $hasConfirmedPurchases = (int) $item->quota_sold > 0
            || $item->purchases()->where('status', GiftPurchase::STATUS_PAID)->exists();

        if ($hasConfirmedPurchases) {
            $this->notify('Este presente já recebeu pagamentos e não pode ser excluído. Você pode pausá-lo se desejar.');

            return;
        }

        $item->delete();

        if ($this->editingGiftId === $giftItemId) {
            $this->showGiftModal = false;
            $this->resetGiftForm();
        }

        unset($this->giftItems);
        $this->renderIsland('gift-items');
        $this->notify('Presente removido da lista.');
    }

    public function savePixSettings(): void
    {
        $wedding = $this->requireWedding();

        $this->pix_key = trim($this->pix_key);

        $validated = $this->validate([
            'pix_key_type' => ['required', Rule::in(Wedding::PIX_KEY_TYPES)],
            'pix_key' => ['required', 'string', 'max:191'],
        ], [
            'pix_key_type.in' => 'Selecione um tipo de Chave Pix válido.',
            'pix_key.required' => 'Informe sua Chave Pix para receber os resgates.',
        ]);

        if (! $this->isValidPixKeyFormat($validated['pix_key_type'], $validated['pix_key'])) {
            $this->addError('pix_key', $this->pixValidationMessage($validated['pix_key_type']));

            return;
        }

        $wedding->update([
            'pix_key_type' => $validated['pix_key_type'],
            'pix_key' => $validated['pix_key'],
        ]);

        unset($this->wedding);
        $this->notify('Chave Pix salva com sucesso.');
    }

    public function fillMaxWithdrawal(): void
    {
        $wedding = $this->requireWedding();
        $this->withdrawal_amount = number_format((float) $wedding->wallet_balance_available, 2, '.', '');
        $this->resetErrorBag('withdrawal_amount');
    }

    public function requestWithdrawal(GiftWalletService $giftWalletService): void
    {
        $wedding = $this->requireWedding();

        $validated = $this->validate([
            'withdrawal_amount' => ['required', 'numeric', 'gt:0'],
        ], [
            'withdrawal_amount.required' => 'Informe o valor do saque desejado.',
            'withdrawal_amount.numeric' => 'Informe um valor numérico válido.',
            'withdrawal_amount.gt' => 'O valor do saque deve ser maior que zero.',
        ]);

        try {
            $withdrawal = $giftWalletService->requestWithdrawal($wedding, (float) $validated['withdrawal_amount']);
        } catch (InsufficientWalletBalanceException|InvalidArgumentException $exception) {
            $this->addError('withdrawal_amount', $exception->getMessage());

            return;
        }

        unset($this->wedding, $this->withdrawals, $this->pendingWithdrawalsAmount);
        $this->renderIsland('wallet-kpis');
        $this->renderIsland('wallet-withdrawals');
        $this->withdrawal_amount = '';
        $this->resetErrorBag('withdrawal_amount');

        $formattedAmount = number_format((float) $withdrawal->amount, 2, ',', '.');
        $this->notify("Solicitação de saque de R$ {$formattedAmount} registrada com sucesso.");
    }

    public function notifyPublicLinkCopied(): void
    {
        $this->authorizeCoupleAccess();
        $this->notify('Link da sua lista de presentes copiado para a área de transferência.');
    }

    public function render(): View
    {
        $wedding = $this->requireWedding();

        return view('livewire.gifts.couple-gifts-wallet', [
            'wedding' => $wedding,
            'feePercent' => $this->feePercent,
            'categoryLabels' => GiftItem::categoryLabels(),
            'pixKeyTypeLabels' => Wedding::pixKeyTypeLabels(),
            'publicGiftsUrl' => $wedding->publicGiftsUrl(),
        ]);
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

    /**
     * @return Collection<int, GiftItem>
     */
    #[Computed]
    public function giftItems(): Collection
    {
        return $this->wedding
            ->giftItems()
            ->orderByDesc('is_active')
            ->latest('id')
            ->get();
    }

    /**
     * @return Collection<int, GiftPurchase>
     */
    #[Computed]
    public function paidPurchases(): Collection
    {
        return $this->wedding
            ->giftPurchases()
            ->with('giftItem')
            ->paid()
            ->latest('paid_at')
            ->latest('id')
            ->get();
    }

    #[Computed]
    public function paidPurchasesCount(): int
    {
        return $this->wedding
            ->giftPurchases()
            ->paid()
            ->count();
    }

    /**
     * @return Collection<int, WalletWithdrawal>
     */
    #[Computed]
    public function withdrawals(): Collection
    {
        return $this->wedding
            ->walletWithdrawals()
            ->latest('requested_at')
            ->latest('id')
            ->get();
    }

    #[Computed]
    public function pendingWithdrawalsAmount(): float
    {
        return round((float) $this->wedding
            ->walletWithdrawals()
            ->where('status', WalletWithdrawal::STATUS_REQUESTED)
            ->sum('amount'), 2);
    }

    private function authorizeCoupleAccess(): User
    {
        $user = Auth::user();

        abort_unless($user !== null && ($user->isCouple() || $user->isAdmin()), 403);

        return $user;
    }

    private function requireWedding(): Wedding
    {
        return $this->wedding;
    }

    private function resetGiftForm(): void
    {
        $this->editingGiftId = null;
        $this->title = '';
        $this->category = GiftItem::CATEGORY_LUA_DE_MEL;
        $this->description = null;
        $this->image_url = null;
        $this->base_price = '200.00';
        $this->quota_total = 1;
        $this->is_active = true;
        $this->resetValidation();
    }

    private function isValidPixKeyFormat(string $type, string $value): bool
    {
        return match ($type) {
            Wedding::PIX_KEY_EMAIL => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            Wedding::PIX_KEY_CPF => in_array(strlen(preg_replace('/\D/', '', $value) ?? ''), [11, 14], true),
            Wedding::PIX_KEY_PHONE => strlen(preg_replace('/\D/', '', $value) ?? '') >= 10
                && strlen(preg_replace('/\D/', '', $value) ?? '') <= 13,
            Wedding::PIX_KEY_RANDOM => strlen($value) >= 16,
            default => false,
        };
    }

    private function pixValidationMessage(string $type): string
    {
        return match ($type) {
            Wedding::PIX_KEY_EMAIL => 'Informe um endereço de e-mail válido como Chave Pix.',
            Wedding::PIX_KEY_CPF => 'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos) válido.',
            Wedding::PIX_KEY_PHONE => 'Informe um número de celular válido com DDD.',
            Wedding::PIX_KEY_RANDOM => 'Informe uma chave aleatória válida (mínimo de 16 caracteres).',
            default => 'Chave Pix inválida.',
        };
    }

    private function notify(string $message): void
    {
        $this->statusMessage = $message;
        $this->dispatch('toast', message: $message);
    }
}
