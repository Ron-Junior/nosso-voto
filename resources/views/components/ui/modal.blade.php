@props([
    'title' => '',
    'subtitle' => null,
    'maxWidth' => '2xl',
    'closeAction' => 'close',
    'titleId' => null,
    'zIndex' => 'z-50',
])

@php
    $widths = [
        'md' => 'sm:max-w-md',
        'lg' => 'sm:max-w-lg',
        'xl' => 'sm:max-w-xl',
        '2xl' => 'sm:max-w-2xl',
        '3xl' => 'sm:max-w-3xl',
    ];
    $widthClass = $widths[$maxWidth] ?? $widths['2xl'];
    $headingId = $titleId ?? 'modal-title-'.md5((string) $title);
@endphp

<div @keydown.escape.window="$wire.{{ $closeAction }}()"
     @click.self="$wire.{{ $closeAction }}()"
     class="fixed inset-0 {{ $zIndex }} flex items-end sm:items-center justify-center bg-[#2C2523]/50 p-0 sm:p-4"
     role="dialog"
     aria-modal="true"
     aria-labelledby="{{ $headingId }}">
    <div {{ $attributes->class(['w-full', $widthClass, 'max-h-[90vh] overflow-y-auto rounded-t-3xl sm:rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-xl space-y-5']) }}>
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 id="{{ $headingId }}" class="font-serif text-xl font-semibold text-[#2C2523]">
                    {{ $title }}
                </h2>
                @if (filled($subtitle))
                    <p class="mt-1 text-xs text-[#6E625F]">{{ $subtitle }}</p>
                @endif
            </div>

            <button type="button"
                    wire:click="{{ $closeAction }}"
                    aria-label="Fechar janela"
                    class="inline-flex shrink-0 min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-[#EAE0DA] text-[#6E625F] hover:text-[#2C2523] transition-colors cursor-pointer">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        {{ $slot }}

        @isset($footer)
            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-2">
                {{ $footer }}
            </div>
        @endisset
    </div>
</div>

