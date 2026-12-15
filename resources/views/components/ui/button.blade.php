@props([
    'variant' => 'primary',
    'type' => 'button',
    'loadingText' => null,
])

@php
    $variantClasses = match ($variant) {
        'secondary' => 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38]',
        'outline-terracotta' => 'border border-[#C25E38] bg-[#F9EBE6] text-[#C25E38] hover:bg-[#C25E38] hover:text-white',
        'ghost' => 'border border-transparent bg-transparent text-[#6E625F] hover:bg-[#FBF9F7] hover:text-[#2C2523]',
        'danger' => 'border border-red-200 bg-red-50 text-red-700 hover:bg-red-100',
        default => 'bg-[#C25E38] text-white hover:bg-[#A84D2B]',
    };

    $target = $attributes->wire('target')->value() ?? $attributes->get('wire:target');
@endphp

<button type="{{ $type }}"
        {!! $target ? 'wire:loading.attr="disabled"' : '' !!}
        {{ $attributes->class(['inline-flex items-center justify-center rounded-xl px-5 py-2.5 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait', $variantClasses]) }}>
    @if ($target && filled($loadingText))
        <span wire:loading.remove wire:target="{{ $target }}">{{ $slot }}</span>
        <span wire:loading wire:target="{{ $target }}">{{ $loadingText }}</span>
    @else
        {{ $slot }}
    @endif
</button>

