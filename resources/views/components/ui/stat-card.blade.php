@props([
    'label' => '',
    'value' => '',
    'hint' => null,
    'accent' => 'default',
    'valueClass' => '',
])

@php
    $cardBorder = match ($accent) {
        'terracotta' => 'border-[#C25E38]/40 bg-[#FFFFFF]',
        'sage' => 'border-[#5A8F7B]/40 bg-[#FFFFFF]',
        default => 'border-[#EAE0DA] bg-[#FFFFFF]',
    };

    $resolvedValueColor = match ($accent) {
        'terracotta' => 'text-[#C25E38]',
        'sage' => 'text-[#5A8F7B]',
        default => 'text-[#2C2523]',
    };
@endphp

<article {{ $attributes->class(['rounded-2xl border p-5 shadow-sm', $cardBorder]) }}>
    <span class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
        {{ $label }}
    </span>
    <p class="mt-2 font-serif text-2xl font-semibold tabular-nums {{ $resolvedValueColor }} {{ $valueClass }}">
        {{ $value }}
    </p>
    @if (filled($hint))
        <p class="mt-1 text-xs text-[#6E625F] tabular-nums">{{ $hint }}</p>
    @endif
    @if (trim($slot) !== '')
        <div class="mt-2">{{ $slot }}</div>
    @endif
</article>

