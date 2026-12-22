<div x-data="{ activeInspCat: $wire.entangle('inspirationCategoryFilter') }">
    @php
        $accessVendor = $this->accessVendor;
        $pinterestCountsByCategory = $this->pinterestCountsByCategory;
        $pinterestTotalCount = $this->pinterestTotalCount;
        $pinterestInspirations = $canViewPinterestInspirations ? $this->pinterestInspirations : collect();
        $allowedCategoryLabels = collect($allowedPinterestCategories)
            ->map(fn (string $cat): string => $inspirationCategoryLabels[$cat] ?? $cat)
            ->values();
    @endphp

    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5" aria-label="Mural de inspirações do Pinterest">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                    {{ $isCerimonialista ? 'Visão Consolidada • Mural de Inspirações' : 'Mural de Inspirações • Pinterest' }}
                </p>
                <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                    {{ $isCerimonialista ? 'Inspirações do Casamento (Todas as Categorias)' : 'Inspirações da Noiva para '.$accessVendor->categoryLabel() }}
                </h2>
                <p class="text-sm text-[#6E625F]">
                    @if ($isCerimonialista)
                        Visão consolidada de todas as 10 categorias de inspiração salvas pelo casal para o grande dia.
                    @else
                        Referências de
                        @foreach ($allowedCategoryLabels as $index => $label)@if ($index > 0){{ $loop->last ? ' e ' : ', ' }}@endif<strong class="font-medium text-[#2C2523]">{{ $label }}</strong>@endforeach
                        salvas para o grande dia.
                    @endif
                </p>
            </div>

            <div class="inline-flex items-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 text-xs font-semibold tabular-nums text-[#2C2523] shrink-0">
                {{ $pinterestTotalCount }} {{ $pinterestTotalCount === 1 ? 'referência salva' : 'referências salvas' }}
            </div>
        </div>

        @if (! $accessVendor->is_pinterest_authorized)
            <div class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-6 text-center space-y-2">
                <p class="font-serif text-base font-semibold text-[#2C2523]">
                    Acesso às inspirações não autorizado no momento
                </p>
                <p class="text-sm text-[#6E625F] max-w-md mx-auto">
                    Os noivos ainda não liberaram ou pausaram temporariamente a visualização das inspirações do Pinterest para este link.
                </p>
            </div>
        @elseif ($requiresPinterestUnlock)
            <div data-pinterest-paywall
                 class="rounded-2xl border border-[#C25E38]/40 bg-[#F9EBE6]/50 p-6 space-y-4">
                <div class="space-y-2">
                    <span class="inline-flex items-center rounded-lg bg-[#FFFFFF] border border-[#C25E38]/30 px-2.5 py-1 text-xs font-semibold text-[#C25E38]">
                        Desbloqueio de Inspirações Ativo
                    </span>
                    <h3 class="font-serif text-lg font-semibold text-[#2C2523]">
                        {{ $pinterestTotalCount }} {{ $pinterestTotalCount === 1 ? 'referência pronta' : 'referências prontas' }} para você visualizar
                    </h3>
                    <p class="text-sm text-[#6E625F]">
                        A noiva salvou referências visuais e observações específicas para este casamento. Desbloqueie este mural para acessar os links das referências e pastas.
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    @foreach ($allowedPinterestCategories as $allowedCat)
                        <span class="inline-flex items-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-1.5 text-xs font-semibold tabular-nums text-[#2C2523]">
                            {{ $inspirationCategoryLabels[$allowedCat] ?? $allowedCat }}: {{ $pinterestCountsByCategory[$allowedCat] ?? 0 }}
                        </span>
                    @endforeach
                </div>

                <div>
                    <button type="button"
                            wire:click="unlockPinterestMoodboard"
                            wire:loading.attr="disabled"
                            wire:target="unlockPinterestMoodboard"
                            class="w-full sm:w-auto inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-3 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                        <span wire:loading.remove wire:target="unlockPinterestMoodboard">Desbloquear Inspirações do Pinterest</span>
                        <span wire:loading wire:target="unlockPinterestMoodboard">Desbloqueando...</span>
                    </button>
                </div>
            </div>
        @elseif ($canViewPinterestInspirations)
            @if (count($allowedPinterestCategories) > 1)
                <div class="flex items-center gap-2 overflow-x-auto pb-1 sm:flex-wrap sm:overflow-visible sm:pb-0">
                    <button type="button"
                            @click="activeInspCat = 'all'"
                            wire:click="selectInspirationCategory('all')"
                            :class="activeInspCat === 'all' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F] hover:border-[#C25E38] hover:text-[#C25E38]'"
                            class="inline-flex shrink-0 whitespace-nowrap items-center gap-1.5 rounded-xl px-3.5 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer">
                        <span>Todas</span>
                        <span class="tabular-nums">({{ $pinterestTotalCount }})</span>
                    </button>

                    @foreach ($allowedPinterestCategories as $allowedCat)
                        <button type="button"
                                @click="activeInspCat = '{{ $allowedCat }}'"
                                wire:click="selectInspirationCategory('{{ $allowedCat }}')"
                                :class="activeInspCat === '{{ $allowedCat }}' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F] hover:border-[#C25E38] hover:text-[#C25E38]'"
                                class="inline-flex shrink-0 whitespace-nowrap items-center gap-1.5 rounded-xl px-3.5 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer">
                            <span>{{ $inspirationCategoryLabels[$allowedCat] ?? $allowedCat }}</span>
                            <span class="tabular-nums">({{ $pinterestCountsByCategory[$allowedCat] ?? 0 }})</span>
                        </button>
                    @endforeach
                </div>
            @endif

            <div wire:loading.class="opacity-60 transition-opacity" wire:target="selectInspirationCategory">
                @if ($pinterestInspirations->isEmpty())
                    <div class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-6 text-center space-y-1.5">
                        <p class="font-serif text-base font-semibold text-[#2C2523]">
                            Nenhuma referência salva nesta especialidade ainda
                        </p>
                        <p class="text-sm text-[#6E625F]">
                            Assim que a noiva salvar referências ou pastas do Pinterest para este tema, eles aparecerão aqui automaticamente.
                        </p>
                    </div>
                @else
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($pinterestInspirations as $inspiration)
                            <article wire:key="vendor-inspiration-{{ $inspiration->id }}"
                                     class="flex flex-col rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] overflow-hidden">
                                @if (filled($inspiration->image_url))
                                    <div class="aspect-[4/3] w-full overflow-hidden bg-[#FFFFFF] border-b border-[#EAE0DA]">
                                        <img src="{{ $inspiration->image_url }}"
                                             alt="{{ $inspiration->title }}"
                                             loading="lazy"
                                             referrerpolicy="no-referrer"
                                             class="h-full w-full object-cover">
                                    </div>
                                @else
                                    <div class="aspect-[4/3] w-full bg-[#FFFFFF] border-b border-[#EAE0DA] flex flex-col items-center justify-center gap-2 px-4 text-center">
                                        <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#F9EBE6] text-[#C25E38]">
                                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                                            </svg>
                                        </div>
                                        <p class="text-xs font-medium text-[#6E625F]">Capa sendo carregada...</p>
                                    </div>
                                @endif

                                <div class="flex-1 p-4 flex flex-col justify-between gap-3">
                                    <div class="space-y-2">
                                        @php
                                            $itemCategoryLabels = $inspiration->categoryLabelsList();
                                            $specialtyBadgeLabels = [];
                                            $complementaryBadgeLabels = [];
                                            foreach ($itemCategoryLabels as $catSlug => $catLabel) {
                                                if (in_array($catSlug, $allowedPinterestCategories, true)) {
                                                    $specialtyBadgeLabels[$catSlug] = $catLabel;
                                                } else {
                                                    $complementaryBadgeLabels[$catSlug] = $catLabel;
                                                }
                                            }
                                        @endphp
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            @foreach ($specialtyBadgeLabels as $catLabel)
                                                <span class="inline-flex items-center rounded-lg bg-[#F9EBE6] px-2.5 py-1 text-xs font-semibold text-[#C25E38]">
                                                    {{ $catLabel }}
                                                </span>
                                            @endforeach
                                            @foreach ($complementaryBadgeLabels as $catLabel)
                                                <span class="inline-flex items-center rounded-lg border border-[#EAE0DA] bg-[#FFFFFF] px-2.5 py-1 text-xs font-medium text-[#6E625F]">
                                                    {{ $catLabel }}
                                                </span>
                                            @endforeach
                                            <span class="inline-flex items-center rounded-lg border border-[#EAE0DA] bg-[#FFFFFF] px-2.5 py-1 text-xs font-medium text-[#2C2523]">
                                                {{ $inspiration->typeLabel() }}
                                            </span>
                                        </div>

                                        <h3 class="font-serif text-base font-semibold text-[#2C2523]">
                                            {{ $inspiration->title }}
                                        </h3>

                                        @if (filled($inspiration->bride_notes))
                                            <p class="rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] p-3 text-sm text-[#6E625F] leading-relaxed">
                                                {{ $inspiration->bride_notes }}
                                            </p>
                                        @endif
                                    </div>

                                    <a href="{{ $inspiration->pinterest_url }}"
                                       target="_blank"
                                       rel="noopener noreferrer"
                                       class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-4 py-2.5 min-h-[44px] text-xs font-semibold text-white hover:bg-[#A84D2B] transition-colors">
                                        Abrir no Pinterest
                                    </a>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    </section>
</div>

