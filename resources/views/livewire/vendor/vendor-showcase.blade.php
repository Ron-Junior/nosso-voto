<div class="space-y-6"
     x-data="{
         regionQuery: @js($activeRegionName ? ($cityContext !== '' ? $cityContext . ' — ' . $activeRegionName : $activeRegionName) : ''),
         regionOpen: false,
         regionResults: [],
         activeSlug: @entangle('regionFilter'),
         activeCity: @entangle('cityContext'),
         init() {
             this.refreshRegionResults();
             this.$watch('activeSlug', (slug) => this.syncInputFromState(slug, this.activeCity));
             this.$watch('activeCity', (city) => this.syncInputFromState(this.activeSlug, city));
         },
         syncInputFromState(slug, city) {
             if (!slug) {
                 this.regionQuery = '';
                 this.refreshRegionResults();
                 return;
             }
             const list = window.BRAZIL_SERVICE_REGIONS || [];
             const found = list.find((r) => r.slug === slug);
             if (!found) {
                 this.regionQuery = '';
                 return;
             }
             this.regionQuery = city ? `${city} — ${found.name}` : found.name;
         },
         refreshRegionResults() {
             if (typeof window.searchBrazilRegions !== 'function') {
                 this.regionResults = [];
                 return;
             }
             const raw = String(this.regionQuery || '');
             const query = raw.includes(' — ') ? '' : raw;
             this.regionResults = window.searchBrazilRegions(query, 14);
         },
         openRegionDropdown() {
             this.regionOpen = true;
             this.refreshRegionResults();
         },
         chooseRegion(item) {
             this.regionQuery = item.city ? `${item.city} — ${item.regionName}` : item.regionName;
             this.regionOpen = false;
             $wire.selectRegion(item.slug, item.city || '');
         },
         clearRegion() {
             this.regionQuery = '';
             this.regionOpen = false;
             this.refreshRegionResults();
             $wire.clearRegionFilter();
         }
     }">
    {{-- Header & Unified Regional Filters --}}
    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
            <div class="space-y-1.5">
                <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-3 py-1 text-xs font-semibold text-[#C25E38]">
                    Vitrine por Regiões
                </span>
                <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-[#2C2523]">
                    Fornecedores para o seu casamento
                </h1>
                <p class="text-sm text-[#6E625F] max-w-2xl">
                    @if ($showcaseHighlightsEnabled)
                        Busque por região, polo ou cidade do seu casamento. Profissionais com destaque na praça escolhida aparecem no topo em rotação justa a cada visita.
                    @else
                        Busque por região, polo ou cidade do seu casamento e encontre profissionais disponíveis em rotação justa a cada visita.
                    @endif
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                @if ($preferredRegionSlug !== null && $preferredRegionName !== null)
                    <button type="button"
                            wire:click="applyCoupleRegion"
                            class="inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer">
                        Filtrar por {{ $preferredRegionName }}
                    </button>
                @endif

                @if ($activeRegionSlug !== '' || $categoryFilter !== '' || filled($search))
                    <button type="button"
                            wire:click="clearFilters"
                            class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                        Limpar filtros
                    </button>
                @endif
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12 pt-2 border-t border-[#EAE0DA]">
            {{-- Combobox Unificado: Onde será o seu casamento? --}}
            <div class="relative sm:col-span-2 lg:col-span-5" @click.outside="regionOpen = false">
                <label for="showcase_region_search" class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F] mb-1.5">
                    Onde será o seu casamento?
                </label>
                <div class="relative">
                    <input id="showcase_region_search"
                           type="text"
                           autocomplete="off"
                           x-model="regionQuery"
                           @focus="openRegionDropdown()"
                           @input="regionOpen = true; refreshRegionResults()"
                           @keydown.escape="regionOpen = false"
                           placeholder="Ex.: Campinas, Valinhos, Trancoso, Serra Gaúcha..."
                           class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] pl-3.5 pr-11 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">

                    <button type="button"
                            x-cloak
                            x-show="regionQuery !== '' || activeSlug !== ''"
                            @click="clearRegion()"
                            aria-label="Limpar região"
                            class="absolute right-1 top-1/2 -translate-y-1/2 inline-flex min-h-[40px] min-w-[40px] items-center justify-center rounded-lg text-[#6E625F] hover:text-[#C25E38] cursor-pointer">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                @if ($activeRegionName !== null)
                    <p class="mt-1.5 text-xs text-[#6E625F]">
                        @if ($cityContext !== '')
                            <span class="font-medium text-[#2C2523]">{{ $cityContext }}</span> → Polo <strong class="text-[#C25E38]">{{ $activeRegionName }}</strong>
                        @else
                            Exibindo polo <strong class="text-[#C25E38]">{{ $activeRegionName }}</strong>
                        @endif
                    </p>
                @endif

                <div x-cloak
                     x-show="regionOpen"
                     class="absolute left-0 right-0 z-30 mt-1.5 max-h-72 overflow-y-auto rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-1.5 shadow-lg">
                    <template x-if="regionResults.length === 0">
                        <div class="px-3.5 py-3 text-xs text-[#6E625F]">
                            Nenhuma região ou cidade encontrada. Tente outro termo.
                        </div>
                    </template>

                    <template x-for="item in regionResults" :key="item.type + ':' + item.slug + ':' + (item.city || '')">
                        <button type="button"
                                @click="chooseRegion(item)"
                                class="w-full flex items-center justify-between gap-3 rounded-xl px-3.5 py-2.5 min-h-[44px] text-left hover:bg-[#F9EBE6]/70 transition-colors cursor-pointer">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-[#2C2523] truncate"
                                   x-text="item.type === 'city' ? item.city : item.regionName"></p>
                                <p class="text-xs text-[#6E625F] truncate"
                                   x-text="item.type === 'city' ? ('Polo: ' + item.regionName) : item.macro_label"></p>
                            </div>
                            <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wider"
                                  :class="item.type === 'city' ? 'bg-[#EBF3F0] text-[#5A8F7B]' : 'bg-[#F9EBE6] text-[#C25E38]'"
                                  x-text="item.type === 'city' ? 'Cidade' : 'Polo'"></span>
                        </button>
                    </template>
                </div>
            </div>

            <div class="lg:col-span-3">
                <label for="showcase_category" class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F] mb-1.5">
                    Categoria / Área
                </label>
                <select id="showcase_category"
                        wire:model.live="categoryFilter"
                        class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                    <option value="">Todas as áreas</option>
                    @foreach ($categoryLabels as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-4">
                <label for="showcase_search" class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F] mb-1.5">
                    Buscar profissional
                </label>
                <input id="showcase_search"
                       type="search"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Nome, estilo ou cidade-sede..."
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
            </div>
        </div>
    </section>

    {{-- Banner Principal por Ciclo (Até 5 Vagas) --}}
    @if ($showcaseHighlightsEnabled)
        @island(name: 'showcase-banners')
        @php
            $activeBannerSubmissions = $this->activeBannerSubmissions;
            $islandLinkedVendorProfileIds = $this->linkedVendorProfileIds;
            $islandCoupleWedding = $this->coupleWedding;
            $islandUser = \Illuminate\Support\Facades\Auth::user();
            $islandCanLinkVendors = $islandUser !== null && ($islandUser->isCouple() || $islandUser->isAdmin());
            $islandCategoryFilter = $this->categoryFilter;
            $islandRegionFilter = $this->regionFilter;
        @endphp
        @if ($activeBannerSubmissions->isNotEmpty())
            @php
                $bannerCycle = $activeBannerSubmissions->first()->bannerCycle;
            @endphp
            <section class="rounded-2xl border border-[#C25E38]/30 bg-gradient-to-br from-[#F9EBE6]/70 via-[#FFFFFF] to-[#FBF9F7] p-5 sm:p-6 shadow-sm space-y-4"
                     aria-label="Banner principal regional"
                     x-data="{
                         activeSlide: 0,
                         total: {{ $activeBannerSubmissions->count() }},
                         prev() { this.activeSlide = (this.activeSlide - 1 + this.total) % this.total; },
                         next() { this.activeSlide = (this.activeSlide + 1) % this.total; }
                     }">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="space-y-0.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center rounded-full bg-[#C25E38] px-3 py-1 text-[11px] font-semibold uppercase tracking-wider text-white">
                                Banner Principal
                            </span>
                            <span class="text-xs font-semibold text-[#C25E38] tabular-nums">
                                {{ $activeBannerSubmissions->count() }} de {{ \App\Models\BannerCycle::HARD_MAX_SLOTS }} vagas em destaque
                            </span>
                        </div>
                        <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                            {{ $bannerCycle?->title ?? 'Destaques do Ciclo Atual' }}
                        </h2>
                        @if ($bannerCycle !== null)
                            <p class="text-xs text-[#6E625F]">
                                {{ $bannerCycle->regionName() }} • Ciclo vigente ({{ $bannerCycle->periodLabel() }})
                            </p>
                        @endif
                    </div>

                    @if ($activeBannerSubmissions->count() > 1)
                        <div class="flex items-center gap-2 sm:hidden">
                            <button type="button"
                                    @click="prev()"
                                    aria-label="Slide anterior"
                                    class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] text-[#2C2523] cursor-pointer">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                                </svg>
                            </button>
                            <span class="text-xs font-medium text-[#6E625F] tabular-nums" x-text="`${activeSlide + 1} / ${total}`"></span>
                            <button type="button"
                                    @click="next()"
                                    aria-label="Próximo slide"
                                    class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] text-[#2C2523] cursor-pointer">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                                </svg>
                            </button>
                        </div>
                    @endif
                </div>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($activeBannerSubmissions as $index => $submission)
                        @php
                            $bannerVendor = $submission->vendorProfile;
                            $isBannerVendorLinked = $bannerVendor !== null && in_array($bannerVendor->id, $islandLinkedVendorProfileIds, true);
                        @endphp
                        @if ($bannerVendor !== null)
                            <article wire:key="banner-slot-{{ $submission->id }}"
                                     :class="activeSlide === {{ $index }} ? 'block' : 'hidden sm:flex'"
                                     class="flex flex-col justify-between rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 shadow-sm space-y-3">
                                <div class="space-y-2.5">
                                    @if (filled($submission->banner_image_url))
                                        <div class="overflow-hidden rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] aspect-[16/9]">
                                            <img src="{{ $submission->banner_image_url }}"
                                                 alt="{{ $bannerVendor->business_name }}"
                                                 class="h-full w-full object-cover"
                                                 loading="lazy">
                                        </div>
                                    @endif

                                    <div class="flex items-center justify-between gap-2">
                                        <span class="inline-flex items-center rounded-lg bg-[#F9EBE6] px-2.5 py-1 text-[11px] font-semibold text-[#C25E38] tabular-nums">
                                            Vaga #{{ $submission->slot_number ?? ($index + 1) }}
                                        </span>
                                        <span class="text-xs text-[#6E625F]">
                                            Sede: {{ $bannerVendor->city }} - {{ $bannerVendor->state }}
                                        </span>
                                    </div>

                                    <div>
                                        <h3 class="font-serif text-lg font-semibold text-[#2C2523]">
                                            {{ $bannerVendor->business_name }}
                                        </h3>
                                        <p class="mt-1 text-sm font-medium text-[#C25E38]">
                                            {{ $submission->headline }}
                                        </p>
                                    </div>

                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($bannerVendor->categoryLabelsList() as $catSlug => $catLabel)
                                            <span class="inline-flex items-center rounded-lg bg-[#FBF9F7] border border-[#EAE0DA] px-2 py-0.5 text-[11px] font-medium text-[#2C2523]">
                                                {{ $catLabel }}
                                            </span>
                                        @endforeach
                                    </div>
                                </div>

                                <div class="pt-2 border-t border-[#EAE0DA] space-y-2"
                                     x-data="{ contacted: false }"
                                     @vendor-contacted="contacted = true">
                                    <x-vendor.contact-actions
                                        :vendor="$bannerVendor"
                                        :couple-wedding="$islandCoupleWedding"
                                        :category-filter="$islandCategoryFilter"
                                        :region-filter="$islandRegionFilter"
                                        source="banner" />

                                    @if ($islandCanLinkVendors)
                                        @if ($isBannerVendorLinked)
                                            <a href="{{ route('dashboard') }}"
                                               wire:navigate
                                               class="w-full inline-flex items-center justify-center rounded-xl bg-[#EBF3F0] px-3 py-2 min-h-[44px] text-xs font-semibold text-[#5A8F7B] hover:bg-[#5A8F7B] hover:text-white transition-colors">
                                                Em orçamento • Ver no Painel
                                            </a>
                                        @else
                                            <div x-cloak
                                                 x-show="contacted"
                                                 class="rounded-xl border border-[#C25E38]/30 bg-[#F9EBE6]/70 px-3 py-2 flex flex-wrap items-center justify-between gap-2">
                                                <span class="text-xs font-medium text-[#2C2523]">Iniciou conversa?</span>
                                                <button type="button"
                                                        wire:click="linkVendorToWedding({{ $bannerVendor->id }})"
                                                        wire:loading.attr="disabled"
                                                        wire:target="linkVendorToWedding({{ $bannerVendor->id }})"
                                                        class="inline-flex items-center justify-center rounded-lg bg-[#C25E38] px-3 py-1.5 min-h-[36px] text-xs font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60">
                                                    Salvar em Em orçamento
                                                </button>
                                            </div>
                                            <button x-show="!contacted"
                                                    type="button"
                                                    wire:click="linkVendorToWedding({{ $bannerVendor->id }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="linkVendorToWedding({{ $bannerVendor->id }})"
                                                    class="w-full inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2 min-h-[44px] text-xs font-medium text-[#6E625F] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer disabled:opacity-60">
                                                Salvar em Em orçamento
                                            </button>
                                        @endif
                                    @endif

                                    <button type="button"
                                            @click="$dispatch('open-vendor-details', { vendorProfileId: {{ $bannerVendor->id }}, preferredCategory: @js($islandCategoryFilter), activeRegionSlug: @js($islandRegionFilter) })"
                                            class="w-full inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                        Detalhes
                                    </button>
                                </div>
                            </article>
                        @endif
                    @endforeach
                </div>
            </section>
        @endif
        @endisland
    @endif

    {{-- Regional Showcase List --}}
    <section class="space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                    Profissionais Encontrados
                </h2>
                <p class="text-sm text-[#6E625F] tabular-nums">
                    {{ $vendors->total() }} {{ $vendors->total() === 1 ? 'fornecedor disponível' : 'fornecedores disponíveis' }}
                    @if ($categoryFilter !== '' && isset($categoryLabels[$categoryFilter]))
                        na área de <strong class="text-[#2C2523]">{{ $categoryLabels[$categoryFilter] }}</strong>
                    @endif
                    @if ($activeRegionName !== null)
                        em <strong class="text-[#2C2523]">{{ $activeRegionName }}</strong>
                    @endif
                </p>
            </div>
        </div>

        @if ($vendors->isEmpty())
            <div class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FFFFFF] p-8 text-center space-y-3">
                <p class="font-serif text-lg font-semibold text-[#2C2523]">
                    Nenhum fornecedor encontrado para estes filtros
                </p>
                <p class="text-sm text-[#6E625F]">
                    Tente ampliar a busca removendo o filtro de região ou categoria.
                </p>
                @if ($activeRegionSlug !== '' || $categoryFilter !== '' || filled($search))
                    <button type="button"
                            wire:click="clearFilters"
                            class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                        Mostrar Todos os Fornecedores
                    </button>
                @endif
            </div>
        @else
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($vendors as $vendor)
                    @php
                        $vendorPreviews = $portfolioPreviewsByVendorId->get($vendor->id, collect());
                        $vendorPortfolioCount = (int) ($vendorPreviews->first()?->total_visible_count ?? 0);
                    @endphp
                    <x-vendor.showcase-card
                        wire:key="showcase-vendor-{{ $vendor->id }}"
                        :vendor="$vendor"
                        :is-linked="in_array($vendor->id, $linkedVendorProfileIds, true)"
                        :can-link-vendors="$canLinkVendors"
                        :is-guest="$user === null"
                        :couple-wedding="$coupleWedding"
                        :category-filter="$categoryFilter"
                        :active-region-slug="$activeRegionSlug"
                        :active-region-name="$activeRegionName"
                        :show-highlight-badge="$showcaseHighlightsEnabled"
                        :portfolio-preview-items="$vendorPreviews"
                        :portfolio-count="$vendorPortfolioCount" />
                @endforeach
            </div>

            @if ($vendors->hasPages())
                <div class="pt-2">
                    {{ $vendors->links() }}
                </div>
            @endif
        @endif
    </section>

    <livewire:vendor.vendor-detail-modal
        :initial-vendor-id="$initialVendorId"
        :preferred-category="$categoryFilter"
        :active-region-slug="$activeRegionSlug" />
</div>
