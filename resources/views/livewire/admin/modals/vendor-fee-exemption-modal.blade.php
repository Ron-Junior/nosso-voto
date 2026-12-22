<div class="space-y-5"
     x-data="{
         allTypes: @js($allFeeTypes),
         selected: $wire.entangle('selectedFeeTypes'),
         expiresAt: $wire.entangle('expiresAt'),
         hasAllSelected() {
             return this.allTypes.every((t) => this.selected.includes(t));
         },
         toggleAll() {
             this.selected = this.hasAllSelected() ? [] : [...this.allTypes];
         },
         setDaysFromNow(days) {
             if (days === null) {
                 this.expiresAt = '';
                 return;
             }
             const date = new Date();
             date.setDate(date.getDate() + days);
             const y = date.getFullYear();
             const m = String(date.getMonth() + 1).padStart(2, '0');
             const d = String(date.getDate()).padStart(2, '0');
             this.expiresAt = `${y}-${m}-${d}`;
         }
     }">
    <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-1">
        <p class="font-serif text-base font-semibold text-[#2C2523]">
            {{ $vendorProfile->business_name }}
        </p>
        <p class="text-xs text-[#6E625F]">
            {{ $vendorProfile->user?->name ?? 'Responsável' }}
            @if (filled($vendorProfile->user?->email))
                • {{ $vendorProfile->user->email }}
            @endif
            • {{ $vendorProfile->city }} - {{ $vendorProfile->state }}
        </p>
    </div>

    <form wire:submit="save" class="space-y-5">
        {{-- Escopo granular por módulo --}}
        <div class="space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <label class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                    Módulos Isentos
                </label>
                <button type="button"
                        @click="toggleAll()"
                        class="inline-flex items-center rounded-lg border border-[#C25E38] bg-[#F9EBE6] px-3 py-1.5 min-h-[36px] text-xs font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer"
                        x-text="hasAllSelected() ? 'Desmarcar todas' : 'Isentar de todas'"></button>
            </div>

            <div class="grid gap-2">
                @foreach ($feeTypeLabels as $typeKey => $typeLabel)
                    <label class="flex items-start gap-3 rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-3 min-h-[48px] cursor-pointer hover:border-[#C25E38]/50 transition-colors">
                        <input type="checkbox"
                               value="{{ $typeKey }}"
                               x-model="selected"
                               class="mt-0.5 h-4 w-4 rounded border-[#EAE0DA] text-[#C25E38] focus:ring-[#C25E38]">
                        <span class="min-w-0 space-y-0.5">
                            <span class="block text-sm font-medium text-[#2C2523]">{{ $typeLabel }}</span>
                            @if ($typeKey === \App\Models\VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)
                                <span class="block text-[11px] text-[#6E625F]">
                                    Dispensa apenas a assinatura mensal. A conexão oficial com o Instagram continua obrigatória para selo e portfólio.
                                </span>
                            @elseif ($typeKey === \App\Models\VendorFeeExemption::TYPE_REGIONAL_HIGHLIGHT)
                                <span class="block text-[11px] text-[#6E625F]">
                                    Ativa destaque por R$ 0,00 com teto de 30 dias por renovação.
                                </span>
                            @elseif ($typeKey === \App\Models\VendorFeeExemption::TYPE_BANNER_CYCLE)
                                <span class="block text-[11px] text-[#6E625F]">
                                    Candidatura isenta de cobrança, respeitando limite de 5 vagas e aprovação admin.
                                </span>
                            @elseif ($typeKey === \App\Models\VendorFeeExemption::TYPE_PINTEREST_PAYWALL)
                                <span class="block text-[11px] text-[#6E625F]">
                                    Libera o mural de inspirações vinculado a este perfil mesmo com a cobrança de acesso ativada.
                                </span>
                            @endif
                        </span>
                    </label>
                @endforeach
            </div>

            @error('selectedFeeTypes.*')
                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
            @enderror
        </div>

        {{-- Nota contextual Spec 17 --}}
        <div x-cloak
             x-show="selected.includes('verified_portfolio')"
             class="rounded-xl border border-[#C25E38]/30 bg-[#F9EBE6]/70 px-4 py-3 text-xs text-[#2C2523]">
            <strong>Lembrete:</strong> A isenção de <em>Perfil Verificado &amp; Portfólio</em> substitui apenas o pagamento mensal. O fornecedor continuará precisando fazer a conexão oficial com o Instagram para exibir o selo Verificado, o @ oficial e a galeria.
        </div>

        {{-- Validade opcional --}}
        <div class="space-y-2">
            <label for="exemption_expires_at" class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                Validade (opcional — vazio = permanente)
            </label>

            <div class="flex flex-wrap gap-2">
                <button type="button"
                        @click="setDaysFromNow(null)"
                        :class="expiresAt === '' ? 'bg-[#C25E38] text-white border-[#C25E38]' : 'bg-[#FBF9F7] text-[#2C2523] border-[#EAE0DA] hover:border-[#C25E38]'"
                        class="inline-flex items-center rounded-lg border px-3 py-1.5 min-h-[36px] text-xs font-semibold transition-colors cursor-pointer">
                    Permanente
                </button>
                <button type="button"
                        @click="setDaysFromNow(30)"
                        class="inline-flex items-center rounded-lg border border-[#EAE0DA] bg-[#FBF9F7] px-3 py-1.5 min-h-[36px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                    +30 dias
                </button>
                <button type="button"
                        @click="setDaysFromNow(90)"
                        class="inline-flex items-center rounded-lg border border-[#EAE0DA] bg-[#FBF9F7] px-3 py-1.5 min-h-[36px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                    +90 dias
                </button>
                <button type="button"
                        @click="setDaysFromNow(365)"
                        class="inline-flex items-center rounded-lg border border-[#EAE0DA] bg-[#FBF9F7] px-3 py-1.5 min-h-[36px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                    +1 ano
                </button>
            </div>

            <input id="exemption_expires_at"
                   type="date"
                   wire:model="expiresAt"
                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">

            @error('expiresAt')
                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
            @enderror
        </div>

        {{-- Motivo interno --}}
        <div class="space-y-1.5">
            <label for="exemption_reason" class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                Motivo Interno (visível apenas para administradores)
            </label>
            <input id="exemption_reason"
                   type="text"
                   maxlength="255"
                   wire:model="reason"
                   placeholder="Ex.: Parceiro fundador, permuta comercial ou conta de teste"
                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
            @error('reason')
                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-2 border-t border-[#EAE0DA]">
            <button type="button"
                    wire:click="$dispatch('close-modal')"
                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                Cancelar
            </button>
            <button type="submit"
                    wire:loading.attr="disabled"
                    wire:target="save"
                    class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60">
                <span wire:loading.remove wire:target="save">Salvar Isenções</span>
                <span wire:loading wire:target="save">Salvando...</span>
            </button>
        </div>
    </form>

    {{-- Histórico recente de auditoria --}}
    <div class="space-y-2.5 pt-3 border-t border-[#EAE0DA]">
        <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
            Histórico Recente de Auditoria
        </p>

        @if ($recentHistory->isEmpty())
            <p class="rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-3 text-xs text-[#6E625F]">
                Nenhuma isenção registrada para este fornecedor até o momento.
            </p>
        @else
            <div class="space-y-2 max-h-56 overflow-y-auto pr-1">
                @foreach ($recentHistory as $item)
                    @php
                        $itemStatus = $item->statusLabel();
                        $statusClasses = match ($itemStatus) {
                            'Ativa' => 'bg-[#EBF3F0] text-[#5A8F7B]',
                            'Revogada' => 'bg-[#F9EBE6] text-[#C25E38]',
                            default => 'bg-[#EAE0DA]/70 text-[#6E625F]',
                        };
                    @endphp
                    <div wire:key="exemption-history-{{ $item->id }}"
                         class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-3 text-xs space-y-1">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold text-[#2C2523]">{{ $item->feeTypeLabel() }}</span>
                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $statusClasses }}">
                                {{ $itemStatus }}
                            </span>
                        </div>
                        <p class="text-[#6E625F] tabular-nums">
                            Concedida em {{ $item->granted_at?->format('d/m/Y H:i') }}
                            @if ($item->grantedBy !== null)
                                por <strong class="font-medium text-[#2C2523]">{{ $item->grantedBy->name }}</strong>
                            @endif
                            • Validade: {{ $item->isPermanent() ? 'Permanente' : $item->expires_at->format('d/m/Y') }}
                        </p>
                        @if (filled($item->reason))
                            <p class="text-[#6E625F]">
                                Motivo: <span class="text-[#2C2523]">{{ $item->reason }}</span>
                            </p>
                        @endif
                        @if ($item->revoked_at !== null)
                            <p class="text-[#6E625F] tabular-nums">
                                Encerrada em {{ $item->revoked_at->format('d/m/Y H:i') }}
                                @if ($item->revokedBy !== null)
                                    por <strong class="font-medium text-[#2C2523]">{{ $item->revokedBy->name }}</strong>
                                @endif
                            </p>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
