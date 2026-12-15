<div x-data="{
         copyPixCode(code) {
             window.copyToClipboard(code, 'Código Pix copiado para a área de transferência.');
         }
     }">
    @if ($showCheckoutModal)
        @php
            $selectedGift = $this->selectedGift;
        @endphp
        @if ($selectedGift !== null)
            @php
                $wedding = $this->wedding;
                $activePurchase = $this->activePurchase;
                $needsInstallments = $checkoutStep === 'form' || ($checkoutStep === 'payment' && $payment_method === 'credit_card');
                $installmentOptions = $needsInstallments ? $this->installmentOptions : [];
                $maxEligibleInstallments = $needsInstallments ? $this->maxEligibleInstallments : 1;
                $selectedInstallmentOption = ($checkoutStep === 'payment' && $payment_method === 'credit_card') ? $this->selectedInstallmentOption : null;
                $pixCopyPaste = ($checkoutStep === 'payment' && $payment_method === 'pix') ? $this->pixCopyPaste : '';
                $pixQrCodeBase64 = ($checkoutStep === 'payment' && $payment_method === 'pix') ? $this->pixQrCodeBase64 : null;
            @endphp
            <x-ui.modal :title="$selectedGift->title"
                        :subtitle="$wedding->coupleTitle()"
                        max-width="lg"
                        close-action="closeCheckout"
                        class="rounded-t-3xl sm:rounded-3xl max-h-[92vh]">
                @error('checkout')
                    <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                        {{ $message }}
                    </div>
                @enderror

                @if ($checkoutStep === 'form')
                    @include('livewire.gifts.partials.checkout-form')
                @elseif ($checkoutStep === 'payment' && $payment_method === 'pix' && $activePurchase !== null)
                    @include('livewire.gifts.partials.checkout-pix')
                @elseif ($checkoutStep === 'payment' && $payment_method === 'credit_card')
                    @php
                        $installmentSummaryMap = collect($installmentOptions)->mapWithKeys(fn ($opt) => [
                            $opt->installments => [
                                'installments' => $opt->installments,
                                'installmentAmount' => number_format($opt->installmentAmount, 2, ',', '.'),
                                'totalAmount' => number_format($opt->totalAmount, 2, ',', '.'),
                            ],
                        ])->all();
                    @endphp
                    <div class="space-y-4"
                         x-data="{
                             selectedInstallments: $wire.entangle('selected_installments'),
                             installmentSummaryMap: @js($installmentSummaryMap),
                             currentInstallmentSummary() {
                                 return this.installmentSummaryMap[Number(this.selectedInstallments || 1)] || this.installmentSummaryMap[1] || null;
                             }
                         }">
                        {{-- Summary Box (updates dynamically in simulated mode via Alpine.js) --}}
                        <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-2">
                            <div class="flex items-center justify-between text-sm">
                                <span class="text-[#6E625F]">Convidado</span>
                                <span class="font-semibold text-[#2C2523]">{{ $guest_name }}</span>
                            </div>
                            <div class="flex items-center justify-between text-sm">
                                <span class="text-[#6E625F]">Valor do presente</span>
                                <span class="font-semibold tabular-nums text-[#2C2523]">
                                    R$ {{ number_format((float) $selectedGift->base_price, 2, ',', '.') }}
                                </span>
                            </div>

                            @if ($isSimulatedGateway && $selectedInstallmentOption !== null)
                                <template x-if="Number(selectedInstallments) > 1 && currentInstallmentSummary()">
                                    <div class="space-y-2">
                                        <div class="flex items-center justify-between text-sm">
                                            <span class="text-[#6E625F]">Parcelamento</span>
                                            <span class="font-semibold tabular-nums text-[#2C2523]"
                                                  x-text="`${currentInstallmentSummary().installments}x de R$ ${currentInstallmentSummary().installmentAmount}`">
                                                {{ $selectedInstallmentOption->installments }}x de R$ {{ number_format($selectedInstallmentOption->installmentAmount, 2, ',', '.') }}
                                            </span>
                                        </div>
                                        <div class="pt-2 border-t border-[#EAE0DA] flex items-center justify-between">
                                            <span class="text-sm font-semibold text-[#2C2523]">Total no cartão</span>
                                            <span class="text-xl font-bold tabular-nums text-[#2C2523]"
                                                  x-text="`R$ ${currentInstallmentSummary().totalAmount}`">
                                                R$ {{ number_format($selectedInstallmentOption->totalAmount, 2, ',', '.') }}
                                            </span>
                                        </div>
                                    </div>
                                </template>
                                <template x-if="Number(selectedInstallments) <= 1">
                                    <div class="pt-2 border-t border-[#EAE0DA] flex items-center justify-between">
                                        <span class="text-sm font-semibold text-[#2C2523]">Total à vista (1x sem juros)</span>
                                        <span class="text-xl font-bold tabular-nums text-[#2C2523]">
                                            R$ {{ number_format((float) $selectedGift->base_price, 2, ',', '.') }}
                                        </span>
                                    </div>
                                </template>
                            @endif
                        </div>

                        {{-- Payer Antifraud Identification --}}
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label for="card_payer_email" class="block text-xs font-medium text-[#2C2523] mb-1">
                                    E-mail do comprador
                                </label>
                                <input id="card_payer_email"
                                       type="email"
                                       wire:model="guest_email"
                                       placeholder="seu@email.com"
                                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                @error('guest_email')
                                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                @enderror
                                @error('payer_email')
                                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="card_payer_cpf" class="block text-xs font-medium text-[#2C2523] mb-1">
                                    CPF do pagador
                                </label>
                                <input id="card_payer_cpf"
                                       type="text"
                                       inputmode="numeric"
                                       wire:model="payer_cpf"
                                       placeholder="000.000.000-00"
                                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                @error('payer_cpf')
                                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        @error('card_token')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror

                        @if ($isMercadoPagoGateway)
                            @include('livewire.gifts.partials.checkout-card-mercadopago')
                        @else
                            @include('livewire.gifts.partials.checkout-card-simulated')
                        @endif

                        <button type="button"
                                wire:click="switchToPix"
                                class="w-full inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                            Prefiro pagar com Pix Instantâneo
                        </button>
                    </div>
                @else
                    @include('livewire.gifts.partials.checkout-status')
                @endif
            </x-ui.modal>
        @endif
    @endif
</div>
