<div>
    @php
        $selectedVendor = $this->selectedVendor;
    @endphp
    @if ($selectedVendor !== null)
        @php
            $isSelectedLinked = $this->isLinkedToCoupleWedding;
            $selectedCoupleWedding = $this->coupleWedding;
            $selectedIsVerified = $selectedVendor->isVerified();
            $selectedHasPortfolio = $selectedVendor->canDisplayPublicPortfolio();
            $selectedPortfolioItems = $selectedHasPortfolio ? $selectedVendor->visiblePortfolioItems : collect();
            $normalizedRegionSlug = trim($activeRegionSlug);
            $hasRegionalHighlight = $showcaseHighlightsEnabled && $selectedVendor->hasActiveRegionalHighlight($normalizedRegionSlug !== '' ? $normalizedRegionSlug : null);
            $activeRegionName = $normalizedRegionSlug !== '' ? \App\Support\BrazilRegions::name($normalizedRegionSlug) : null;
            $highlightBadgeLabel = $activeRegionName !== null ? 'Destaque em '.$activeRegionName : 'Destaque Regional';
            $serviceRegionNames = $selectedVendor->serviceRegionNames();
            $vendorSubtitle = 'Sede: '.$selectedVendor->city.' - '.$selectedVendor->state;
        @endphp
        <div x-data="{ lightboxUrl: null, lightboxCaption: '' }">
            <x-ui.modal :title="$selectedVendor->business_name"
                        :subtitle="$vendorSubtitle"
                        :max-width="$selectedHasPortfolio && $selectedPortfolioItems->isNotEmpty() ? '2xl' : 'xl'"
                        close-action="close"
                        title-id="showcase-vendor-modal-title">
                @if ($selectedIsVerified || $hasRegionalHighlight)
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($selectedIsVerified)
                            <x-vendor.verified-badge :handle="$selectedVendor->officialInstagramHandle()" :url="$selectedVendor->instagramProfileUrl()" size="sm" />
                        @endif
                        @if ($hasRegionalHighlight)
                            <x-ui.badge variant="terracotta" size="xs" class="rounded-full">
                                {{ $highlightBadgeLabel }}
                            </x-ui.badge>
                        @endif
                    </div>
                @endif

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

                <div class="space-y-2">
                    <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Regiões de Atendimento</p>
                    <div class="flex flex-wrap gap-1.5">
                        @if ($selectedVendor->serves_nationwide)
                            <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-2.5 py-1 text-xs font-semibold text-[#5A8F7B]">
                                Atende todo o Brasil (Destination Wedding)
                            </span>
                        @endif

                        @foreach ($serviceRegionNames as $regSlug => $regName)
                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium {{ $regSlug === $normalizedRegionSlug ? 'bg-[#F9EBE6] text-[#C25E38]' : 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#2C2523]' }}">
                                {{ $regName }}
                            </span>
                        @endforeach
                    </div>
                    <p class="text-xs text-[#6E625F]">
                        Cidade-base (sede): <span class="font-medium text-[#2C2523]">{{ $selectedVendor->city }} - {{ $selectedVendor->state }}</span>
                    </p>
                </div>

                @if (filled($selectedVendor->description))
                    <div class="space-y-1">
                        <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Sobre o Trabalho</p>
                        <p class="text-sm text-[#2C2523] leading-relaxed">
                            {{ $selectedVendor->description }}
                        </p>
                    </div>
                @endif

                @if ($selectedHasPortfolio)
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
                                    <x-vendor.portfolio-item-card
                                        wire:key="public-portfolio-item-{{ $portfolioItem->id }}"
                                        :item="$portfolioItem"
                                        :vendor-name="$selectedVendor->business_name"
                                        mode="public" />
                                @endforeach
                            </div>
                        @else
                            <div class="rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-4 text-xs text-[#6E625F]">
                                Este fornecedor ainda não publicou fotos visíveis no portfólio.
                            </div>
                        @endif
                    </div>
                @endif

                <div class="pt-3 border-t border-[#EAE0DA] space-y-2.5"
                     x-data="{ contacted: false }"
                     @vendor-contacted="contacted = true">
                    <x-vendor.contact-actions
                        :vendor="$selectedVendor"
                        :couple-wedding="$selectedCoupleWedding"
                        :category-filter="$preferredCategory"
                        :region-filter="$normalizedRegionSlug"
                        source="detail"
                        :compact="true" />

                    @if ($this->canLinkVendors && ! $isSelectedLinked)
                        <div x-cloak
                             x-show="contacted"
                             class="rounded-xl border border-[#C25E38]/30 bg-[#F9EBE6]/70 px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-medium text-[#2C2523]">Iniciou conversa?</span>
                            <button type="button"
                                    wire:click="linkVendorToWedding"
                                    wire:loading.attr="disabled"
                                    wire:target="linkVendorToWedding"
                                    class="inline-flex items-center justify-center rounded-lg bg-[#C25E38] px-3.5 py-2 min-h-[40px] text-xs font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60">
                                Salvar em Em orçamento
                            </button>
                        </div>
                    @endif

                    <div class="flex flex-col sm:flex-row gap-2.5">
                        @if ($this->canLinkVendors)
                            @if ($isSelectedLinked)
                                <a href="{{ route('dashboard') }}"
                                   wire:navigate
                                   class="inline-flex flex-1 items-center justify-center rounded-xl bg-[#EBF3F0] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#5A8F7B] hover:bg-[#5A8F7B] hover:text-white transition-colors">
                                    Em orçamento • Ver no Painel
                                </a>
                            @else
                                <button x-show="!contacted"
                                        type="button"
                                        wire:click="linkVendorToWedding"
                                        wire:loading.attr="disabled"
                                        wire:target="linkVendorToWedding"
                                        class="inline-flex flex-1 items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#6E625F] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer disabled:opacity-60">
                                    Salvar em Em orçamento
                                </button>
                            @endif
                        @endif

                        <button type="button"
                                wire:click="close"
                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] cursor-pointer">
                            Fechar
                        </button>
                    </div>
                </div>
            </x-ui.modal>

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
