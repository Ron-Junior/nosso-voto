<form wire:submit="startCheckout"
      x-data="{ paymentMethod: $wire.entangle('payment_method') }"
      class="space-y-4">
    <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 flex items-center justify-between gap-3">
        <span class="text-sm font-medium text-[#6E625F]">Valor do presente</span>
        <span class="text-xl font-bold tabular-nums text-[#2C2523]">
            R$ {{ number_format((float) $selectedGift->base_price, 2, ',', '.') }}
        </span>
    </div>

    <x-ui.input id="checkout_guest_name"
                label="Seu Nome Completo"
                wire:model="guest_name"
                placeholder="Ex.: Mariana & João"
                class="py-3 min-h-[48px]" />

    <div>
        <label for="checkout_guest_email" class="block text-sm font-medium text-[#2C2523] mb-1.5">
            Seu E-mail <span x-text="paymentMethod === 'credit_card' ? '(obrigatório para cartão)' : '(opcional)'"></span>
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

    <x-ui.textarea id="checkout_guest_message"
                   label="Mensagem aos Noivos (opcional)"
                   rows="3"
                   wire:model="guest_message"
                   placeholder="Deixe um recado carinhoso para o casal..."
                   class="py-3" />

    <div class="space-y-2">
        <p class="block text-sm font-medium text-[#2C2523]">
            Forma de Pagamento
        </p>
        <div class="grid grid-cols-2 gap-3">
            <label :class="paymentMethod === 'pix' ? 'border-[#C25E38] bg-[#F9EBE6] text-[#C25E38]' : 'border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523]'"
                   class="flex items-center justify-center gap-2 rounded-xl border px-4 py-3 min-h-[48px] text-sm font-semibold cursor-pointer transition-colors">
                <input type="radio"
                       wire:model="payment_method"
                       value="pix"
                       class="sr-only">
                <span>Pix Instantâneo</span>
            </label>

            <label :class="paymentMethod === 'credit_card' ? 'border-[#C25E38] bg-[#F9EBE6] text-[#C25E38]' : 'border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523]'"
                   class="flex items-center justify-center gap-2 rounded-xl border px-4 py-3 min-h-[48px] text-sm font-semibold cursor-pointer transition-colors">
                <input type="radio"
                       wire:model="payment_method"
                       value="credit_card"
                       class="sr-only">
                <span>Cartão de Crédito</span>
            </label>
        </div>
        <p x-show="paymentMethod === 'credit_card'" x-cloak class="text-xs text-[#6E625F]">
            1x sem juros ou em até {{ $maxEligibleInstallments }}x no cartão.
        </p>
        @error('payment_method')
            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
        @enderror
    </div>

    <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-2">
        <x-ui.button type="button" variant="secondary" wire:click="closeCheckout">
            Cancelar
        </x-ui.button>
        <x-ui.button type="submit" wire:target="startCheckout" loading-text="Processando...">
            Continuar para Pagamento
        </x-ui.button>
    </div>
</form>

