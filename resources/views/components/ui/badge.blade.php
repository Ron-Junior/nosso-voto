@props([
    'variant' => 'neutral',
    'size' => 'sm',
])

@php
    $variantClasses = match ($variant) {
        'terracotta' => 'bg-[#F9EBE6] text-[#C25E38]',
        'sage' => 'bg-[#EBF3F0] text-[#5A8F7B]',
        'warning' => 'bg-amber-50 border border-amber-200 text-amber-800',
        'danger' => 'bg-red-50 border border-red-200 text-red-700',
        'dark' => 'bg-[#2C2523] text-white',
        default => 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#6E625F]',
    };

    $sizeClasses = match ($size) {
        'xs' => 'rounded-full px-2.5 py-0.5 text-[11px]',
        default => 'rounded-lg px-2.5 py-1 text-xs',
    };
@endphp

<span {{ $attributes->class(['inline-flex items-center font-semibold', $variantClasses, $sizeClasses]) }}>
    {{ $slot }}
</span>

