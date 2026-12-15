<section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
    <div class="space-y-1">
        <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
            Saques Pix da Carteira de Presentes
        </h2>
        <p class="text-sm text-[#6E625F]">
            Acompanhe solicitações de resgate dos noivos e marque como pagas após a liquidação via Pix.
        </p>
    </div>

    @if ($walletWithdrawals->isEmpty())
        <p class="text-sm text-[#6E625F]">
            Nenhuma solicitação de saque Pix registrada até o momento.
        </p>
    @else
        <div class="space-y-3">
            @foreach ($walletWithdrawals as $withdrawal)
                <article wire:key="admin-withdrawal-{{ $withdrawal->id }}"
                         class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="space-y-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center rounded-lg px-2.5 py-0.5 text-xs font-semibold {{ $withdrawal->isApprovedPaid() ? 'bg-[#EBF3F0] text-[#5A8F7B]' : 'bg-[#F9EBE6] text-[#C25E38]' }}">
                                {{ $withdrawal->statusLabel() }}
                            </span>
                            <span class="text-xs text-[#6E625F]">
                                {{ $withdrawal->requested_at?->format('d/m/Y H:i') }}
                            </span>
                        </div>
                        <p class="font-serif text-base font-semibold text-[#2C2523]">
                            {{ $withdrawal->wedding?->coupleTitle() ?? 'Casamento' }}
                        </p>
                        <p class="text-xs text-[#6E625F]">
                            {{ $withdrawal->pixKeyTypeLabel() }}: <strong class="text-[#2C2523]">{{ $withdrawal->pix_key }}</strong>
                        </p>
                    </div>

                    <div class="flex items-center gap-3 shrink-0">
                        <span class="text-base font-bold tabular-nums text-[#2C2523]">
                            R$ {{ number_format((float) $withdrawal->amount, 2, ',', '.') }}
                        </span>

                        @if (! $withdrawal->isApprovedPaid())
                            <button type="button"
                                    wire:click="approveWalletWithdrawal({{ $withdrawal->id }})"
                                    class="inline-flex items-center justify-center rounded-xl bg-[#5A8F7B] px-4 py-2 min-h-[44px] text-xs font-semibold text-white hover:bg-[#4b7a68] transition-colors cursor-pointer">
                                Marcar como Pago
                            </button>
                        @endif
                    </div>
                </article>
            @endforeach

            @if ($walletWithdrawals->hasPages())
                <div class="pt-2">
                    {{ $walletWithdrawals->links() }}
                </div>
            @endif
        </div>
    @endif
</section>

