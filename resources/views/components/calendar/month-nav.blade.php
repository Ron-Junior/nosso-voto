@props([
    'monthLabel',
    'monthOptions' => [],
    'yearOptions' => [],
    'prevAction' => 'previousMonth',
    'todayAction' => 'goToToday',
    'nextAction' => 'nextMonth',
    'monthModel' => 'calendarMonth',
    'yearModel' => 'calendarYear',
    'monthId' => 'calendar_month',
    'yearId' => 'calendar_year',
    'headingTag' => 'h2',
])

<div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4">
    <div class="flex flex-wrap items-center gap-2">
        <button type="button"
                wire:click="{{ $prevAction }}"
                aria-label="Mês anterior"
                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
            Mês Anterior
        </button>

        <button type="button"
                wire:click="{{ $todayAction }}"
                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:border-[#C25E38] transition-colors cursor-pointer">
            Hoje
        </button>

        <button type="button"
                wire:click="{{ $nextAction }}"
                aria-label="Próximo mês"
                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
            Próximo Mês
        </button>
    </div>

    <{{ $headingTag }} class="font-serif text-xl font-semibold text-[#2C2523]">
        {{ $monthLabel }}
    </{{ $headingTag }}>

    <div class="flex items-center gap-2">
        <label for="{{ $monthId }}" class="sr-only">Mês</label>
        <select id="{{ $monthId }}"
                wire:model.live="{{ $monthModel }}"
                class="rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:outline-none">
            @foreach ($monthOptions as $mNum => $mName)
                <option value="{{ $mNum }}">{{ $mName }}</option>
            @endforeach
        </select>

        <label for="{{ $yearId }}" class="sr-only">Ano</label>
        <select id="{{ $yearId }}"
                wire:model.live="{{ $yearModel }}"
                class="rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:outline-none">
            @foreach ($yearOptions as $yOption)
                <option value="{{ $yOption }}">{{ $yOption }}</option>
            @endforeach
        </select>
    </div>
</div>

