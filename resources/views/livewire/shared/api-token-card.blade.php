<section id="api-token" class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h2 class="font-serif text-lg font-semibold text-[#2C2523]">
                {{ $title }}
            </h2>
            <p class="text-sm text-[#6E625F]">
                {{ $description }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if ($showCopyButton)
                <x-ui.copy-button :value="$apiToken"
                                  label="Copiar Token"
                                  toast-message="Token de API copiado para a área de transferência." />
            @endif

            <x-ui.button type="button"
                         variant="outline-terracotta"
                         wire:click="regenerateToken"
                         wire:target="regenerateToken"
                         loading-text="Gerando...">
                Gerar Novo Token
            </x-ui.button>
        </div>
    </div>

    <div class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 font-mono text-xs sm:text-sm text-[#2C2523] break-all select-all">
        {{ $apiToken }}
    </div>
</section>
