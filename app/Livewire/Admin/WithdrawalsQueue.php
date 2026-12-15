<?php

namespace App\Livewire\Admin;

use App\Models\WalletWithdrawal;
use App\Services\GiftWalletService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

class WithdrawalsQueue extends Component
{
    use WithPagination;

    public function approveWalletWithdrawal(int $withdrawalId, GiftWalletService $giftWalletService): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        $withdrawal = WalletWithdrawal::query()->with('wedding')->findOrFail($withdrawalId);
        $approved = $giftWalletService->approveWithdrawal($withdrawal);
        unset($this->walletWithdrawals);

        $coupleName = $approved->wedding?->coupleTitle() ?? 'Casal';
        $amountFormatted = number_format((float) $approved->amount, 2, ',', '.');

        $this->dispatch('toast', message: "Saque de R$ {$amountFormatted} para {$coupleName} marcado como pago via Pix.");
    }

    #[Computed]
    public function walletWithdrawals(): LengthAwarePaginator
    {
        return WalletWithdrawal::query()
            ->with('wedding')
            ->orderByRaw("CASE status WHEN 'requested' THEN 1 ELSE 2 END")
            ->latest('requested_at')
            ->latest('id')
            ->paginate(10, ['*'], 'withdrawalsPage');
    }

    public function render(): View
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        return view('livewire.admin.withdrawals-queue', [
            'walletWithdrawals' => $this->walletWithdrawals,
        ]);
    }
}
