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
                wire:model="selected_installments"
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

