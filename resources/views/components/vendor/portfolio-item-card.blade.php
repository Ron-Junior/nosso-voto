@props([
    'item',
    'vendorName' => '',
    'mode' => 'public',
])

@php
    $isManage = $mode === 'manage';
    $imageUrl = $item->displayImageUrl();
    $alt = $item->caption ?: $vendorName;
    $cardClass = $isManage
        ? ($item->is_visible ? 'rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] overflow-hidden flex flex-col justify-between' : 'rounded-2xl border border-dashed border-[#EAE0DA] opacity-80 bg-[#FBF9F7] overflow-hidden flex flex-col justify-between')
        : 'rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] overflow-hidden flex flex-col justify-between';
    $dataAttr = $isManage ? 'data-portfolio-item-id' : 'data-public-portfolio-item-id';
@endphp

<article {{ $attributes->merge(['class' => $cardClass, $dataAttr => $item->id]) }}>
    <div>
        @if ($isManage)
            <div class="relative aspect-[4/3] w-full bg-[#FFFFFF] border-b border-[#EAE0DA] overflow-hidden">
                <img src="{{ $imageUrl }}"
                     alt="{{ $alt }}"
                     class="h-full w-full object-cover"
                     loading="lazy">

                @if ($item->isVideo())
                    <span class="absolute top-2.5 right-2.5 inline-flex items-center rounded-lg bg-[#2C2523]/80 px-2.5 py-1 text-[11px] font-semibold text-white">
                        Vídeo / Reel
                    </span>
                @elseif ($item->isCarousel())
                    <span class="absolute top-2.5 right-2.5 inline-flex items-center rounded-lg bg-[#2C2523]/80 px-2.5 py-1 text-[11px] font-semibold text-white">
                        Carrossel
                    </span>
                @endif
            </div>
        @else
            <button type="button"
                    @click="lightboxUrl = @js($imageUrl); lightboxCaption = @js($item->caption ?? $vendorName)"
                    class="relative block aspect-[4/3] w-full overflow-hidden bg-[#FFFFFF] border-b border-[#EAE0DA] cursor-zoom-in">
                <img src="{{ $imageUrl }}"
                     alt="{{ $alt }}"
                     class="h-full w-full object-cover"
                     loading="lazy">

                @if ($item->isVideo())
                    <span class="absolute top-2 right-2 inline-flex items-center rounded-lg bg-[#2C2523]/80 px-2 py-0.5 text-[10px] font-semibold text-white">
                        Vídeo / Reel
                    </span>
                @elseif ($item->isCarousel())
                    <span class="absolute top-2 right-2 inline-flex items-center rounded-lg bg-[#2C2523]/80 px-2 py-0.5 text-[10px] font-semibold text-white">
                        Carrossel
                    </span>
                @endif
            </button>
        @endif

        <div class="{{ $isManage ? 'p-4 space-y-2.5' : 'p-3 space-y-1.5' }}">
            @if ($isManage)
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="inline-flex items-center rounded-lg px-2 py-0.5 text-[11px] font-semibold {{ $item->isFromInstagram() ? 'bg-[#F9EBE6] text-[#C25E38]' : 'bg-[#FFFFFF] border border-[#EAE0DA] text-[#2C2523]' }}">
                        {{ $item->sourceLabel() }}
                    </span>
                    <span class="inline-flex items-center rounded-lg px-2 py-0.5 text-[11px] font-medium bg-[#FFFFFF] border border-[#EAE0DA] text-[#6E625F]">
                        {{ $item->mediaTypeLabel() }}
                    </span>
                    <span class="inline-flex items-center rounded-lg px-2 py-0.5 text-[11px] font-semibold {{ $item->is_visible ? 'bg-[#EBF3F0] text-[#5A8F7B]' : 'bg-[#FFFFFF] border border-[#EAE0DA] text-[#6E625F]' }}">
                        {{ $item->is_visible ? 'Visível' : 'Oculto' }}
                    </span>
                </div>
            @endif

            @if (filled($item->caption))
                <p class="{{ $isManage ? 'text-sm line-clamp-3' : 'text-xs' }} text-[#2C2523] leading-relaxed">
                    {{ $item->caption }}
                </p>
            @elseif ($isManage)
                <p class="text-xs text-[#6E625F]">Sem legenda cadastrada.</p>
            @endif

            @if (filled($item->permalink))
                <a href="{{ $item->permalink }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="inline-flex items-center {{ $isManage ? 'text-xs' : 'text-[11px]' }} font-semibold text-[#C25E38] hover:text-[#A84D2B] underline underline-offset-2">
                    Ver publicação original
                </a>
            @endif
        </div>
    </div>

    @if ($slot->isNotEmpty())
        <div class="p-3 border-t border-[#EAE0DA] bg-[#FFFFFF] flex flex-wrap items-center gap-2">
            {{ $slot }}
        </div>
    @endif
</article>

