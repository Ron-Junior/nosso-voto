<div @keydown.escape.window="if ($wire.vendorId !== null) { $wire.close(); }">
    @php
        $selectedVendor = $this->selectedVendor;
    @endphp
    @if ($selectedVendor !== null)
        @php
            $isSelectedLinked = $this->isLinkedToCoupleWedding;
            $selectedWhatsappUrl = $selectedVendor->whatsappUrl();
            $selectedHasPaidPortfolio = $selectedVendor->hasActivePaidPortfolio();
            $selectedPortfolioItems = $selectedHasPaidPortfolio ? $selectedVendor->visiblePortfolioItems : collect();
        @endphp
        <div x-data="{ lightboxUrl: null, lightboxCaption: '' }"
             class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-[#2C2523]/50 p-0 sm:p-4"
             role="dialog"
             aria-modal="true"
             aria-labelledby="showcase-vendor-modal-title"
             @click.self="$wire.close()">
            <div class="w-full {{ $selectedHasPaidPortfolio && $selectedPortfolioItems->isNotEmpty() ? 'sm:max-w-2xl' : 'sm:max-w-xl' }} max-h-[90vh] overflow-y-auto rounded-t-3xl sm:rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-xl space-y-5">
                <div class="flex items-start justify-between gap-3">
                    <div class="space-y-1">
                        @if ($selectedVendor->hasActiveRegionalHighlight())
                            <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-2.5 py-0.5 text-[11px] font-semibold text-[#C25E38]">
                                Destaque Regional
                            </span>
                        @endif
                        <h2 id="showcase-vendor-modal-title" class="font-serif text-2xl font-semibold text-[#2C2523]">
                            {{ $selectedVendor->business_name }}
                        </h2>
                        <p class="text-xs text-[#6E625F]">
                            {{ $selectedVendor->city }} - {{ $selectedVendor->state }}
                            @if (filled($selectedVendor->instagram))
                                • {{ $selectedVendor->instagram }}
                            @endif
                        </p>
                    </div>

                    <button type="button"
                            wire:click="close"
                            aria-label="Fechar detalhes"
                            class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-[#EAE0DA] text-[#6E625F] hover:text-[#2C2523] cursor-pointer shrink-0">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                @if (filled($selectedVendor->cover_image_url))
                    <div class="overflow-hidden rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] aspect-[16/9]">
                        <img src="{{ $selectedVendor->cover_image_url }}"
                             alt="{{ $selectedVendor->business_name }}"
                             class="h-full w-full object-cover">
                    </div>
                @endif

                <div class="space-y-2">
                    <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Áreas de Atuação</p>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($selectedVendor->categoryLabelsList() as $catSlug => $catLabel)
                            <span class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-semibold {{ $catSlug === $selectedVendor->category ? 'bg-[#F9EBE6] text-[#C25E38]' : 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#2C2523]' }}">
                                {{ $catLabel }}
                            </span>
                        @endforeach
                    </div>
                </div>

                @if ($selectedVendor->price_from !== null)
                    <div class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 flex items-center justify-between">
                        <span class="text-sm text-[#6E625F]">Pacotes a partir de</span>
                        <span class="font-serif text-lg font-semibold tabular-nums text-[#2C2523]">
                            R$ {{ number_format((float) $selectedVendor->price_from, 2, ',', '.') }}
                        </span>
                    </div>
                @endif

                @if (filled($selectedVendor->description))
                    <div class="space-y-1">
                        <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Sobre o Trabalho</p>
                        <p class="text-sm text-[#2C2523] leading-relaxed">
                            {{ $selectedVendor->description }}
                        </p>
                    </div>
                @endif

                @if ($selectedHasPaidPortfolio)
                    <div data-portfolio-gallery class="space-y-3 pt-2 border-t border-[#EAE0DA]">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                                Portfólio de Trabalhos
                            </p>
                            <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B] tabular-nums">
                                {{ $selectedPortfolioItems->count() }} {{ $selectedPortfolioItems->count() === 1 ? 'registro' : 'registros' }}
                            </span>
                        </div>

                        @if ($selectedPortfolioItems->isNotEmpty())
                            <div class="grid gap-3 sm:grid-cols-2">
                                @foreach ($selectedPortfolioItems as $portfolioItem)
                                    <article wire:key="public-portfolio-item-{{ $portfolioItem->id }}"
                                             data-public-portfolio-item-id="{{ $portfolioItem->id }}"
                                             class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] overflow-hidden flex flex-col justify-between">
                                        <button type="button"
                                                @click="lightboxUrl = @js($portfolioItem->displayImageUrl()); lightboxCaption = @js($portfolioItem->caption ?? $selectedVendor->business_name)"
                                                class="relative block aspect-[4/3] w-full overflow-hidden bg-[#FFFFFF] border-b border-[#EAE0DA] cursor-zoom-in">
                                            <img src="{{ $portfolioItem->displayImageUrl() }}"
                                                 alt="{{ $portfolioItem->caption ?: $selectedVendor->business_name }}"
                                                 class="h-full w-full object-cover"
                                                 loading="lazy">

                                            @if ($portfolioItem->isVideo())
                                                <span class="absolute top-2 right-2 inline-flex items-center rounded-lg bg-[#2C2523]/80 px-2 py-0.5 text-[10px] font-semibold text-white">
                                                    Vídeo / Reel
                                                </span>
                                            @elseif ($portfolioItem->isCarousel())
                                                <span class="absolute top-2 right-2 inline-flex items-center rounded-lg bg-[#2C2523]/80 px-2 py-0.5 text-[10px] font-semibold text-white">
                                                    Carrossel
                                                </span>
                                            @endif
                                        </button>

                                        <div class="p-3 space-y-1.5">
                                            @if (filled($portfolioItem->caption))
                                                <p class="text-xs text-[#2C2523] leading-relaxed">
                                                    {{ $portfolioItem->caption }}
                                                </p>
                                            @endif

                                            @if (filled($portfolioItem->permalink))
                                                <a href="{{ $portfolioItem->permalink }}"
                                                   target="_blank"
                                                   rel="noopener noreferrer"
                                                   class="inline-flex items-center text-[11px] font-semibold text-[#C25E38] hover:text-[#A84D2B] underline underline-offset-2">
                                                    Ver publicação original
                                                </a>
                                            @endif
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        @else
                            <div class="rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-4 text-xs text-[#6E625F]">
                                Este fornecedor ainda não publicou fotos visíveis no portfólio.
                            </div>
                        @endif
                    </div>
                @endif

                <div class="pt-2 border-t border-[#EAE0DA] flex flex-col sm:flex-row gap-2.5">
                    @if ($this->canLinkVendors)
                        @if ($isSelectedLinked)
                            <span class="inline-flex flex-1 items-center justify-center rounded-xl bg-[#EBF3F0] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#5A8F7B]">
                                Vinculado ao Casamento
                            </span>
                        @else
                            <button type="button"
                                    wire:click="linkVendorToWedding"
                                    class="inline-flex flex-1 items-center justify-center rounded-xl bg-[#C25E38] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                                Vincular ao Meu Casamento
                            </button>
                        @endif
                    @endif

                    @if ($selectedWhatsappUrl !== null)
                        <a href="{{ $selectedWhatsappUrl }}"
                           target="_blank"
                           rel="noopener noreferrer"
                           class="inline-flex items-center justify-center rounded-xl border border-[#5A8F7B]/30 bg-[#EBF3F0] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#5A8F7B] hover:bg-[#5A8F7B] hover:text-white transition-colors">
                            Falar no WhatsApp
                        </a>
                    @endif

                    <button type="button"
                            wire:click="close"
                            class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] cursor-pointer">
                        Fechar
                    </button>
                </div>
            </div>

            <div x-cloak
                 x-show="lightboxUrl"
                 @click.self="lightboxUrl = null"
                 class="fixed inset-0 z-[60] flex items-center justify-center bg-[#2C2523]/80 p-4">
                <div class="relative w-full max-w-3xl rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 shadow-2xl space-y-3">
                    <div class="flex items-center justify-between gap-3">
                        <p x-text="lightboxCaption" class="text-sm font-medium text-[#2C2523] truncate"></p>
                        <button type="button"
                                @click="lightboxUrl = null"
                                aria-label="Fechar ampliação"
                                class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-[#EAE0DA] text-[#6E625F] hover:text-[#2C2523] cursor-pointer shrink-0">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div class="overflow-hidden rounded-xl bg-[#FBF9F7] max-h-[75vh] flex items-center justify-center">
                        <img :src="lightboxUrl" :alt="lightboxCaption" class="max-h-[75vh] w-auto object-contain">
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
