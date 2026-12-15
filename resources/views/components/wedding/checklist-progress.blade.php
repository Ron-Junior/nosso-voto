@props([
    'percentage' => 0,
    'height' => 'h-2.5',
])

@php
    $clamped = min(100, max(0, (int) $percentage));
@endphp

<div {{ $attributes->class([$height, 'w-full overflow-hidden rounded-full bg-[#EAE0DA]/70']) }}>
    <div class="h-full rounded-full transition-all duration-300 {{ $clamped >= 100 ? 'bg-[#5A8F7B]' : 'bg-[#C25E38]' }}"
         style="width: {{ $clamped }}%"></div>
</div>

