<div class="space-y-8"
     x-data="{
         copyPixCode(code) {
             if (navigator.clipboard && navigator.clipboard.writeText) {
                 navigator.clipboard.writeText(code);
             }
             $wire.notifyPixCopied();
         }
     }"
     @keydown.escape.window="if ($wire.showCheckoutModal) { $wire.closeCheckout(); }">
    <x-toast :message="$statusMessage" />

    {{-- Couple Celebration Header --}}
    <header class="rounded-3xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 sm:p-10 shadow-sm text-center space-y-4">
        <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-3.5 py-1 text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
            Lista de Presentes
        </span>

        <h1 class="font-serif text-3xl sm:text-4xl lg:text-5xl font-semibold text-[#2C2523]">
            {{ $wedding->coupleTitle() }}
        </h1>

        <div class="flex flex-wrap items-center justify-center gap-2.5 text-sm text-[#6E625F]">
            @if ($wedding->wedding_date !== null)
                <span>{{ $wedding->wedding_date->format('d/m/Y') }}</span>
                <span>•</span>
            @endif

            <span>{{ $wedding->city }} - {{ $wedding->state }}</span>

            @if (filled($wedding->venue_name))
                <span>•</span>
                <span>{{ $wedding->venue_name }}</span>
            @endif

            @if ($daysUntilWedding !== null && $daysUntilWedding >= 0)
                <span class="inline-flex items-center rounded-xl bg-[#EBF3F0] px-3 py-1 text-xs font-semibold text-[#5A8F7B]">
                    @if ($daysUntilWedding === 0)
                        É hoje! Grande Dia
                    @elseif ($daysUntilWedding === 1)
                        Falta 1 dia
                    @else
                        Faltam {{ $daysUntilWedding }} dias
                    @endif
                </span>
            @endif
        </div>

        <p class="max-w-2xl mx-auto text-sm sm:text-base text-[#6E625F] leading-relaxed">
            Sua presença e carinho tornam nosso grande dia ainda mais especial. Caso deseje nos presentear, escolha abaixo uma cota ou experiência e deixe sua mensagem para guardarmos com amor.
        </p>
    </header>

    {{-- Category Filter Pills --}}
    @if (count($availableCategories) > 1)
        <div class="flex flex-wrap items-center justify-center gap-2">
            <button type="button"
                    wire:click="selectCategory('all')"
                    class="inline-flex items-center justify-center rounded-xl px-4 py-2 min-h-[44px] text-sm font-medium transition-colors cursor-pointer {{ $categoryFilter === 'all' ? 'bg-[#C25E38] text-white font-semibold' : 'border border-[#EAE0DA] bg-[#FFFFFF] text-[#6E625F] hover:border-[#C25E38] hover:text-[#2C2523]' }}">
                Todos os Presentes
            </button>

            @foreach ($availableCategories as $catKey)
                <button type="button"
                        wire:click="selectCategory('{{ $catKey }}')"
                        class="inline-flex items-center justify-center rounded-xl px-4 py-2 min-h-[44px] text-sm font-medium transition-colors cursor-pointer {{ $categoryFilter === $catKey ? 'bg-[#C25E38] text-white font-semibold' : 'border border-[#EAE0DA] bg-[#FFFFFF] text-[#6E625F] hover:border-[#C25E38] hover:text-[#2C2523]' }}">
                    {{ $categoryLabels[$catKey] ?? 'Outros Presentes' }}
                </button>
            @endforeach
        </div>
    @endif

    {{-- Gifts Grid --}}
    @if ($giftItems->isEmpty())
        <section class="rounded-3xl border border-[#EAE0DA] bg-[#FFFFFF] p-10 text-center space-y-2 shadow-sm">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                Lista em preparação
            </h2>
            <p class="text-sm text-[#6E625F]">
                Os noivos estão finalizando os presentes desta lista. Volte em breve!
            </p>
        </section>
    @else
        <section class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($giftItems as $item)
                @php
                    $soldOut = $item->isSoldOut();
                    $remaining = $item->remainingQuotas();
                @endphp
                <article wire:key="public-gift-{{ $item->id }}"
                         class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] overflow-hidden shadow-sm flex flex-col justify-between">
                    <div>
                        @if (filled($item->image_url))
                            <div class="aspect-[16/10] w-full bg-[#FBF9F7] overflow-hidden border-b border-[#EAE0DA]">
                                <img src="{{ $item->image_url }}"
                                     alt="{{ $item->title }}"
                                     class="h-full w-full object-cover">
                            </div>
                        @else
                            <div class="aspect-[16/10] w-full bg-gradient-to-br from-[#F9EBE6] via-[#FBF9F7] to-[#EBF3F0] border-b border-[#EAE0DA] flex items-center justify-center p-6">
                                <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-[#FFFFFF] text-[#C25E38] shadow-sm">
                                    <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 11.25v8.25a1.5 1.5 0 0 1-1.5 1.5H5.25a1.5 1.5 0 0 1-1.5-1.5v-8.25M12 4.875A2.625 2.625 0 1 0 9.375 7.5H12m0-2.625V7.5m0-2.625A2.625 2.625 0 1 1 14.625 7.5H12m0 0V21m-8.625-9.75h18c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125h-18c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                                    </svg>
                                </div>
                            </div>
                        @endif

                        <div class="p-5 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="inline-flex items-center rounded-lg bg-[#FBF9F7] border border-[#EAE0DA] px-2.5 py-0.5 text-[11px] font-semibold text-[#6E625F]">
                                    {{ $categoryLabels[$item->category] ?? 'Outros Presentes' }}
                                </span>

                                @if ($soldOut)
                                    <span class="inline-flex items-center rounded-lg bg-[#EAE0DA]/70 px-2.5 py-0.5 text-[11px] font-semibold text-[#6E625F]">
                                        Esgotado
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-lg bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B] tabular-nums">
                                        {{ $remaining }} {{ $remaining === 1 ? 'cota disponível' : 'cotas disponíveis' }}
                                    </span>
                                @endif
                            </div>

                            <h2 class="font-serif text-lg font-semibold text-[#2C2523]">
                                {{ $item->title }}
                            </h2>

                            @if (filled($item->description))
                                <p class="text-sm text-[#6E625F] leading-relaxed">
                                    {{ $item->description }}
                                </p>
                            @endif
                        </div>
                    </div>

                    <div class="px-5 pb-5 pt-3 border-t border-[#EAE0DA] flex items-center justify-between gap-3">
                        <div>
                            <p class="text-[11px] font-medium uppercase tracking-wider text-[#6E625F]">
                                Valor do presente
                            </p>
                            <p class="text-xl font-bold tabular-nums text-[#2C2523]">
                                R$ {{ number_format((float) $item->base_price, 2, ',', '.') }}
                            </p>
                        </div>

                        @if ($soldOut)
                            <button type="button"
                                    disabled
                                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#6E625F] cursor-not-allowed">
                                Presente Esgotado
                            </button>
                        @else
                            <button type="button"
                                    wire:click="openCheckout({{ $item->id }})"
                                    class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                                Presentear
                            </button>
                        @endif
                    </div>
                </article>
            @endforeach
        </section>
    @endif

    {{-- Guest Checkout Modal --}}
    @if ($showCheckoutModal && $selectedGift !== null)
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-[#2C2523]/50 p-0 sm:p-4"
             role="dialog"
             aria-modal="true">
            <div class="w-full sm:max-w-lg max-h-[92vh] overflow-y-auto rounded-t-3xl sm:rounded-3xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-xl space-y-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                            {{ $wedding->coupleTitle() }}
                        </p>
                        <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                            {{ $selectedGift->title }}
                        </h2>
                    </div>

                    <button type="button"
                            wire:click="closeCheckout"
                            aria-label="Fechar janela de presente"
                            class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl text-[#6E625F] hover:bg-[#FBF9F7] hover:text-[#2C2523] cursor-pointer">
                        ✕
                    </button>
                </div>

                @error('checkout')
                    <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                        {{ $message }}
                    </div>
                @enderror

                @if ($checkoutStep === 'form')
                    <form wire:submit="startCheckout" class="space-y-4">
                        <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 flex items-center justify-between gap-3">
                            <span class="text-sm font-medium text-[#6E625F]">Valor do presente</span>
                            <span class="text-xl font-bold tabular-nums text-[#2C2523]">
                                R$ {{ number_format((float) $selectedGift->base_price, 2, ',', '.') }}
                            </span>
                        </div>

                        <div>
                            <label for="checkout_guest_name" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Seu Nome Completo
                            </label>
                            <input id="checkout_guest_name"
                                   type="text"
                                   wire:model="guest_name"
                                   placeholder="Ex.: Mariana & João"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('guest_name')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="checkout_guest_email" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Seu E-mail {{ $payment_method === 'credit_card' ? '(obrigatório para cartão)' : '(opcional)' }}
                            </label>
                            <input id="checkout_guest_email"
                                   type="email"
                                   wire:model="guest_email"
                                   placeholder="seu@email.com"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('guest_email')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="checkout_guest_message" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Mensagem aos Noivos (opcional)
                            </label>
                            <textarea id="checkout_guest_message"
                                      rows="3"
                                      wire:model="guest_message"
                                      placeholder="Deixe um recado carinhoso para o casal..."
                                      class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none"></textarea>
                            @error('guest_message')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="space-y-2">
                            <p class="block text-sm font-medium text-[#2C2523]">
                                Forma de Pagamento
                            </p>
                            <div class="grid grid-cols-2 gap-3">
                                <label class="flex items-center justify-center gap-2 rounded-xl border px-4 py-3 min-h-[48px] text-sm font-semibold cursor-pointer transition-colors {{ $payment_method === 'pix' ? 'border-[#C25E38] bg-[#F9EBE6] text-[#C25E38]' : 'border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523]' }}">
                                    <input type="radio"
                                           wire:model.live="payment_method"
                                           value="pix"
                                           class="sr-only">
                                    <span>Pix Instantâneo</span>
                                </label>

                                <label class="flex items-center justify-center gap-2 rounded-xl border px-4 py-3 min-h-[48px] text-sm font-semibold cursor-pointer transition-colors {{ $payment_method === 'credit_card' ? 'border-[#C25E38] bg-[#F9EBE6] text-[#C25E38]' : 'border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523]' }}">
                                    <input type="radio"
                                           wire:model.live="payment_method"
                                           value="credit_card"
                                           class="sr-only">
                                    <span>Cartão de Crédito</span>
                                </label>
                            </div>
                            @if ($payment_method === 'credit_card')
                                <p class="text-xs text-[#6E625F]">
                                    1x sem juros ou em até {{ $maxEligibleInstallments }}x no cartão.
                                </p>
                            @endif
                            @error('payment_method')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-2">
                            <button type="button"
                                    wire:click="closeCheckout"
                                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-5 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] cursor-pointer">
                                Cancelar
                            </button>
                            <button type="submit"
                                    wire:loading.attr="disabled"
                                    wire:target="startCheckout"
                                    class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-6 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60">
                                Continuar para Pagamento
                            </button>
                        </div>
                    </form>

                @elseif ($checkoutStep === 'payment' && $payment_method === 'pix' && $activePurchase !== null)
                    <div class="space-y-4">
                        <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-2">
                            <div class="flex items-center justify-between text-sm">
                                <span class="text-[#6E625F]">Convidado</span>
                                <span class="font-semibold text-[#2C2523]">{{ $activePurchase->guest_name }}</span>
                            </div>
                            <div class="flex items-center justify-between text-sm">
                                <span class="text-[#6E625F]">Forma escolhida</span>
                                <span class="font-semibold text-[#2C2523]">Pix Instantâneo</span>
                            </div>
                            <div class="pt-2 border-t border-[#EAE0DA] flex items-center justify-between">
                                <span class="text-sm font-semibold text-[#2C2523]">Total a pagar</span>
                                <span class="text-xl font-bold tabular-nums text-[#2C2523]">
                                    R$ {{ number_format((float) $activePurchase->gross_amount, 2, ',', '.') }}
                                </span>
                            </div>
                        </div>

                        <div class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 space-y-4">
                            <div class="flex flex-col items-center gap-3 text-center">
                                <p class="text-sm font-semibold text-[#2C2523]">
                                    Escaneie o QR Code ou copie o código Pix
                                </p>

                                @if (filled($pixQrCodeBase64))
                                    <div class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-3">
                                        <img src="data:image/png;base64,{{ $pixQrCodeBase64 }}"
                                             alt="QR Code Pix"
                                             class="h-44 w-44 object-contain">
                                    </div>
                                @else
                                    <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 flex flex-col items-center gap-2">
                                        <svg class="h-28 w-28 text-[#2C2523]" viewBox="0 0 100 100" fill="currentColor" aria-hidden="true">
                                            <rect x="6" y="6" width="28" height="28" rx="4" fill="none" stroke="currentColor" stroke-width="5" />
                                            <rect x="14" y="14" width="12" height="12" rx="2" fill="#C25E38" />
                                            <rect x="66" y="6" width="28" height="28" rx="4" fill="none" stroke="currentColor" stroke-width="5" />
                                            <rect x="74" y="14" width="12" height="12" rx="2" fill="#C25E38" />
                                            <rect x="6" y="66" width="28" height="28" rx="4" fill="none" stroke="currentColor" stroke-width="5" />
                                            <rect x="14" y="74" width="12" height="12" rx="2" fill="#C25E38" />
                                            <rect x="44" y="10" width="8" height="8" rx="1" />
                                            <rect x="44" y="26" width="12" height="8" rx="1" />
                                            <rect x="10" y="44" width="14" height="8" rx="1" />
                                            <rect x="34" y="44" width="12" height="12" rx="2" fill="#C25E38" />
                                            <rect x="54" y="44" width="10" height="8" rx="1" />
                                            <rect x="72" y="44" width="18" height="8" rx="1" />
                                            <rect x="46" y="64" width="10" height="10" rx="1" />
                                            <rect x="64" y="64" width="14" height="8" rx="1" />
                                            <rect x="82" y="72" width="10" height="20" rx="1" />
                                            <rect x="46" y="82" width="24" height="10" rx="1" />
                                        </svg>
                                        <span class="text-[11px] font-medium text-[#6E625F]">
                                            QR Code ilustrativo • Use o Copia e Cola abaixo
                                        </span>
                                    </div>
                                @endif
                            </div>

                            <p class="text-xs text-[#6E625F]">
                                Finalize no aplicativo do seu banco pelo valor exato de <strong class="tabular-nums text-[#2C2523]">R$ {{ number_format((float) $activePurchase->gross_amount, 2, ',', '.') }}</strong>.
                            </p>

                            <div class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-3 font-mono text-xs break-all text-[#2C2523]">
                                {{ $pixCopyPaste }}
                            </div>

                            <button type="button"
                                    @click="copyPixCode(@js($pixCopyPaste))"
                                    class="w-full inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer">
                                Copiar Código Pix
                            </button>
                        </div>

                        @if ($isSimulatedGateway)
                            <div class="rounded-2xl border border-[#5A8F7B]/30 bg-[#EBF3F0]/60 p-4 space-y-3">
                                <p class="text-xs font-medium text-[#2C2523]">
                                    Ambiente de demonstração ativo: confirme abaixo para simular a aprovação instantânea do Pix.
                                </p>
                                <button type="button"
                                        wire:click="confirmSimulatedPayment"
                                        wire:loading.attr="disabled"
                                        wire:target="confirmSimulatedPayment"
                                        class="w-full inline-flex items-center justify-center rounded-xl bg-[#5A8F7B] px-5 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-[#4b7a68] transition-colors cursor-pointer disabled:opacity-60">
                                    Confirmar Pagamento
                                </button>
                            </div>
                        @endif
                    </div>

                @elseif ($checkoutStep === 'payment' && $payment_method === 'credit_card')
                    <div class="space-y-4">
                        {{-- Summary Box (updates dynamically in simulated mode) --}}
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
                                @if ($selectedInstallmentOption->installments > 1)
                                    <div class="flex items-center justify-between text-sm">
                                        <span class="text-[#6E625F]">Parcelamento</span>
                                        <span class="font-semibold tabular-nums text-[#2C2523]">
                                            {{ $selectedInstallmentOption->installments }}x de R$ {{ number_format($selectedInstallmentOption->installmentAmount, 2, ',', '.') }}
                                        </span>
                                    </div>
                                    <div class="pt-2 border-t border-[#EAE0DA] flex items-center justify-between">
                                        <span class="text-sm font-semibold text-[#2C2523]">Total no cartão</span>
                                        <span class="text-xl font-bold tabular-nums text-[#2C2523]">
                                            R$ {{ number_format($selectedInstallmentOption->totalAmount, 2, ',', '.') }}
                                        </span>
                                    </div>
                                @else
                                    <div class="pt-2 border-t border-[#EAE0DA] flex items-center justify-between">
                                        <span class="text-sm font-semibold text-[#2C2523]">Total à vista (1x sem juros)</span>
                                        <span class="text-xl font-bold tabular-nums text-[#2C2523]">
                                            R$ {{ number_format((float) $selectedGift->base_price, 2, ',', '.') }}
                                        </span>
                                    </div>
                                @endif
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
                            {{-- Mercado Pago Card Payment Brick (PCI-DSS client-side tokenization) --}}
                            <div class="space-y-3"
                                 x-data="{
                                     brickMounted: false,
                                     brickError: '',
                                     publicKey: @js($mercadoPagoPublicKey),
                                     amount: {{ (float) $selectedGift->base_price }},
                                     maxInstallments: {{ (int) $maxEligibleInstallments }},
                                     async initBrick() {
                                         if (this.brickMounted) return;
                                         if (!this.publicKey) {
                                             this.brickError = 'Chave pública do Mercado Pago não configurada.';
                                             return;
                                         }
                                         try {
                                             if (!window.MercadoPago) {
                                                 await new Promise((resolve, reject) => {
                                                     const script = document.createElement('script');
                                                     script.src = 'https://sdk.mercadopago.com/js/v2';
                                                     script.async = true;
                                                     script.onload = resolve;
                                                     script.onerror = reject;
                                                     document.head.appendChild(script);
                                                 });
                                             }
                                             const mp = new window.MercadoPago(this.publicKey, { locale: 'pt-BR' });
                                             const bricksBuilder = mp.bricks();
                                             await bricksBuilder.create('cardPayment', 'mp-card-payment-brick', {
                                                 initialization: {
                                                     amount: this.amount,
                                                     payer: {
                                                         email: $wire.guest_email || '',
                                                     },
                                                 },
                                                 customization: {
                                                     visual: {
                                                         style: {
                                                             theme: 'default',
                                                             customVariables: {
                                                                 baseColor: '#C25E38',
                                                                 baseColorFirstVariant: '#A84D2B',
                                                                 formBackgroundColor: '#FBF9F7',
                                                                 textPrimaryColor: '#2C2523',
                                                                 textSecondaryColor: '#6E625F',
                                                                 outlinePrimaryColor: '#EAE0DA',
                                                             },
                                                         },
                                                     },
                                                     paymentMethods: {
                                                         maxInstallments: this.maxInstallments,
                                                     },
                                                 },
                                                 callbacks: {
                                                     onReady: () => {
                                                         this.brickMounted = true;
                                                     },
                                                     onSubmit: (cardFormData) => {
                                                         return $wire.submitCardPayment({
                                                             card_token: cardFormData.token,
                                                             installments: Number(cardFormData.installments || 1),
                                                             payment_method_id: cardFormData.payment_method_id || null,
                                                             issuer_id: cardFormData.issuer_id ? String(cardFormData.issuer_id) : null,
                                                             payer_email: cardFormData.payer?.email || $wire.guest_email,
                                                             payer_cpf: cardFormData.payer?.identification?.number || $wire.payer_cpf,
                                                             card_brand: cardFormData.payment_method_id || null,
                                                         });
                                                     },
                                                     onError: (error) => {
                                                         console.error('Mercado Pago Brick error', error);
                                                         this.brickError = 'Não foi possível carregar o formulário seguro do cartão.';
                                                     },
                                                 },
                                             });
                                         } catch (e) {
                                             this.brickError = 'Não foi possível inicializar o pagamento seguro no cartão.';
                                         }
                                     }
                                 }"
                                 x-init="initBrick()">
                                <template x-if="brickError">
                                    <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700" x-text="brickError"></div>
                                </template>

                                <div id="mp-card-payment-brick" wire:ignore class="min-h-[260px]"></div>
                            </div>
                        @else
                            {{-- Simulated PCI-Safe Client-Side Card Form (no wire:model on sensitive card fields) --}}
                            <div class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 space-y-4"
                                 x-data="{
                                     cardNumber: '',
                                     cardHolder: '',
                                     cardExpiry: '',
                                     cardCvv: '',
                                     localError: '',
                                     submitting: false,
                                     detectBrand(digits) {
                                         if (digits.startsWith('5')) return 'master';
                                         if (digits.startsWith('3')) return 'amex';
                                         if (digits.startsWith('6') || digits.startsWith('4011')) return 'elo';
                                         return 'visa';
                                     },
                                     async tokenizeAndSubmit() {
                                         this.localError = '';
                                         const digits = this.cardNumber.replace(/\D/g, '');
                                         if (digits.length < 13 || digits.length > 19) {
                                             this.localError = 'Informe um número de cartão válido para simulação.';
                                             return;
                                         }
                                         if (!this.cardExpiry.trim() || this.cardCvv.replace(/\D/g, '').length < 3) {
                                             this.localError = 'Informe a validade e o código de segurança do cartão.';
                                             return;
                                         }
                                         const brand = this.detectBrand(digits);
                                         const lastFour = digits.slice(-4);
                                         const ephemeralToken = 'tok_sim_' + Math.random().toString(36).slice(2, 14);
                                         // Clear sensitive fields in browser memory before calling Livewire
                                         this.cardNumber = '';
                                         this.cardCvv = '';
                                         this.cardExpiry = '';
                                         this.submitting = true;
                                         try {
                                             await $wire.submitCardPayment({
                                                 card_token: ephemeralToken,
                                                 installments: Number($wire.selected_installments || 1),
                                                 payment_method_id: brand,
                                                 card_brand: brand,
                                                 card_last_four: lastFour,
                                                 payer_email: $wire.guest_email,
                                                 payer_cpf: $wire.payer_cpf,
                                                 simulated_scenario: $wire.simulated_scenario || 'approved',
                                             });
                                         } finally {
                                             this.submitting = false;
                                         }
                                     }
                                 }">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-sm font-semibold text-[#2C2523]">
                                        Dados do Cartão (Simulação Segura)
                                    </p>
                                    <span class="inline-flex items-center rounded-lg bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B]">
                                        Tokenizado no navegador
                                    </span>
                                </div>

                                <div>
                                    <label for="card_installments_select" class="block text-xs font-medium text-[#2C2523] mb-1">
                                        Parcelamento
                                    </label>
                                    <select id="card_installments_select"
                                            wire:model.live="selected_installments"
                                            class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                        @foreach ($installmentOptions as $option)
                                            <option value="{{ $option->installments }}">
                                                {{ $option->label }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('selected_installments')
                                        <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="space-y-3">
                                    <div>
                                        <label for="sim_card_number" class="block text-xs font-medium text-[#2C2523] mb-1">
                                            Número do Cartão
                                        </label>
                                        <input id="sim_card_number"
                                               type="text"
                                               inputmode="numeric"
                                               autocomplete="cc-number"
                                               x-model="cardNumber"
                                               placeholder="4111 1111 1111 4242"
                                               class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                    </div>

                                    <div>
                                        <label for="sim_card_holder" class="block text-xs font-medium text-[#2C2523] mb-1">
                                            Nome impresso no cartão
                                        </label>
                                        <input id="sim_card_holder"
                                               type="text"
                                               autocomplete="cc-name"
                                               x-model="cardHolder"
                                               placeholder="COMO NO CARTAO"
                                               class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                    </div>

                                    <div class="grid grid-cols-2 gap-3">
                                        <div>
                                            <label for="sim_card_expiry" class="block text-xs font-medium text-[#2C2523] mb-1">
                                                Validade (MM/AA)
                                            </label>
                                            <input id="sim_card_expiry"
                                                   type="text"
                                                   inputmode="numeric"
                                                   autocomplete="cc-exp"
                                                   x-model="cardExpiry"
                                                   placeholder="12/30"
                                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                        </div>

                                        <div>
                                            <label for="sim_card_cvv" class="block text-xs font-medium text-[#2C2523] mb-1">
                                                CVV
                                            </label>
                                            <input id="sim_card_cvv"
                                                   type="password"
                                                   inputmode="numeric"
                                                   autocomplete="cc-csc"
                                                   maxlength="4"
                                                   x-model="cardCvv"
                                                   placeholder="123"
                                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                        </div>
                                    </div>

                                    <div class="rounded-xl border border-[#5A8F7B]/30 bg-[#EBF3F0]/50 p-3 space-y-1.5">
                                        <label for="simulated_scenario_select" class="block text-xs font-medium text-[#2C2523]">
                                            Cenário de Demonstração
                                        </label>
                                        <select id="simulated_scenario_select"
                                                wire:model="simulated_scenario"
                                                class="w-full rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2 min-h-[44px] text-xs font-medium text-[#2C2523] focus:border-[#C25E38] focus:outline-none">
                                            <option value="approved">Aprovar pagamento na hora</option>
                                            <option value="in_process">Deixar em análise (in_process)</option>
                                            <option value="rejected">Simular cartão recusado (rejected)</option>
                                        </select>
                                    </div>
                                </div>

                                <template x-if="localError">
                                    <p class="text-xs font-medium text-red-600" x-text="localError"></p>
                                </template>

                                <button type="button"
                                        @click="tokenizeAndSubmit()"
                                        :disabled="submitting"
                                        class="w-full inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60">
                                    <span x-show="!submitting">Finalizar Pagamento no Cartão</span>
                                    <span x-show="submitting">Processando...</span>
                                </button>
                            </div>
                        @endif

                        <button type="button"
                                wire:click="switchToPix"
                                class="w-full inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                            Prefiro pagar com Pix Instantâneo
                        </button>
                    </div>

                @elseif ($checkoutStep === 'in_process' && $activePurchase !== null)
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
                                Simular Aprovação via Webhook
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
            </div>
        </div>
    @endif
</div>
