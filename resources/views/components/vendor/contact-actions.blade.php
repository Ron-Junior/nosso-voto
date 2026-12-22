@props([
    'vendor',
    'coupleWedding' => null,
    'categoryFilter' => '',
    'regionFilter' => '',
    'source' => 'card',
    'compact' => false,
])

@php
    $channels = $vendor->availableContactChannels();
    $queryBase = array_filter([
        'categoria' => filled($categoryFilter) ? trim((string) $categoryFilter) : null,
        'regiao' => filled($regionFilter) ? trim((string) $regionFilter) : null,
        'origem' => $source,
    ]);

    $hasInstagram = in_array(\App\Models\VendorContactClick::CHANNEL_INSTAGRAM, $channels, true);
    $instagramMessage = '';
    $instagramToast = '';

    if ($hasInstagram) {
        $instagramMessage = app(\App\Services\VendorContactService::class)->buildInitialMessage(
            $vendor,
            $coupleWedding,
            filled($categoryFilter) ? trim((string) $categoryFilter) : null,
            filled($regionFilter) ? trim((string) $regionFilter) : null,
        );
        $instagramToast = $coupleWedding?->publicProfileUrl() !== null
            ? 'Mensagem com o link do seu perfil copiada! Cole no Direct do Instagram.'
            : 'Mensagem inicial copiada! Cole no Direct do Instagram.';
    }
@endphp

@if (count($channels) > 0)
    <div {{ $attributes->class(['flex flex-col gap-2', $compact ? 'sm:flex-row' : '']) }}
         @if ($hasInstagram)
             x-data="{
                 igMessage: @js($instagramMessage),
                 igToast: @js($instagramToast),
             }"
         @endif>
        @foreach ($channels as $index => $channel)
            @php
                $isPrimary = $index === 0;
                $isWhatsapp = $channel === \App\Models\VendorContactClick::CHANNEL_WHATSAPP;
                $contactUrl = route('showcase.contact', array_merge([
                    'slug' => $vendor->slug,
                    'channel' => $channel,
                ], $queryBase));

                $buttonLabel = $isWhatsapp ? 'Conversar no WhatsApp' : 'Conversar no Instagram';

                if ($isPrimary) {
                    $buttonClasses = 'bg-[#C25E38] text-white hover:bg-[#A84D2B] shadow-sm';
                } elseif ($isWhatsapp) {
                    $buttonClasses = 'border border-[#5A8F7B]/30 bg-[#EBF3F0] text-[#5A8F7B] hover:bg-[#5A8F7B] hover:text-white';
                } else {
                    $buttonClasses = 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38]';
                }
            @endphp

            <a href="{{ $contactUrl }}"
               target="_blank"
               rel="noopener noreferrer"
               data-contact-channel="{{ $channel }}"
               data-contact-priority="{{ $isPrimary ? 'primary' : 'secondary' }}"
               @if ($isWhatsapp)
                   @click="$dispatch('vendor-contacted')"
               @else
                   @click="$dispatch('vendor-contacted'); if (typeof window.copyToClipboard === 'function') { window.copyToClipboard(igMessage, igToast); }"
               @endif
               class="inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2.5 min-h-[44px] text-sm font-semibold transition-colors {{ $compact ? 'flex-1' : 'w-full' }} {{ $buttonClasses }}">
                @if ($isWhatsapp)
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.625 9.75a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H8.25m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H12m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0h-.375m-13.5 3.01c0 1.6 1.123 2.994 2.707 3.227 1.087.16 2.185.283 3.293.369V21l4.184-4.183a1.14 1.14 0 0 1 .778-.332 48.294 48.294 0 0 0 5.83-.498c1.585-.233 2.708-1.626 2.708-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z" />
                    </svg>
                @else
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <rect x="3" y="3" width="18" height="18" rx="5" />
                        <circle cx="12" cy="12" r="4" />
                        <circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none" />
                    </svg>
                @endif
                <span>{{ $buttonLabel }}</span>
            </a>
        @endforeach
    </div>
@endif
