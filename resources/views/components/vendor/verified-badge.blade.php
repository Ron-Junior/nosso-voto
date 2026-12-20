@props([
    'handle' => null,
    'url' => null,
    'size' => 'xs',
])

@php
    $sizeClasses = $size === 'sm'
        ? 'px-3 py-1.5 text-xs gap-1.5 min-h-[32px]'
        : 'px-2.5 py-0.5 text-[11px] gap-1';
    $iconClasses = $size === 'sm' ? 'h-4 w-4' : 'h-3.5 w-3.5';
    $baseClasses = "inline-flex items-center rounded-full bg-[#EBF3F0] font-semibold text-[#5A8F7B] {$sizeClasses}";
@endphp

@if (filled($url))
    <a href="{{ $url }}"
       target="_blank"
       rel="noopener noreferrer"
       data-verified-badge="true"
       {{ $attributes->merge(['class' => $baseClasses.' hover:bg-[#5A8F7B] hover:text-white transition-colors']) }}>
        <svg class="{{ $iconClasses }} shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M16.403 12.652a3 3 0 0 0 0-5.304 3 3 0 0 0-3.75-3.751 3 3 0 0 0-5.305 0 3 3 0 0 0-3.751 3.75 3 3 0 0 0 0 5.305 3 3 0 0 0 3.75 3.751 3 3 0 0 0 5.305 0 3 3 0 0 0 3.751-3.75Zm-2.546-4.46a.75.75 0 0 0-1.214-.883l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
        </svg>
        <span>Verificado</span>
        @if (filled($handle))
            <span class="opacity-60">•</span>
            <span>{{ $handle }}</span>
        @endif
    </a>
@else
    <span data-verified-badge="true" {{ $attributes->merge(['class' => $baseClasses]) }}>
        <svg class="{{ $iconClasses }} shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M16.403 12.652a3 3 0 0 0 0-5.304 3 3 0 0 0-3.75-3.751 3 3 0 0 0-5.305 0 3 3 0 0 0-3.751 3.75 3 3 0 0 0 0 5.305 3 3 0 0 0 3.75 3.751 3 3 0 0 0 5.305 0 3 3 0 0 0 3.751-3.75Zm-2.546-4.46a.75.75 0 0 0-1.214-.883l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
        </svg>
        <span>Verificado</span>
        @if (filled($handle))
            <span class="opacity-60">•</span>
            <span>{{ $handle }}</span>
        @endif
    </span>
@endif
