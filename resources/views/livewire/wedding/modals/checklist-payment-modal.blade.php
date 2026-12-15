<form wire:submit="save" class="space-y-4">
    <x-ui.input id="payment_contracted_amount"
                type="number"
                step="0.01"
                min="0"
                label="Valor Fechado (R$)"
                :tabular="true"
                wire:model="contractedAmount" />

    <x-ui.input id="payment_paid_amount"
                type="number"
                step="0.01"
                min="0"
                label="Valor Já Pago (R$)"
                :tabular="true"
                wire:model="paidAmount" />

    <div class="pt-3 border-t border-[#EAE0DA] flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
        <x-ui.button type="button" variant="secondary" @click="$dispatch('close-modal')">
            Cancelar
        </x-ui.button>

        <x-ui.button type="submit"
                     wire:target="save"
                     loading-text="Salvando..."
                     class="!bg-[#5A8F7B] hover:!bg-[#497866]">
            Salvar Pagamento
        </x-ui.button>
    </div>
</form>

