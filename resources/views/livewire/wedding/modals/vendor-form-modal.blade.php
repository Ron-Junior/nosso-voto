<form wire:submit="save" class="space-y-4">
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <x-ui.input id="vendor_modal_name"
                        label="Nome do Fornecedor ou Empresa"
                        wire:model="vendor_name"
                        placeholder="{{ $isCerimonialista ? 'Ex.: Som & Luz Eventos' : 'Ex.: Atelier Flor & Folha' }}" />
        </div>

        <x-ui.select id="vendor_modal_category"
                     label="Categoria"
                     wire:model="category"
                     :options="$categoryLabels" />

        <x-ui.select id="vendor_modal_status"
                     label="Status do Contrato"
                     wire:model="status"
                     :options="$statusLabels" />

        <x-ui.input id="vendor_modal_estimated_amount"
                    type="number"
                    step="0.01"
                    min="0"
                    label="Teto Previsto (R$)"
                    :tabular="true"
                    wire:model="estimated_amount" />

        <x-ui.input id="vendor_modal_contracted_amount"
                    type="number"
                    step="0.01"
                    min="0"
                    label="Valor Fechado (R$)"
                    :tabular="true"
                    wire:model="contracted_amount" />

        <x-ui.input id="vendor_modal_paid_amount"
                    type="number"
                    step="0.01"
                    min="0"
                    label="Valor Já Pago (R$)"
                    :tabular="true"
                    wire:model="paid_amount" />

        <x-ui.input id="vendor_modal_contact_name"
                    label="Responsável / Contato (opcional)"
                    wire:model="contact_name"
                    placeholder="Ex.: Camila" />

        <x-ui.input id="vendor_modal_contact_phone"
                    label="Telefone / WhatsApp (opcional)"
                    wire:model="contact_phone"
                    placeholder="(11) 99999-9999" />

        <x-ui.input id="vendor_modal_contact_email"
                    type="email"
                    label="E-mail (opcional)"
                    wire:model="contact_email"
                    placeholder="contato@fornecedor.com.br" />
    </div>

    <x-ui.textarea id="vendor_modal_notes"
                   label="{{ $isCerimonialista ? 'Observações e Alinhamentos (opcional)' : 'Observações do Contrato (opcional)' }}"
                   rows="3"
                   wire:model="notes"
                   placeholder="{{ $isCerimonialista ? 'Horário de montagem, requisitos técnicos, briefing...' : 'Parcelas, entregas combinadas, horários...' }}" />

    <div class="pt-3 border-t border-[#EAE0DA] flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
        <x-ui.button type="button" variant="secondary" @click="$dispatch('close-modal')">
            Cancelar
        </x-ui.button>

        <x-ui.button type="submit" wire:target="save" loading-text="Salvando...">
            @if ($vendorId !== null)
                Salvar Alterações
            @else
                {{ $isCerimonialista ? 'Adicionar Fornecedor' : 'Cadastrar Fornecedor' }}
            @endif
        </x-ui.button>
    </div>
</form>

