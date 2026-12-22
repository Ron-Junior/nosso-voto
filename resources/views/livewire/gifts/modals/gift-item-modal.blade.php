<form wire:submit="save" class="space-y-4">
    <x-ui.input id="gift_title"
                label="Título do Presente"
                wire:model="title"
                placeholder="Ex.: Jantar Romântico em Paris" />

    <div class="grid gap-4 sm:grid-cols-2">
        <x-ui.select id="gift_category"
                     label="Categoria"
                     wire:model="category"
                     :options="$categoryLabels" />

        <x-ui.input id="gift_quota_total"
                    type="number"
                    min="1"
                    max="500"
                    label="Quantidade de Cotas"
                    :tabular="true"
                    wire:model="quota_total" />
    </div>

    @php($previewBreakdown = $this->previewBreakdown)
    <div class="space-y-4"
         x-data="{
             price: $wire.entangle('base_price'),
             feePercent: @js($feePercent),
             numericPrice() {
                 const parsed = parseFloat(String(this.price || '0').replace(',', '.'));
                 return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
             },
             feeAmount() {
                 return Math.round(this.numericPrice() * (this.feePercent / 100) * 100) / 100;
             },
             netAmount() {
                 return Math.max(0, Math.round((this.numericPrice() - this.feeAmount()) * 100) / 100);
             },
             formatBrl(value) {
                 return value.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
             }
         }">
        <x-ui.input id="gift_base_price"
                    type="number"
                    step="0.01"
                    min="10"
                    label="Valor Exibido ao Convidado (R$)"
                    :tabular="true"
                    class="font-semibold"
                    wire:model="base_price" />

        {{-- Live Fee Absorption Simulation for Couple --}}
        <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-2">
            <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                Simulação por Cota (Desconto Automático)
            </p>
            <div class="flex items-center justify-between text-sm tabular-nums">
                <span class="text-[#6E625F]">Convidado vê e paga</span>
                <span class="font-semibold text-[#2C2523]"
                      x-text="'R$ ' + formatBrl(numericPrice())">R$ {{ number_format((float) $previewBreakdown['gross_amount'], 2, ',', '.') }}</span>
            </div>
            <div class="flex items-center justify-between text-sm tabular-nums">
                <span class="text-[#6E625F]">Taxa automática ({{ number_format((float) $previewBreakdown['fee_percent'], 2, ',', '.') }}%)</span>
                <span class="font-semibold text-[#C25E38]"
                      x-text="'- R$ ' + formatBrl(feeAmount())">- R$ {{ number_format((float) $previewBreakdown['platform_fee_amount'], 2, ',', '.') }}</span>
            </div>
            <div class="pt-2 border-t border-[#EAE0DA] flex items-center justify-between text-sm tabular-nums">
                <span class="font-semibold text-[#2C2523]">Você recebe na Carteira Pix</span>
                <span class="text-base font-bold text-[#5A8F7B]"
                      x-text="'R$ ' + formatBrl(netAmount())">R$ {{ number_format((float) $previewBreakdown['net_couple_amount'], 2, ',', '.') }}</span>
            </div>
        </div>
    </div>

    <x-ui.textarea id="gift_description"
                   label="Descrição Carinhosa (opcional)"
                   rows="3"
                   wire:model="description"
                   placeholder="Conte aos convidados como esse presente vai tornar o momento especial..." />

    <x-ui.input id="gift_image_url"
                type="url"
                label="Link da Foto (opcional)"
                wire:model="image_url"
                placeholder="https://..." />

    @if (! $wedding->hasAcknowledgedGiftFee())
        <div class="rounded-xl border border-[#C25E38]/40 bg-[#F9EBE6]/50 p-3.5 space-y-2">
            <label class="flex items-start gap-2.5 cursor-pointer">
                <input type="checkbox"
                       wire:model="feeAcknowledgedCheckbox"
                       class="mt-1 h-4 w-4 rounded border-[#EAE0DA] text-[#C25E38] focus:ring-[#C25E38]">
                <span class="text-xs text-[#2C2523] leading-relaxed">
                    Estou ciente de que a taxa de <strong class="tabular-nums">{{ number_format($feePercent, 2, ',', '.') }}%</strong> é descontada automaticamente e não é exibida nem cobrada do convidado.
                </span>
            </label>
            @error('feeAcknowledgedCheckbox')
                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
            @enderror
        </div>
    @endif

    <label class="flex items-center gap-2.5 cursor-pointer">
        <input type="checkbox"
               wire:model="is_active"
               class="h-4 w-4 rounded border-[#EAE0DA] text-[#C25E38] focus:ring-[#C25E38]">
        <span class="text-sm text-[#2C2523]">Exibir presente na página pública</span>
    </label>

    <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-2 border-t border-[#EAE0DA]">
        <x-ui.button type="button" variant="secondary" @click="$dispatch('close-modal')">
            Cancelar
        </x-ui.button>

        <x-ui.button type="submit" wire:target="save" loading-text="Salvando...">
            {{ $giftId !== null ? 'Salvar Alterações' : 'Cadastrar Presente' }}
        </x-ui.button>
    </div>
</form>

