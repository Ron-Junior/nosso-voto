<form wire:submit="save" class="space-y-4">
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="{{ $blockId !== null ? 'sm:col-span-2' : '' }}">
            <x-ui.input id="block_start_date"
                        type="date"
                        label="{{ $blockId !== null ? 'Data Bloqueada' : 'Data Inicial' }}"
                        wire:model="block_start_date" />
        </div>

        @if ($blockId === null)
            <x-ui.input id="block_end_date"
                        type="date"
                        label="Data Final (até 31 dias)"
                        wire:model="block_end_date" />
        @endif

        <div class="sm:col-span-2">
            <x-ui.select id="block_type"
                         label="Tipo de Bloqueio"
                         wire:model="block_type"
                         :options="$blockTypeLabels" />
        </div>

        <div class="sm:col-span-2">
            <x-ui.input id="block_reason"
                        label="Motivo Curto (opcional)"
                        wire:model="block_reason"
                        placeholder="Ex.: Férias, Evento externo, Folga..." />
        </div>

        <div class="sm:col-span-2">
            <x-ui.textarea id="block_notes"
                           label="Observações Internas (opcional)"
                           rows="2"
                           wire:model="block_notes"
                           placeholder="Anotações visíveis apenas para você..." />
        </div>
    </div>

    <div class="pt-3 border-t border-[#EAE0DA] flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
        <x-ui.button type="button" variant="secondary" @click="$dispatch('close-modal')">
            Cancelar
        </x-ui.button>

        <x-ui.button type="submit" wire:target="save" loading-text="Salvando...">
            {{ $blockId !== null ? 'Salvar Bloqueio' : 'Confirmar Bloqueio' }}
        </x-ui.button>
    </div>
</form>

