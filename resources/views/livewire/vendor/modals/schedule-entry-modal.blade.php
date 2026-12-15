<form wire:submit="save" class="space-y-4">
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <x-ui.input id="schedule_couple_names"
                        label="Nomes dos Noivos"
                        wire:model="couple_names"
                        placeholder="Ex.: Ana & Lucas" />
        </div>

        <x-ui.input id="schedule_event_date"
                    type="date"
                    label="Data do Casamento"
                    wire:model.live="event_date" />

        @php
            $conflictInfo = $this->dateConflictInfo;
            $blockedDateConflict = $conflictInfo['blockedDateConflict'];
            $sameDayWeddingsCount = $conflictInfo['sameDayWeddingsCount'];
        @endphp
        @if ($blockedDateConflict !== null || $sameDayWeddingsCount > 0)
            <div class="sm:col-span-2 space-y-2">
                @if ($blockedDateConflict !== null)
                    <div role="alert"
                         data-blocked-date-conflict
                         class="rounded-xl border border-[#C25E38] bg-[#F9EBE6] p-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <div class="space-y-0.5">
                            <p class="text-xs font-semibold text-[#C25E38]">
                                Atenção: data marcada como indisponível ({{ $blockedDateConflict->blockTypeLabel() }})
                            </p>
                            <p class="text-xs text-[#2C2523]">
                                Motivo: {{ $blockedDateConflict->displayLabel() }}. Você pode escolher outra data, desbloquear ou salvar mesmo assim.
                            </p>
                        </div>
                        <button type="button"
                                wire:click="unblockDate('{{ $blockedDateConflict->blocked_date->format('Y-m-d') }}')"
                                class="inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#FFFFFF] px-3 py-2 min-h-[44px] text-xs font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer shrink-0">
                            Desbloquear Data
                        </button>
                    </div>
                @endif

                @if ($sameDayWeddingsCount > 0)
                    <div role="status"
                         data-same-day-wedding-warning
                         class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-3.5">
                        <p class="text-xs font-semibold text-[#2C2523]">
                            Já {{ $sameDayWeddingsCount === 1 ? 'existe 1 outro casamento' : "existem {$sameDayWeddingsCount} outros casamentos" }} na sua agenda nesta data.
                        </p>
                        <p class="text-xs text-[#6E625F]">
                            O salvamento continua liberado caso sua equipe atenda múltiplos eventos no mesmo dia.
                        </p>
                    </div>
                @endif
            </div>
        @endif

        <x-ui.select id="schedule_status"
                     label="Status do Contrato"
                     wire:model="status"
                     :options="$statusLabels" />

        <x-ui.input id="schedule_event_city"
                    label="Cidade / UF do Evento"
                    wire:model="event_city"
                    placeholder="Ex.: São Paulo - SP" />

        <x-ui.input id="schedule_event_venue"
                    label="Local / Espaço (opcional)"
                    wire:model="event_venue"
                    placeholder="Ex.: Fazenda Vila Rica" />

        <x-ui.input id="schedule_contact_name"
                    label="Pessoa de Contato"
                    wire:model="contact_name"
                    placeholder="Ex.: Ana Paula" />

        <x-ui.input id="schedule_contact_phone"
                    label="Telefone / WhatsApp"
                    wire:model="contact_phone"
                    placeholder="(11) 99999-8888" />

        <div class="sm:col-span-2">
            <x-ui.input id="schedule_contact_email"
                        type="email"
                        label="E-mail de Contato (opcional)"
                        wire:model="contact_email"
                        placeholder="noivos@exemplo.com.br" />
        </div>

        <x-ui.input id="schedule_contracted_amount"
                    type="number"
                    step="0.01"
                    min="0"
                    label="Valor Contratado (R$)"
                    :tabular="true"
                    wire:model="contracted_amount" />

        <x-ui.input id="schedule_paid_amount"
                    type="number"
                    step="0.01"
                    min="0"
                    label="Valor Já Recebido (R$)"
                    :tabular="true"
                    wire:model="paid_amount" />

        <div class="sm:col-span-2">
            <x-ui.textarea id="schedule_notes"
                           label="Observações do Contrato"
                           rows="3"
                           wire:model="notes"
                           placeholder="Horários combinados, entregas, parcelas ou pedidos especiais dos noivos..." />
        </div>
    </div>

    <div class="pt-3 border-t border-[#EAE0DA] flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
        <x-ui.button type="button" variant="secondary" @click="$dispatch('close-modal')">
            Cancelar
        </x-ui.button>

        <x-ui.button type="submit" wire:target="save" loading-text="Salvando...">
            {{ $entryId !== null ? 'Salvar Alterações' : 'Adicionar à Agenda' }}
        </x-ui.button>
    </div>
</form>

