<form wire:submit="save" class="space-y-4">
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <x-ui.input id="calendar_event_title"
                        label="Título do Compromisso"
                        wire:model="title"
                        placeholder="Ex.: Degustação do Buffet" />
        </div>

        <x-ui.select id="calendar_event_type"
                     label="Tipo"
                     wire:model="event_type"
                     :options="$eventTypeLabels" />

        <x-ui.input id="calendar_event_date"
                    type="date"
                    label="Data"
                    wire:model="event_date" />

        <x-ui.input id="calendar_event_start_time"
                    type="time"
                    label="Horário de Início (opcional)"
                    :tabular="true"
                    wire:model="start_time" />

        <x-ui.input id="calendar_event_end_time"
                    type="time"
                    label="Horário de Término (opcional)"
                    :tabular="true"
                    wire:model="end_time" />

        <x-ui.select id="calendar_event_assigned_to"
                     label="Responsável"
                     wire:model="assigned_to"
                     :options="$assignedToLabels" />

        <x-ui.select id="calendar_event_status"
                     label="Status"
                     wire:model="status"
                     :options="$eventStatusLabels" />

        <x-ui.select id="calendar_event_vendor_id"
                     label="Fornecedor Vinculado (opcional)"
                     wire:model="wedding_vendor_id">
            <option value="">Sem vínculo com fornecedor</option>
            @foreach ($this->vendors as $vendorOption)
                <option value="{{ $vendorOption->id }}">{{ $vendorOption->vendor_name }} ({{ $vendorOption->categoryLabel() }})</option>
            @endforeach
        </x-ui.select>

        <x-ui.input id="calendar_event_location"
                    label="Local ou Link da Reunião (opcional)"
                    wire:model="location"
                    placeholder="Ex.: Espaço Jardim ou Google Meet" />

        <div class="sm:col-span-2">
            <x-ui.textarea id="calendar_event_notes"
                           label="Observações (opcional)"
                           rows="3"
                           wire:model="notes"
                           placeholder="Pauta da reunião, documentos para levar ou detalhes da prova..." />
        </div>
    </div>

    <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-2">
        <x-ui.button type="button" variant="secondary" @click="$dispatch('close-modal')">
            Cancelar
        </x-ui.button>

        <x-ui.button type="submit" wire:target="save" loading-text="Salvando...">
            {{ $eventId !== null ? 'Salvar Alterações' : 'Adicionar Compromisso' }}
        </x-ui.button>
    </div>
</form>

