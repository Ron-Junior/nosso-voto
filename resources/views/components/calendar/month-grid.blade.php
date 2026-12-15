@props([
    'weekdays' => [],
])

<div class="overflow-hidden rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF]">
    <div class="grid grid-cols-7 border-b border-[#EAE0DA] bg-[#FBF9F7]">
        @foreach ($weekdays as $weekday)
            <div class="py-2.5 text-center text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                {{ $weekday }}
            </div>
        @endforeach
    </div>

    <div class="grid grid-cols-7 divide-x divide-y divide-[#EAE0DA]">
        {{ $slot }}
    </div>
</div>

