@props([
    'vendor',
    'isLinked' => false,
    'canLinkVendors' => false,
    'isGuest' => false,
    'categoryFilter' => '',
    'activeRegionSlug' => '',
    'activeRegionName' => null,
    'showHighlightBadge' => true,
    'portfolioPreviewItems' => null,
    'portfolioCount' => null,
])

@php
    $normalizedRegionSlug = trim((string) $activeRegionSlug);
    $isHighlighted = $showHighlightBadge && $vendor->hasActiveHighlightInFilteredRegion($normalizedRegionSlug !== '' ? $normalizedRegionSlug : null);
    $highlightLabel = $normalizedRegionSlug !== '' && filled($activeRegionName)
        ? 'Destaque em '.$activeRegionName
        : 'Destaque Regional';

    $regionNames = $vendor->serviceRegionNames();
    if ($normalizedRegionSlug !== '' && isset($regionNames[$normalizedRegionSlug])) {
        $activeRegionLabel = $regionNames[$normalizedRegionSlug];
        unset($regionNames[$normalizedRegionSlug]);
        $regionNames = [$normalizedRegionSlug => $activeRegionLabel] + $regionNames;
    }

    $displayedRegions = array_slice($regionNames, 0, 3, true);
    $extraRegionsCount = max(0, count($regionNames) - count($displayedRegions));

    $whatsappUrl = $vendor->whatsappUrl();
    $isVerified = $vendor->isVerified();
    $officialHandle = $isVerified ? $vendor->officialInstagramHandle() : null;
    $previewItems = $isVerified ? ($portfolioPreviewItems ?? collect()) : collect();
    $resolvedPortfolioCount = $isVerified
        ? (int) ($portfolioCount ?? ($previewItems->first()?->total_visible_count ?? $vendor->visible_portfolio_items_count ?? $previewItems->count()))
        : 0;
@endphp

<article {{ $attributes->merge([
    'data-vendor-id' => $vendor->id,
    'data-highlight' => $isHighlighted ? 'true' : 'false',
    'class' => 'rounded-2xl border '.($isHighlighted ? 'border-[#C25E38]/40 shadow-sm' : 'border-[#EAE0DA]').' bg-[#FFFFFF] overflow-hidden flex flex-col justify-between',
]) }}>
    <div>
        @if (filled($vendor->cover_image_url))
            <div class="aspect-[16/9] w-full bg-[#FBF9F7] border-b border-[#EAE0DA] overflow-hidden">
                <img src="{{ $vendor->cover_image_url }}"
                     alt="{{ $vendor->business_name }}"
                     class="h-full w-full object-cover"
                     loading="lazy">
            </div>
        @endif

        <div class="p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs font-medium text-[#6E625F]">
                    Sede: {{ $vendor->city }} - {{ $vendor->state }}
                </span>

                @if ($isHighlighted)
                    <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-2.5 py-1 text-[11px] font-semibold text-[#C25E38]">
                        {{ $highlightLabel }}
                    </span>
                @endif
            </div>

            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="font-serif text-lg font-semibold text-[#2C2523]">
                        {{ $vendor->business_name }}
                    </h3>
                    @if ($isVerified)
                        <x-vendor.verified-badge :handle="$officialHandle" size="xs" />
                    @endif
                </div>

                @if ($vendor->price_from !== null)
                    <p class="text-xs font-medium text-[#6E625F] tabular-nums">
                        A partir de <strong class="text-[#2C2523]">R$ {{ number_format((float) $vendor->price_from, 2, ',', '.') }}</strong>
                    </p>
                @endif
            </div>

            {{-- All Areas / Categories --}}
            <div class="flex flex-wrap gap-1.5">
                @foreach ($vendor->categoryLabelsList() as $catSlug => $catLabel)
                    <span class="inline-flex items-center rounded-lg px-2.5 py-1 text-[11px] font-semibold {{ $catSlug === $vendor->category ? 'bg-[#F9EBE6] text-[#C25E38]' : 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#6E625F]' }}">
                        {{ $catLabel }}
                    </span>
                @endforeach
            </div>

            {{-- Service Regions & Nationwide Badge --}}
            @if ($vendor->serves_nationwide || count($displayedRegions) > 0)
                <div class="flex flex-wrap gap-1.5">
                    @if ($vendor->serves_nationwide)
                        <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B]">
                            Atende todo o Brasil
                        </span>
                    @endif

                    @foreach ($displayedRegions as $regSlug => $regName)
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-medium {{ $regSlug === $normalizedRegionSlug ? 'bg-[#F9EBE6]/80 text-[#C25E38] border border-[#C25E38]/30' : 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#6E625F]' }}">
                            {{ $regName }}
                        </span>
                    @endforeach

                    @if ($extraRegionsCount > 0)
                        <span class="inline-flex items-center rounded-full bg-[#FBF9F7] border border-[#EAE0DA] px-2 py-0.5 text-[11px] font-medium text-[#6E625F] tabular-nums">
                            +{{ $extraRegionsCount }} {{ $extraRegionsCount === 1 ? 'região' : 'regiões' }}
                        </span>
                    @endif
                </div>
            @endif

            @if (filled($vendor->description))
                <p class="text-sm text-[#6E625F] leading-relaxed line-clamp-3">
                    {{ $vendor->description }}
                </p>
            @endif

            @if ($isVerified && $resolvedPortfolioCount > 0)
                <div class="pt-1 space-y-2">
                    <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B] tabular-nums">
                        Portfólio • {{ $resolvedPortfolioCount }} {{ $resolvedPortfolioCount === 1 ? 'foto' : 'fotos' }}
                    </span>

                    <div class="grid grid-cols-3 gap-1.5">
                        @foreach ($previewItems as $previewItem)
                            <div class="aspect-square overflow-hidden rounded-lg border border-[#EAE0DA] bg-[#FBF9F7]">
                                <img src="{{ $previewItem->displayImageUrl() }}"
                                     alt="{{ $previewItem->caption ?: $vendor->business_name }}"
                                     class="h-full w-full object-cover"
                                     loading="lazy">
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="px-5 pb-5 pt-3 border-t border-[#EAE0DA] space-y-2.5">
        @if ($canLinkVendors)
            @if ($isLinked)
                <div class="flex items-center justify-between gap-2">
                    <span class="inline-flex flex-1 items-center justify-center rounded-xl bg-[#EBF3F0] px-3 py-2.5 min-h-[44px] text-xs font-semibold text-[#5A8F7B]">
                        Vinculado ao Casamento
                    </span>
                    <a href="{{ route('dashboard') }}"
                       wire:navigate
                       class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                        Ver no Painel
                    </a>
                </div>
            @else
                <button type="button"
                        wire:click="linkVendorToWedding({{ $vendor->id }})"
                        wire:loading.attr="disabled"
                        wire:target="linkVendorToWedding({{ $vendor->id }})"
                        class="w-full inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                    <span wire:loading.remove wire:target="linkVendorToWedding({{ $vendor->id }})">Vincular ao Meu Casamento</span>
                    <span wire:loading wire:target="linkVendorToWedding({{ $vendor->id }})">Vinculando...</span>
                </button>
            @endif
        @elseif ($isGuest)
            <a href="{{ route('login') }}"
               class="w-full inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors">
                Entrar para Vincular
            </a>
        @endif

        <div class="flex flex-wrap gap-2">
            <button type="button"
                    @click="$dispatch('open-vendor-details', { vendorProfileId: {{ $vendor->id }}, preferredCategory: @js($categoryFilter), activeRegionSlug: @js($normalizedRegionSlug) })"
                    class="flex-1 inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                {{ $isVerified && $resolvedPortfolioCount > 0 ? 'Ver Perfil e Portfólio' : 'Ver Perfil' }}
            </button>

            @if ($whatsappUrl !== null)
                <a href="{{ $whatsappUrl }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="inline-flex items-center justify-center rounded-xl border border-[#5A8F7B]/30 bg-[#EBF3F0] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#5A8F7B] hover:bg-[#5A8F7B] hover:text-white transition-colors">
                    WhatsApp
                </a>
            @endif
        </div>
    </div>
</article>
