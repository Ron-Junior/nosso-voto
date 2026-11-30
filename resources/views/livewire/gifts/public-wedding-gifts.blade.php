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
            <div class="w-full sm:max-w-lg max-h-[90vh] overflow-y-auto rounded-t-3xl sm:rounded-3xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-xl space-y-5">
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
                            class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl text-[#6E625F] hover:bg-[#FBF9F7] hover:text-[#2C2523] cursor-pointer">
                        ✕
                    </button>
                </div>

                @error('checkout')
                    <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                        {{ $message }}
                    </div>
                @enderror

                @if ($checkoutStep === 'form')
                    <form wire:submit="startCheckout" class="space-y-4">
                        <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 flex items-center justify-between gap-3">
                            <span class="text-sm font-medium text-[#6E625F]">Valor total do presente</span>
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
                                Seu E-mail (opcional)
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
                @elseif ($checkoutStep === 'payment' && $activePurchase !== null)
                    <div class="space-y-4">
                        <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-2">
                            <div class="flex items-center justify-between text-sm">
                                <span class="text-[#6E625F]">Convidado</span>
                                <span class="font-semibold text-[#2C2523]">{{ $activePurchase->guest_name }}</span>
                            </div>
                            <div class="flex items-center justify-between text-sm">
                                <span class="text-[#6E625F]">Forma escolhida</span>
                                <span class="font-semibold text-[#2C2523]">{{ $activePurchase->paymentMethodLabel() }}</span>
                            </div>
                            <div class="pt-2 border-t border-[#EAE0DA] flex items-center justify-between">
                                <span class="text-sm font-semibold text-[#2C2523]">Total a pagar</span>
                                <span class="text-xl font-bold tabular-nums text-[#2C2523]">
                                    R$ {{ number_format((float) $activePurchase->gross_amount, 2, ',', '.') }}
                                </span>
                            </div>
                        </div>

                        @if ($activePurchase->payment_method === 'pix')
                            <div class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 space-y-3">
                                <p class="text-sm font-semibold text-[#2C2523]">
                                    Pix Copia e Cola
                                </p>
                                <p class="text-xs text-[#6E625F]">
                                    Copie o código abaixo e finalize no aplicativo do seu banco pelo valor exato de <strong class="tabular-nums">R$ {{ number_format((float) $activePurchase->gross_amount, 2, ',', '.') }}</strong>.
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
                        @else
                            <div class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 space-y-2">
                                <p class="text-sm font-semibold text-[#2C2523]">
                                    Pagamento no Cartão de Crédito
                                </p>
                                <p class="text-xs text-[#6E625F]">
                                    Cobrança no valor total de <strong class="tabular-nums">R$ {{ number_format((float) $activePurchase->gross_amount, 2, ',', '.') }}</strong>. Assim que a operadora confirmar, o presente é enviado aos noivos.
                                </p>
                            </div>
                        @endif

                        @if ($isSimulatedGateway)
                            <div class="rounded-2xl border border-[#5A8F7B]/30 bg-[#EBF3F0]/60 p-4 space-y-3">
                                <p class="text-xs font-medium text-[#2C2523]">
                                    Ambiente de demonstração ativo: confirme abaixo para simular a aprovação instantânea do pagamento.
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
                @elseif ($checkoutStep === 'confirmed' && $activePurchase !== null)
                    <div class="rounded-2xl border border-[#5A8F7B]/30 bg-[#EBF3F0]/60 p-6 text-center space-y-3">
                        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#5A8F7B] text-white">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                            </svg>
                        </span>

                        <h3 class="font-serif text-xl font-semibold text-[#2C2523]">
                            Muito obrigado pelo carinho, {{ $activePurchase->guest_name }}!
                        </h3>

                        <p class="text-sm text-[#6E625F]">
                            Seu presente <strong class="text-[#2C2523]">{{ $selectedGift->title }}</strong> no valor de
                            <strong class="tabular-nums text-[#2C2523]">R$ {{ number_format((float) $activePurchase->gross_amount, 2, ',', '.') }}</strong>
                            foi confirmado e sua mensagem já está com {{ $wedding->coupleTitle() }}.
                        </p>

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
