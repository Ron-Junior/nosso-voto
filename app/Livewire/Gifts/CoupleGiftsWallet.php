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
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Lista de Presentes & Carteira Pix — Nosso Voto')]
class CoupleGiftsWallet extends Component
{
    use WithPagination;

    public bool $feeAcknowledgedCheckbox = false;

    public string $pix_key_type = Wedding::PIX_KEY_CPF;

    public string $pix_key = '';

    public string $withdrawal_amount = '';

    public function mount(): void
    {
        $this->authorizeCoupleAccess();
        $wedding = $this->wedding;

        $this->feeAcknowledgedCheckbox = $wedding->hasAcknowledgedGiftFee();
        $this->pix_key_type = filled($wedding->pix_key_type) ? $wedding->pix_key_type : Wedding::PIX_KEY_CPF;
        $this->pix_key = (string) ($wedding->pix_key ?? '');
    }

    #[On('gifts-updated')]
    public function refreshGiftItems(): void
    {
        $this->resetPage('giftsPage');
        unset($this->wedding, $this->giftItems);
        $this->feeAcknowledgedCheckbox = $this->wedding->hasAcknowledgedGiftFee();
        $this->renderIsland('gift-items');
    }

    public function updatedPaginators(int $page, string $pageName): void
    {
        match ($pageName) {
            'giftsPage' => $this->renderIsland('gift-items'),
            'withdrawalsPage' => $this->renderIsland('wallet-withdrawals'),
            'purchasesPage' => $this->renderIsland('paid-purchases'),
            default => null,
        };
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
        $this->dispatch('toast', message: 'Ciência da taxa automática confirmada. Você já pode gerenciar seus presentes!');
    }

    public function toggleGiftItemActive(int $giftItemId): void
    {
        $wedding = $this->requireWedding();
        $item = $wedding->giftItems()->findOrFail($giftItemId);

        $item->update(['is_active' => ! $item->is_active]);
        unset($this->giftItems);
        $this->renderIsland('gift-items');

        $this->dispatch(
            'toast',
            message: $item->is_active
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
            $this->dispatch('toast', message: 'Este presente já recebeu pagamentos e não pode ser excluído. Você pode pausá-lo se desejar.');

            return;
        }

        $item->delete();

        unset($this->giftItems);
        $this->renderIsland('gift-items');
        $this->dispatch('toast', message: 'Presente removido da lista.');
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
        $this->dispatch('toast', message: 'Chave Pix salva com sucesso.');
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

        $this->resetPage('withdrawalsPage');
        unset($this->wedding, $this->withdrawals, $this->pendingWithdrawalsAmount);
        $this->renderIsland('wallet-kpis');
        $this->renderIsland('wallet-withdrawals');
        $this->withdrawal_amount = '';
        $this->resetErrorBag('withdrawal_amount');

        $formattedAmount = number_format((float) $withdrawal->amount, 2, ',', '.');
        $this->dispatch('toast', message: "Solicitação de saque de R$ {$formattedAmount} registrada com sucesso.");
    }

    public function notifyPublicLinkCopied(): void
    {
        $this->authorizeCoupleAccess();
        $this->dispatch('toast', message: 'Link da sua lista de presentes copiado para a área de transferência.');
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

    #[Computed]
    public function giftItems(): LengthAwarePaginator
    {
        return $this->wedding
            ->giftItems()
            ->orderByDesc('is_active')
            ->latest('id')
            ->paginate(10, ['*'], 'giftsPage');
    }

    #[Computed]
    public function paidPurchases(): LengthAwarePaginator
    {
        return $this->wedding
            ->giftPurchases()
            ->with('giftItem')
            ->paid()
            ->latest('paid_at')
            ->latest('id')
            ->paginate(10, ['*'], 'purchasesPage');
    }

    #[Computed]
    public function paidPurchasesCount(): int
    {
        return $this->wedding
            ->giftPurchases()
            ->paid()
            ->count();
    }

    #[Computed]
    public function withdrawals(): LengthAwarePaginator
    {
        return $this->wedding
            ->walletWithdrawals()
            ->latest('requested_at')
            ->latest('id')
            ->paginate(10, ['*'], 'withdrawalsPage');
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
}
