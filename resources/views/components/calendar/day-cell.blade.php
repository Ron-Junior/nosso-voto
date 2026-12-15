@props([
    'cell',
    'selectAction' => 'selectDate',
    'defaultBg' => null,
    'badgeActive' => false,
])

@php
    $cellDate = $cell['date'];
    $idleBg = $defaultBg ?? ($cell['isCurrentMonth'] ? 'bg-[#FFFFFF] hover:bg-[#FBF9F7]' : 'bg-[#FBF9F7]/50 text-[#6E625F]/70');
    $badgeClass = $badgeActive
        ? 'bg-[#C25E38] text-white'
        : ($cell['isCurrentMonth'] ? 'text-[#2C2523]' : 'text-[#6E625F]/60');
@endphp

<button type="button"
        @if ($cell['isCurrentMonth'])
            @click="activeDate = '{{ $cellDate }}'"
        @else
            wire:click="{{ $selectAction }}('{{ $cellDate }}')"
        @endif
        data-calendar-date="{{ $cellDate }}"
        :class="activeDate === '{{ $cellDate }}' ? 'bg-[#F9EBE6]/70 ring-2 ring-inset ring-[#C25E38]' : @js($idleBg)"
        {{ $attributes->merge(['class' => 'group relative flex flex-col items-stretch justify-between p-1.5 sm:p-2 min-h-[56px] lg:min-h-[118px] text-left transition-colors cursor-pointer '.($cell['isSelected'] ? 'bg-[#F9EBE6]/70 ring-2 ring-inset ring-[#C25E38]' : $idleBg)]) }}>
    <div class="flex items-center justify-between gap-1">
        <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-xs sm:text-sm font-semibold tabular-nums {{ $badgeClass }}">
            {{ $cell['day'] }}
        </span>

        @isset($topRight)
            {{ $topRight }}
        @endisset
    </div>

    {{ $slot }}
</button>

