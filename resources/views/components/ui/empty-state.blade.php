@props([
    'title' => '',
    'description' => null,
])

<div {{ $attributes->class(['rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-6 text-center space-y-2']) }}>
    @if (filled($title))
        <p class="font-serif text-base font-semibold text-[#2C2523]">{{ $title }}</p>
    @endif
    @if (filled($description))
        <p class="text-sm text-[#6E625F]">{{ $description }}</p>
    @endif
    @if (trim($slot) !== '')
        <div class="pt-2">{{ $slot }}</div>
    @endif
</div>

