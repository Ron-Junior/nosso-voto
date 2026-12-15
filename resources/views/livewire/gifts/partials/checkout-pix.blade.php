<div class="space-y-4">
    <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-2">
        <div class="flex items-center justify-between text-sm">
            <span class="text-[#6E625F]">Convidado</span>
            <span class="font-semibold text-[#2C2523]">{{ $activePurchase->guest_name }}</span>
        </div>
        <div class="flex items-center justify-between text-sm">
            <span class="text-[#6E625F]">Forma escolhida</span>
            <span class="font-semibold text-[#2C2523]">Pix Instantâneo</span>
        </div>
        <div class="pt-2 border-t border-[#EAE0DA] flex items-center justify-between">
            <span class="text-sm font-semibold text-[#2C2523]">Total a pagar</span>
            <span class="text-xl font-bold tabular-nums text-[#2C2523]">
                R$ {{ number_format((float) $activePurchase->gross_amount, 2, ',', '.') }}
            </span>
        </div>
    </div>

    <div class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 space-y-4">
        <div class="flex flex-col items-center gap-3 text-center">
            <p class="text-sm font-semibold text-[#2C2523]">
                Escaneie o QR Code ou copie o código Pix
            </p>

            @if (filled($pixQrCodeBase64))
                <div class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-3">
                    <img src="data:image/png;base64,{{ $pixQrCodeBase64 }}"
                         alt="QR Code Pix"
                         class="h-44 w-44 object-contain">
                </div>
            @else
                <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 flex flex-col items-center gap-2">
                    <svg class="h-28 w-28 text-[#2C2523]" viewBox="0 0 100 100" fill="currentColor" aria-hidden="true">
                        <rect x="6" y="6" width="28" height="28" rx="4" fill="none" stroke="currentColor" stroke-width="5" />
                        <rect x="14" y="14" width="12" height="12" rx="2" fill="#C25E38" />
                        <rect x="66" y="6" width="28" height="28" rx="4" fill="none" stroke="currentColor" stroke-width="5" />
                        <rect x="74" y="14" width="12" height="12" rx="2" fill="#C25E38" />
                        <rect x="6" y="66" width="28" height="28" rx="4" fill="none" stroke="currentColor" stroke-width="5" />
                        <rect x="14" y="74" width="12" height="12" rx="2" fill="#C25E38" />
                        <rect x="44" y="10" width="8" height="8" rx="1" />
                        <rect x="44" y="26" width="12" height="8" rx="1" />
                        <rect x="10" y="44" width="14" height="8" rx="1" />
                        <rect x="34" y="44" width="12" height="12" rx="2" fill="#C25E38" />
                        <rect x="54" y="44" width="10" height="8" rx="1" />
                        <rect x="72" y="44" width="18" height="8" rx="1" />
                        <rect x="46" y="64" width="10" height="10" rx="1" />
                        <rect x="64" y="64" width="14" height="8" rx="1" />
                        <rect x="82" y="72" width="10" height="20" rx="1" />
                        <rect x="46" y="82" width="24" height="10" rx="1" />
                    </svg>
                    <span class="text-[11px] font-medium text-[#6E625F]">
                        QR Code ilustrativo • Use o Copia e Cola abaixo
                    </span>
                </div>
            @endif
        </div>

        <p class="text-xs text-[#6E625F]">
            Finalize no aplicativo do seu banco pelo valor exato de <strong class="tabular-nums text-[#2C2523]">R$ {{ number_format((float) $activePurchase->gross_amount, 2, ',', '.') }}</strong>.
        </p>

        <div class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-3 font-mono text-xs break-all text-[#2C2523]">
            {{ $pixCopyPaste }}
        </div>

        <button type="button"
                @click="copyPixCode(@js($pixCopyPaste))"
                class="w-full inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer">
            Copiar Código Pix
        </button>
    </div>

    @if ($isSimulatedGateway)
        <div class="rounded-2xl border border-[#5A8F7B]/30 bg-[#EBF3F0]/60 p-4 space-y-3">
            <p class="text-xs font-medium text-[#2C2523]">
                Ambiente de demonstração ativo: confirme abaixo para simular a aprovação instantânea do Pix.
            </p>
            <button type="button"
                    wire:click="confirmSimulatedPayment"
                    wire:loading.attr="disabled"
                    wire:target="confirmSimulatedPayment"
                    class="w-full inline-flex items-center justify-center rounded-xl bg-[#5A8F7B] px-5 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-[#4b7a68] transition-colors cursor-pointer disabled:opacity-60">
                Confirmar Pagamento
            </button>
        </div>
    @endif
</div>

