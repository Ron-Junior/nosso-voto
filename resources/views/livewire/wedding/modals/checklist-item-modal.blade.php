<form wire:submit="save" class="space-y-4">
    <x-ui.input id="item_title"
                label="Título do Item ou Tarefa"
                wire:model="title"
                placeholder="Ex.: Alianças gravadas, Kit toalete, Confirmar RSVP..." />

    <div class="grid gap-4 sm:grid-cols-2">
        <x-ui.select id="item_timeline_phase"
                     label="Fase do Cronograma"
                     wire:model="timeline_phase"
                     :options="$phaseLabels" />

        <x-ui.select id="item_category"
                     label="Categoria"
                     wire:model="category"
                     :options="$categoryLabels" />

        <x-ui.select id="item_is_essential"
                     label="Classificação"
                     wire:model.boolean="is_essential">
            <option value="1">Indispensável para o casamento</option>
            <option value="0">Opcional / Não obrigatório</option>
        </x-ui.select>

        <x-ui.select id="item_status"
                     label="Status Atual"
                     wire:model="status"
                     :options="$statusLabels" />

        <x-ui.input id="item_quantity_needed"
                    type="number"
                    min="1"
                    label="Quantidade Necessária"
                    :tabular="true"
                    wire:model="quantity_needed" />

        <x-ui.input id="item_quantity_acquired"
                    type="number"
                    min="0"
                    label="Quantidade Já Adquirida"
                    :tabular="true"
                    wire:model="quantity_acquired" />

        <x-ui.select id="item_assigned_to"
                     label="Responsável"
                     wire:model="assigned_to"
                     :options="$assignedToLabels" />

        <x-ui.input id="item_due_date"
                    type="date"
                    label="Prazo (opcional)"
                    wire:model="due_date" />

        <div class="sm:col-span-2">
            <x-ui.select id="item_vendor_id"
                         label="Vincular Fornecedor (opcional)"
                         wire:model="wedding_vendor_id"
                         placeholder="Sem vínculo com fornecedor">
                @foreach ($this->vendors as $vendorOption)
                    <option value="{{ $vendorOption->id }}">{{ $vendorOption->vendor_name }} ({{ $vendorOption->categoryLabel() }})</option>
                @endforeach
            </x-ui.select>
        </div>
    </div>

    <x-ui.textarea id="item_notes"
                   label="Observações (opcional)"
                   rows="3"
                   wire:model="notes"
                   placeholder="Ex.: Guardado na casa da mãe, faltam apenas os tamanhos 37/38..." />

    <div class="pt-3 border-t border-[#EAE0DA] flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
        <x-ui.button type="button" variant="secondary" @click="$dispatch('close-modal')">
            Cancelar
        </x-ui.button>

        <x-ui.button type="submit" wire:target="save" loading-text="Salvando...">
            {{ $itemId !== null ? 'Salvar Alterações' : 'Adicionar ao Checklist' }}
        </x-ui.button>
    </div>
</form>

