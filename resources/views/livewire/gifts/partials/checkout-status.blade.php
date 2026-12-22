@if ($checkoutStep === 'in_process' && $activePurchase !== null)
    <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-6 text-center space-y-4">
        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#F9EBE6] text-[#C25E38]">
            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z" />
            </svg>
        </span>

        <div class="space-y-1.5">
            <h3 class="font-serif text-xl font-semibold text-[#2C2523]">
                Pagamento em análise pela operadora
            </h3>
            <p class="text-sm text-[#6E625F] leading-relaxed">
                Obrigado, <strong class="text-[#2C2523]">{{ $activePurchase->guest_name }}</strong>! Seu pagamento para <strong class="text-[#2C2523]">{{ $selectedGift->title }}</strong> está em processamento. Assim que a operadora aprovar, o presente será confirmado automaticamente para {{ $wedding->coupleTitle() }}.
            </p>
        </div>

        @if ($isSimulatedGateway)
            <button type="button"
                    wire:click="confirmSimulatedPayment"
                    class="w-full inline-flex items-center justify-center rounded-xl bg-[#5A8F7B] px-5 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-[#4b7a68] transition-colors cursor-pointer">
                Simular confirmação de pagamento
            </button>
        @endif

        <button type="button"
                wire:click="closeCheckout"
                class="w-full inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-5 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] cursor-pointer">
            Voltar para a Lista
        </button>
    </div>
@elseif ($checkoutStep === 'failed')
    <div class="rounded-2xl border border-red-200 bg-red-50/70 p-6 text-center space-y-4">
        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-red-100 text-red-700">
            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
            </svg>
        </span>

        <div class="space-y-1.5">
            <h3 class="font-serif text-xl font-semibold text-[#2C2523]">
                Não foi possível aprovar o cartão
            </h3>
            <p class="text-sm text-[#6E625F] leading-relaxed">
                {{ $failureMessage !== '' ? $failureMessage : 'A operadora não autorizou esta cobrança. Você pode tentar com outro cartão ou finalizar pelo Pix.' }}
            </p>
        </div>

        <div class="flex flex-col gap-2.5 pt-1">
            <button type="button"
                    wire:click="retryCardPayment"
                    class="w-full inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                Tentar novamente no Cartão
            </button>

            <button type="button"
                    wire:click="switchToPix"
                    class="w-full inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#FFFFFF] px-5 py-3 min-h-[48px] text-sm font-semibold text-[#C25E38] hover:bg-[#F9EBE6] transition-colors cursor-pointer">
                Pagar com Pix Instantâneo
            </button>
        </div>
    </div>
@elseif ($checkoutStep === 'confirmed' && $activePurchase !== null)
    <div class="rounded-2xl border border-[#5A8F7B]/30 bg-[#EBF3F0]/60 p-6 text-center space-y-4">
        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#5A8F7B] text-white">
            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
            </svg>
        </span>

        <h3 class="font-serif text-xl font-semibold text-[#2C2523]">
            Muito obrigado pelo carinho, {{ $activePurchase->guest_name }}!
        </h3>

        <p class="text-sm text-[#6E625F] leading-relaxed">
            Seu presente <strong class="text-[#2C2523]">{{ $selectedGift->title }}</strong> no valor de
            <strong class="tabular-nums text-[#2C2523]">R$ {{ number_format((float) $activePurchase->gross_amount, 2, ',', '.') }}</strong>
            foi confirmado e sua mensagem já está com {{ $wedding->coupleTitle() }}.
        </p>

        @if ($activePurchase->payment_method === 'credit_card')
            <div class="rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] p-3.5 text-xs text-[#6E625F] space-y-1 text-left">
                <div class="flex items-center justify-between tabular-nums">
                    <span>Pagamento no cartão</span>
                    <strong class="text-[#2C2523]">
                        @if ((int) $activePurchase->installments > 1)
                            {{ $activePurchase->installments }}x de R$ {{ number_format((float) $activePurchase->installment_amount, 2, ',', '.') }}
                            (total R$ {{ number_format((float) $activePurchase->buyer_total_amount, 2, ',', '.') }})
                        @else
                            1x de R$ {{ number_format((float) $activePurchase->gross_amount, 2, ',', '.') }} sem juros
                        @endif
                    </strong>
                </div>
                @if (filled($activePurchase->card_last_four))
                    <div class="flex items-center justify-between">
                        <span>Cartão utilizado</span>
                        <strong class="uppercase text-[#2C2523]">
                            {{ $activePurchase->card_brand ?? 'Cartão' }} •••• {{ $activePurchase->card_last_four }}
                        </strong>
                    </div>
                @endif
            </div>
        @endif

        <button type="button"
                wire:click="closeCheckout"
                class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-6 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
            Voltar para a Lista
        </button>
    </div>
@endif

