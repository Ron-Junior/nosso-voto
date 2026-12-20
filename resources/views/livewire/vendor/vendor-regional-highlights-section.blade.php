<section id="destaque-regional-pracas" class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <div class="space-y-1">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                Destaque por Praça
            </h2>
            <p class="text-sm text-[#6E625F] tabular-nums">
                @if ($highlightExemption !== null)
                    Você possui isenção administrativa ativa (<strong class="text-[#5A8F7B]">R$ 0,00 (Isento)</strong>{{ $highlightExemption->isPermanent() ? ' • Permanente' : ' • até '.$highlightExemption->expires_at->format('d/m/Y') }}), com teto máximo de 30 dias por ativação.
                @else
                    Contrate destaque individual por região (R$ {{ number_format($monthlyPrice, 2, ',', '.') }}/mês por praça). Seu perfil entra no topo com rotação justa apenas na praça destacada.
                @endif
            </p>
        </div>

        <a href="{{ route('showcase.index') }}"
           wire:navigate
           class="inline-flex items-center justify-center self-start rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors shrink-0">
            Ver Vitrine
        </a>
    </div>

    @error('highlight')
        <div role="alert" class="rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-3 text-xs font-medium text-[#C25E38]">
            {{ $message }}
        </div>
    @enderror

    @if ($highlightProfile === null)
        <div class="rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-5 text-sm text-[#6E625F]">
            Configure primeiro o seu perfil profissional e selecione suas regiões de atendimento para contratar destaque por praça.
        </div>
    @else
        @if (count($regionSlugs) > 0)
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($regionSlugs as $slug)
                    @php
                        $regionName = \App\Support\BrazilRegions::name($slug) ?? $slug;
                        $highlight = $highlightsBySlug->get($slug);
                        $isActive = $highlight !== null && $highlight->isActive();
                    @endphp
                    <article wire:key="highlight-region-{{ $slug }}"
                             class="rounded-xl border p-4 flex flex-col justify-between gap-3 {{ $isActive ? 'border-[#5A8F7B]/40 bg-[#EBF3F0]/35' : 'border-[#EAE0DA] bg-[#FBF9F7]' }}">
                        <div class="space-y-1.5">
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="font-serif text-base font-semibold text-[#2C2523] leading-snug">
                                    {{ $regionName }}
                                </h3>
                                @if ($isActive)
                                    <span class="shrink-0 inline-flex items-center rounded-full bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B]">
                                        Ativo
                                    </span>
                                @else
                                    <span class="shrink-0 inline-flex items-center rounded-full bg-[#FFFFFF] border border-[#EAE0DA] px-2.5 py-0.5 text-[11px] font-medium text-[#6E625F]">
                                        Orgânico
                                    </span>
                                @endif
                            </div>

                            @if ($isActive)
                                <p class="text-xs font-medium text-[#5A8F7B] tabular-nums">
                                    Ativo até {{ $highlight->expires_at->format('d/m/Y') }}
                                </p>
                            @elseif ($highlightExemption !== null)
                                <p class="text-xs font-medium text-[#5A8F7B] tabular-nums">
                                    R$ 0,00 (Isento) • até 30 dias nesta praça.
                                </p>
                            @else
                                <p class="text-xs text-[#6E625F] tabular-nums">
                                    R$ {{ number_format($monthlyPrice, 2, ',', '.') }} por 30 dias nesta praça.
                                </p>
                            @endif
                        </div>

                        <button type="button"
                                wire:click="activateHighlightForRegion('{{ $slug }}')"
                                wire:loading.attr="disabled"
                                wire:target="activateHighlightForRegion('{{ $slug }}')"
                                class="w-full inline-flex items-center justify-center rounded-xl px-4 py-2.5 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer disabled:opacity-60 {{ $isActive ? 'border border-[#5A8F7B] bg-[#FFFFFF] text-[#5A8F7B] hover:bg-[#5A8F7B] hover:text-white' : 'bg-[#C25E38] text-white hover:bg-[#A84D2B]' }}">
                            {{ $isActive ? 'Renovar +30 dias' : 'Ativar destaque (+30 dias)' }}
                        </button>
                    </article>
                @endforeach
            </div>
        @endif

        @if ($highlightProfile->serves_nationwide)
            <div class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-3"
                 x-data="{
                     search: '',
                     open: false,
                     selectedName: '',
                     matches() {
                         const list = window.BRAZIL_SERVICE_REGIONS || [];
                         const q = typeof window.normalizeRegionText === 'function'
                             ? window.normalizeRegionText(this.search)
                             : String(this.search || '').trim().toLowerCase();
                         return list.filter((r) => {
                             if (q === '') return true;
                             return window.normalizeRegionText(r.name).includes(q)
                                 || window.normalizeRegionText(r.macro_label).includes(q);
                         }).slice(0, 12);
                     },
                     pick(region) {
                         this.selectedName = region.name;
                         this.search = region.name;
                         this.open = false;
                         $wire.nationwideRegionSlug = region.slug;
                     }
                 }">
                <div class="space-y-0.5">
                    <p class="text-sm font-medium text-[#2C2523]">
                        Atendimento Nacional: destacar outra praça
                    </p>
                    <p class="text-xs text-[#6E625F]">
                        Como você atende todo o Brasil (Destination Wedding), pode ativar destaque em qualquer polo.
                    </p>
                </div>

                <div class="flex flex-col sm:flex-row gap-2.5">
                    <div class="relative flex-1" @click.outside="open = false">
                        <input type="text"
                               x-model="search"
                               @focus="open = true"
                               @input="open = true; if (search !== selectedName) $wire.nationwideRegionSlug = ''"
                               @keydown.escape="open = false"
                               placeholder="Escolha qualquer região do Brasil..."
                               class="w-full rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:outline-none">

                        <div x-cloak
                             x-show="open"
                             class="absolute left-0 right-0 z-20 mt-1.5 max-h-56 overflow-y-auto rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] p-1.5 shadow-lg">
                            <template x-for="region in matches()" :key="region.slug">
                                <button type="button"
                                        @click="pick(region)"
                                        class="w-full flex items-center justify-between rounded-lg px-3 py-2 min-h-[44px] text-left hover:bg-[#F9EBE6]/70 cursor-pointer">
                                    <span class="text-xs font-semibold text-[#2C2523]" x-text="region.name"></span>
                                    <span class="text-[11px] text-[#6E625F]" x-text="region.macro_label"></span>
                                </button>
                            </template>
                        </div>
                    </div>

                    <button type="button"
                            wire:click="activateNationwideHighlight"
                            wire:loading.attr="disabled"
                            wire:target="activateNationwideHighlight"
                            class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-xs font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer shrink-0 disabled:opacity-60">
                        Ativar nesta praça
                    </button>
                </div>
            </div>
        @endif
    @endif
</section>
