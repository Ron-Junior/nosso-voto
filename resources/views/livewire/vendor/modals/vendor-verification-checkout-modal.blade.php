<div class="space-y-5"
     x-data="{
         activeTab: $wire.entangle('paymentMethod'),
         copyPixCode(code) {
             window.copyToClipboard(code, 'Código Pix copiado para a área de transferência.');
         }
     }">
    @if ($vendorProfile === null)
        <div class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 text-sm text-[#6E625F]">
            Configure seu perfil profissional antes de assinar o Perfil Verificado.
        </div>
    @elseif ($verifiedPortfolioExemption !== null)
        <div class="rounded-2xl border border-[#5A8F7B]/35 bg-[#EBF3F0]/60 p-5 space-y-2">
            <p class="text-xs font-semibold uppercase tracking-wider text-[#5A8F7B]">
                Isenção Ativa
            </p>
            <p class="font-serif text-lg font-semibold text-[#2C2523]">
                Isento de cobrança pelo administrador
            </p>
            <p class="text-sm text-[#2C2523] tabular-nums">
                Este perfil possui isenção ativa do Perfil Verificado
                ({{ $verifiedPortfolioExemption->isPermanent() ? 'Permanente' : 'válida até '.$verifiedPortfolioExemption->expires_at->format('d/m/Y') }}).
                Não é necessário gerar Pix ou pagamento no cartão.
            </p>
            <p class="text-xs text-[#6E625F]">
                Lembre-se de conectar sua conta do Instagram via OAuth na aba <strong>Verificado &amp; Portfólio</strong> para exibir o selo Verificado e a galeria na Vitrine.
            </p>
        </div>
        @error('checkout')
            <div role="alert" class="rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-3 text-xs font-medium text-[#C25E38]">
                {{ $message }}
            </div>
        @enderror
        @if ($failureMessage !== '')
            <div role="alert" class="rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-3 text-xs font-medium text-[#C25E38]">
                {{ $failureMessage }}
            </div>
        @endif
    @else
        {{-- Plan Summary --}}
        <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="space-y-0.5">
                    <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                        Perfil Verificado • 30 dias
                    </p>
                    <p class="font-serif text-lg font-semibold text-[#2C2523]">
                        {{ $vendorProfile->business_name }}
                    </p>
                </div>
                <div class="text-right">
                    <p class="text-xl font-bold tabular-nums text-[#2C2523]">
                        @if ($monthlyPrice <= 0)
                            R$ 0,00
                        @else
                            R$ {{ number_format($monthlyPrice, 2, ',', '.') }}
                        @endif
                    </p>
                    <p class="text-[11px] text-[#6E625F]">por 30 dias</p>
                </div>
            </div>
            <p class="text-xs text-[#6E625F]">
                Inclui selo <strong class="text-[#5A8F7B]">Verificado</strong>, <strong class="text-[#2C2523]">@ oficial autenticado</strong> e <strong class="text-[#2C2523]">galeria de portfólio exclusiva</strong> na Vitrine (requer conexão OAuth com o Instagram).
            </p>
        </div>

        @error('checkout')
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700">
                {{ $message }}
            </div>
        @enderror

        @if ($failureMessage !== '')
            <div role="alert" class="rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-3 text-xs font-medium text-[#C25E38]">
                {{ $failureMessage }}
            </div>
        @endif

        {{-- Payment Method Switcher (Alpine.js — zero Livewire round-trip) --}}
        <div role="tablist" aria-label="Forma de pagamento" class="grid grid-cols-2 gap-2 rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-1.5">
            <button type="button"
                    role="tab"
                    :aria-selected="activeTab === 'pix'"
                    @click="activeTab = 'pix'"
                    :class="activeTab === 'pix' ? 'bg-[#C25E38] text-white shadow-sm' : 'text-[#6E625F] hover:text-[#2C2523]'"
                    class="inline-flex items-center justify-center rounded-xl px-3 py-2.5 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer">
                Pix Instantâneo
            </button>
            <button type="button"
                    role="tab"
                    :aria-selected="activeTab === 'credit_card'"
                    @click="activeTab = 'credit_card'"
                    :class="activeTab === 'credit_card' ? 'bg-[#C25E38] text-white shadow-sm' : 'text-[#6E625F] hover:text-[#2C2523]'"
                    class="inline-flex items-center justify-center rounded-xl px-3 py-2.5 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer">
                Cartão (1x à vista)
            </button>
        </div>

        {{-- Tab: Pix --}}
        <div x-show="activeTab === 'pix'" class="space-y-4">
            @if ($activeOrder !== null && $activeOrder->payment_method === 'pix' && $activeOrder->isPending())
                <div class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 space-y-4">
                    <div class="flex flex-col items-center gap-3 text-center">
                        <p class="text-sm font-semibold text-[#2C2523]">
                            Escaneie o QR Code ou copie o código Pix
                        </p>

                        @if (filled($activeOrder->pix_qr_code_base64))
                            <div class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-3">
                                <img src="data:image/png;base64,{{ $activeOrder->pix_qr_code_base64 }}"
                                     alt="QR Code Pix"
                                     class="h-44 w-44 object-contain">
                            </div>
                        @else
                            <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 flex flex-col items-center gap-2">
                                <svg class="h-24 w-24 text-[#2C2523]" viewBox="0 0 100 100" fill="currentColor" aria-hidden="true">
                                    <rect x="6" y="6" width="28" height="28" rx="4" fill="none" stroke="currentColor" stroke-width="5" />
                                    <rect x="14" y="14" width="12" height="12" rx="2" fill="#C25E38" />
                                    <rect x="66" y="6" width="28" height="28" rx="4" fill="none" stroke="currentColor" stroke-width="5" />
                                    <rect x="74" y="14" width="12" height="12" rx="2" fill="#C25E38" />
                                    <rect x="6" y="66" width="28" height="28" rx="4" fill="none" stroke="currentColor" stroke-width="5" />
                                    <rect x="14" y="74" width="12" height="12" rx="2" fill="#C25E38" />
                                    <rect x="44" y="12" width="10" height="10" rx="1" />
                                    <rect x="44" y="44" width="12" height="12" rx="2" fill="#C25E38" />
                                    <rect x="12" y="44" width="16" height="8" rx="1" />
                                    <rect x="72" y="44" width="16" height="8" rx="1" />
                                    <rect x="46" y="70" width="14" height="14" rx="1" />
                                </svg>
                                <span class="text-[11px] font-medium text-[#6E625F]">
                                    QR Code ilustrativo • Use o Copia e Cola abaixo
                                </span>
                            </div>
                        @endif
                    </div>

                    @if (filled($activeOrder->pix_qr_code))
                        <div class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-3 font-mono text-xs break-all text-[#2C2523]">
                            {{ $activeOrder->pix_qr_code }}
                        </div>

                        <button type="button"
                                @click="copyPixCode(@js($activeOrder->pix_qr_code))"
                                class="w-full inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer">
                            Copiar código Pix
                        </button>
                    @endif

                    <div class="grid gap-2.5 sm:grid-cols-1">
                        <button type="button"
                                wire:click="refreshOrderStatus"
                                wire:loading.attr="disabled"
                                wire:target="refreshOrderStatus"
                                class="w-full inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer disabled:opacity-60">
                            <span wire:loading.remove wire:target="refreshOrderStatus">Já paguei, verificar status</span>
                            <span wire:loading wire:target="refreshOrderStatus">Verificando...</span>
                        </button>

                        @if ($isSimulatedGateway)
                            <button type="button"
                                    wire:click="confirmSimulatedPayment"
                                    wire:loading.attr="disabled"
                                    wire:target="confirmSimulatedPayment"
                                    class="w-full inline-flex items-center justify-center rounded-xl bg-[#5A8F7B] px-4 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-[#4b7a68] transition-colors cursor-pointer disabled:opacity-60">
                                <span wire:loading.remove wire:target="confirmSimulatedPayment">Simular Pagamento Aprovado</span>
                                <span wire:loading wire:target="confirmSimulatedPayment">Confirmando...</span>
                            </button>
                        @endif
                    </div>
                </div>
            @else
                <div class="space-y-3">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="verif_pix_email" class="block text-xs font-medium text-[#2C2523] mb-1">
                                E-mail para comprovante
                            </label>
                            <input id="verif_pix_email"
                                   type="email"
                                   wire:model="payerEmail"
                                   placeholder="seu@email.com"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('payerEmail')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="verif_pix_cpf" class="block text-xs font-medium text-[#2C2523] mb-1">
                                CPF (opcional no Pix)
                            </label>
                            <input id="verif_pix_cpf"
                                   type="text"
                                   inputmode="numeric"
                                   wire:model="payerCpf"
                                   placeholder="000.000.000-00"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('payerCpf')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <button type="button"
                            wire:click="generatePix"
                            wire:loading.attr="disabled"
                            wire:target="generatePix"
                            class="w-full inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60">
                        <span wire:loading.remove wire:target="generatePix">
                            {{ $monthlyPrice <= 0 ? 'Ativar Assinatura Gratuita (30 dias)' : 'Gerar Pix QR Code' }}
                        </span>
                        <span wire:loading wire:target="generatePix">Gerando Pix...</span>
                    </button>
                </div>
            @endif
        </div>

        {{-- Tab: Credit Card (1x à vista, PCI-safe) --}}
        <div x-show="activeTab === 'credit_card'" x-cloak class="space-y-4">
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="verif_card_email" class="block text-xs font-medium text-[#2C2523] mb-1">
                        E-mail do pagador
                    </label>
                    <input id="verif_card_email"
                           type="email"
                           wire:model="payerEmail"
                           placeholder="seu@email.com"
                           class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                    @error('payerEmail')
                        <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="verif_card_cpf" class="block text-xs font-medium text-[#2C2523] mb-1">
                        CPF do titular
                    </label>
                    <input id="verif_card_cpf"
                           type="text"
                           inputmode="numeric"
                           wire:model="payerCpf"
                           placeholder="000.000.000-00"
                           class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                    @error('payerCpf')
                        <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            @error('cardToken')
                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
            @enderror

            @if ($activeOrder !== null && $activeOrder->payment_method === 'credit_card' && $activeOrder->isPending())
                <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-3">
                    <p class="text-sm font-semibold text-[#2C2523]">Pagamento em análise pela operadora</p>
                    <p class="text-xs text-[#6E625F]">
                        Assim que a operadora confirmar a cobrança em 1x, sua assinatura será liberada automaticamente.
                    </p>
                    <button type="button"
                            wire:click="refreshOrderStatus"
                            wire:loading.attr="disabled"
                            wire:target="refreshOrderStatus"
                            class="w-full inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                        Já paguei, verificar status
                    </button>
                    @if ($isSimulatedGateway)
                        <button type="button"
                                wire:click="confirmSimulatedPayment"
                                wire:loading.attr="disabled"
                                wire:target="confirmSimulatedPayment"
                                class="w-full inline-flex items-center justify-center rounded-xl bg-[#5A8F7B] px-4 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-[#4b7a68] transition-colors cursor-pointer">
                            Simular Pagamento Aprovado
                        </button>
                    @endif
                </div>
            @elseif ($isMercadoPagoGateway)
                <div class="space-y-3"
                     x-data="{
                         brickMounted: false,
                         brickError: '',
                         publicKey: @js($mercadoPagoPublicKey),
                         amount: {{ (float) $monthlyPrice }},
                         async initBrick() {
                             if (this.brickMounted || this.amount <= 0) return;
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
                                 await bricksBuilder.create('cardPayment', 'mp-vendor-verif-card-brick', {
                                     initialization: {
                                         amount: this.amount,
                                         payer: {
                                             email: $wire.payerEmail || '',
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
                                             maxInstallments: 1,
                                         },
                                     },
                                     callbacks: {
                                         onReady: () => {
                                             this.brickMounted = true;
                                         },
                                         onSubmit: (cardFormData) => {
                                             return $wire.submitCardPayment({
                                                 card_token: cardFormData.token,
                                                 payment_method_id: cardFormData.payment_method_id || null,
                                                 issuer_id: cardFormData.issuer_id ? String(cardFormData.issuer_id) : null,
                                                 payer_email: cardFormData.payer?.email || $wire.payerEmail,
                                                 payer_cpf: cardFormData.payer?.identification?.number || $wire.payerCpf,
                                                 card_brand: cardFormData.payment_method_id || null,
                                             });
                                         },
                                         onError: () => {
                                             this.brickError = 'Não foi possível carregar o formulário seguro do cartão.';
                                         },
                                     },
                                 });
                             } catch (e) {
                                 this.brickError = 'Não foi possível inicializar o pagamento seguro no cartão.';
                             }
                         }
                     }"
                     x-init="$watch('activeTab', (tab) => { if (tab === 'credit_card') initBrick(); }); if (activeTab === 'credit_card') initBrick();">
                    <template x-if="brickError">
                        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700" x-text="brickError"></div>
                    </template>
                    <div id="mp-vendor-verif-card-brick" wire:ignore class="min-h-[260px]"></div>
                </div>
            @else
                {{-- Simulated PCI-Safe Client-Side Card Form (1x à vista, zero wire:model on sensitive fields) --}}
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
                             this.cardNumber = '';
                             this.cardCvv = '';
                             this.cardExpiry = '';
                             this.submitting = true;
                             try {
                                 await $wire.submitCardPayment({
                                     card_token: ephemeralToken,
                                     payment_method_id: brand,
                                     card_brand: brand,
                                     card_last_four: lastFour,
                                     payer_email: $wire.payerEmail,
                                     payer_cpf: $wire.payerCpf,
                                     simulated_scenario: $wire.simulatedScenario || 'approved',
                                 });
                             } finally {
                                 this.submitting = false;
                             }
                         }
                     }">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm font-semibold text-[#2C2523]">
                            Cartão 1x à vista (Simulação Segura)
                        </p>
                        <span class="inline-flex items-center rounded-lg bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B]">
                            Tokenizado no navegador
                        </span>
                    </div>

                    <div class="space-y-3">
                        <div>
                            <label for="verif_sim_card_number" class="block text-xs font-medium text-[#2C2523] mb-1">
                                Número do Cartão
                            </label>
                            <input id="verif_sim_card_number"
                                   type="text"
                                   inputmode="numeric"
                                   autocomplete="cc-number"
                                   x-model="cardNumber"
                                   placeholder="4111 1111 1111 4242"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        </div>

                        <div>
                            <label for="verif_sim_card_holder" class="block text-xs font-medium text-[#2C2523] mb-1">
                                Nome impresso no cartão
                            </label>
                            <input id="verif_sim_card_holder"
                                   type="text"
                                   autocomplete="cc-name"
                                   x-model="cardHolder"
                                   placeholder="COMO NO CARTAO"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="verif_sim_card_expiry" class="block text-xs font-medium text-[#2C2523] mb-1">
                                    Validade (MM/AA)
                                </label>
                                <input id="verif_sim_card_expiry"
                                       type="text"
                                       inputmode="numeric"
                                       autocomplete="cc-exp"
                                       x-model="cardExpiry"
                                       placeholder="12/30"
                                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            </div>

                            <div>
                                <label for="verif_sim_card_cvv" class="block text-xs font-medium text-[#2C2523] mb-1">
                                    CVV
                                </label>
                                <input id="verif_sim_card_cvv"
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
                            <label for="verif_simulated_scenario" class="block text-xs font-medium text-[#2C2523]">
                                Cenário de Demonstração
                            </label>
                            <select id="verif_simulated_scenario"
                                    wire:model="simulatedScenario"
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
                        <span x-show="!submitting">Assinar por R$ {{ number_format($monthlyPrice, 2, ',', '.') }} (1x)</span>
                        <span x-show="submitting">Processando...</span>
                    </button>
                </div>
            @endif
        </div>
    @endif
</div>
