<div class="space-y-6"
     x-data="{
         closeEventModal() {
             $wire.showEventModal = false;
         }
     }"
     @keydown.escape.window="if ($wire.showEventModal) closeEventModal()">
    <x-toast :message="$statusMessage" />

    {{-- Header --}}
    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                        {{ $user->roleLabel() }}
                    </span>
                    <span class="text-[#EAE0DA]">•</span>
                    <span class="text-xs text-[#6E625F]">Planejamento do Casamento</span>
                </div>

                <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-[#2C2523]">
                    Calendário — {{ $wedding->coupleTitle() }}
                </h1>

                <div class="flex flex-wrap items-center gap-2.5 text-sm text-[#6E625F]">
                    @if ($wedding->wedding_date !== null)
                        <span class="inline-flex items-center gap-1.5 rounded-xl bg-[#F9EBE6] px-3 py-1.5 text-xs font-semibold text-[#C25E38] tabular-nums">
                            Grande Dia: {{ $wedding->wedding_date->format('d/m/Y') }}
                        </span>
                        @if ($daysUntilWedding !== null)
                            <span class="text-xs font-medium text-[#2C2523] tabular-nums">
                                @if ($daysUntilWedding > 1)
                                    Faltam {{ $daysUntilWedding }} dias
                                @elseif ($daysUntilWedding === 1)
                                    Falta 1 dia
                                @elseif ($daysUntilWedding === 0)
                                    É hoje! Grande Dia
                                @else
                                    Realizado há {{ abs($daysUntilWedding) }} {{ abs($daysUntilWedding) === 1 ? 'dia' : 'dias' }}
                                @endif
                            </span>
                        @endif
                    @else
                        <span class="inline-flex items-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3 py-1.5 text-xs font-medium text-[#6E625F]">
                            Data do Grande Dia a definir
                        </span>
                    @endif
                </div>
            </div>

            <div class="flex flex-col sm:flex-row flex-wrap gap-2.5 shrink-0">
                @if ($wedding->wedding_date !== null)
                    <button type="button"
                            wire:click="goToWeddingDate"
                            class="inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer">
                        Ir para o mês do Grande Dia
                    </button>
                @endif

                <button type="button"
                        wire:click="openNewEventModal('{{ $selectedDate }}')"
                        class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                    + Novo Compromisso
                </button>
            </div>
        </div>
    </section>

    {{-- Summary Cards --}}
    <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" aria-label="Resumo do calendário">
        <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1">
            <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                {{ $viewMode === 'calendar' ? 'Compromissos no Mês' : 'Compromissos Filtrados' }}
            </p>
            <p class="font-serif text-2xl font-semibold tabular-nums text-[#2C2523]">
                {{ $monthEventsCount }}
            </p>
            <p class="text-xs text-[#6E625F]">Reuniões, degustações e provas</p>
        </article>

        <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1">
            <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Concluídos</p>
            <p class="font-serif text-2xl font-semibold tabular-nums text-[#5A8F7B]">
                {{ $monthCompletedCount }}
            </p>
            <p class="text-xs text-[#6E625F]">Etapas já finalizadas</p>
        </article>

        <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1">
            <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Prazos do Checklist</p>
            <p class="font-serif text-2xl font-semibold tabular-nums text-[#C25E38]">
                {{ $monthChecklistCount }}
            </p>
            <p class="text-xs text-[#6E625F]">Datas definidas no checklist</p>
        </article>

        <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1">
            <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Grande Dia</p>
            <p class="font-serif text-2xl font-semibold tabular-nums text-[#2C2523]">
                {{ $wedding->wedding_date?->format('d/m/Y') ?? 'A definir' }}
            </p>
            <p class="text-xs text-[#6E625F]">
                {{ filled($wedding->venue_name) ? $wedding->venue_name : "{$wedding->city} - {$wedding->state}" }}
            </p>
        </article>
    </section>

    {{-- Calendar / List Container --}}
    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5">
        {{-- Controls & Filters --}}
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div class="inline-flex rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-1 gap-1 self-start" role="tablist" aria-label="Visualização do calendário">
                <button type="button"
                        role="tab"
                        aria-selected="{{ $viewMode === 'calendar' ? 'true' : 'false' }}"
                        wire:click="setViewMode('calendar')"
                        class="inline-flex items-center justify-center rounded-lg px-4 py-2 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer {{ $viewMode === 'calendar' ? 'bg-[#C25E38] text-white shadow-sm' : 'text-[#6E625F] hover:text-[#2C2523]' }}">
                    Calendário Mensal
                </button>

                <button type="button"
                        role="tab"
                        aria-selected="{{ $viewMode === 'list' ? 'true' : 'false' }}"
                        wire:click="setViewMode('list')"
                        class="inline-flex items-center justify-center rounded-lg px-4 py-2 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer {{ $viewMode === 'list' ? 'bg-[#C25E38] text-white shadow-sm' : 'text-[#6E625F] hover:text-[#2C2523]' }}">
                    Lista
                </button>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 lg:w-[440px]">
                <div>
                    <label for="couple_cal_type_filter" class="sr-only">Filtrar por tipo</label>
                    <select id="couple_cal_type_filter"
                            wire:model.live="typeFilter"
                            class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        <option value="all">Todos os tipos</option>
                        @foreach ($eventTypeLabels as $typeKey => $typeLabel)
                            <option value="{{ $typeKey }}">{{ $typeLabel }}</option>
                        @endforeach
                        <option value="checklist">Prazo do Checklist</option>
                    </select>
                </div>

                <div>
                    <label for="couple_cal_status_filter" class="sr-only">Filtrar por status</label>
                    <select id="couple_cal_status_filter"
                            wire:model.live="statusFilter"
                            class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        <option value="all">Todos os status</option>
                        @foreach ($eventStatusLabels as $statusKey => $statusLabel)
                            <option value="{{ $statusKey }}">{{ $statusLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div wire:loading.class="opacity-60 transition-opacity"
             wire:target="setViewMode,typeFilter,statusFilter,previousMonth,nextMonth,goToToday,goToWeddingDate,selectDate,calendarMonth,calendarYear">
            @if ($viewMode === 'calendar')
                <div class="space-y-6">
                    {{-- Month Navigation --}}
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button"
                                    wire:click="previousMonth"
                                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                Mês Anterior
                            </button>

                            <button type="button"
                                    wire:click="goToToday"
                                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:border-[#C25E38] transition-colors cursor-pointer">
                                Hoje
                            </button>

                            <button type="button"
                                    wire:click="nextMonth"
                                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                Próximo Mês
                            </button>
                        </div>

                        <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                            {{ $calendar['monthLabel'] }}
                        </h2>

                        <div class="flex items-center gap-2">
                            <label for="couple_cal_month" class="sr-only">Mês</label>
                            <select id="couple_cal_month"
                                    wire:model.live="calendarMonth"
                                    class="rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:outline-none">
                                @foreach ($calendarMonthOptions as $mNum => $mName)
                                    <option value="{{ $mNum }}">{{ $mName }}</option>
                                @endforeach
                            </select>

                            <label for="couple_cal_year" class="sr-only">Ano</label>
                            <select id="couple_cal_year"
                                    wire:model.live="calendarYear"
                                    class="rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:outline-none">
                                @foreach ($calendarYearOptions as $yOption)
                                    <option value="{{ $yOption }}">{{ $yOption }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    {{-- Legend --}}
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-[#6E625F]">
                        <span class="inline-flex items-center gap-1.5 font-semibold text-[#C25E38]">
                            <span class="h-2.5 w-2.5 rounded-full bg-[#C25E38]"></span>
                            <span>Grande Dia / Agendado</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-2.5 w-2.5 rounded-full bg-[#5A8F7B]"></span>
                            <span>Concluído</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-2.5 w-2.5 rounded-full bg-[#2C2523]"></span>
                            <span>Prazo do Checklist</span>
                        </span>
                    </div>

                    {{-- Monthly Grid (Dom..Sáb) --}}
                    <div class="overflow-hidden rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF]">
                        <div class="grid grid-cols-7 border-b border-[#EAE0DA] bg-[#FBF9F7]">
                            @foreach ($calendar['weekdays'] as $weekday)
                                <div class="py-2.5 text-center text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                                    {{ $weekday }}
                                </div>
                            @endforeach
                        </div>

                        <div class="grid grid-cols-7 divide-x divide-y divide-[#EAE0DA]">
                            @foreach ($calendar['days'] as $cell)
                                @php
                                    $cellDate = $cell['date'];
                                    $dayEvents = $eventsByDate->get($cellDate, collect());
                                    $dayChecklist = $checklistByDate->get($cellDate, collect());
                                    $isWeddingDay = $weddingDateKey !== null && $cellDate === $weddingDateKey;
                                    $totalItems = $dayEvents->count() + $dayChecklist->count() + ($isWeddingDay ? 1 : 0);
                                @endphp
                                <button type="button"
                                        wire:key="couple-cal-cell-{{ $cellDate }}"
                                        wire:click="selectDate('{{ $cellDate }}')"
                                        data-calendar-date="{{ $cellDate }}"
                                        @if ($isWeddingDay) data-wedding-day="{{ $cellDate }}" @endif
                                        class="group relative flex flex-col items-stretch justify-between p-1.5 sm:p-2 min-h-[56px] lg:min-h-[118px] text-left transition-colors cursor-pointer {{ $cell['isSelected'] ? 'bg-[#F9EBE6]/70 ring-2 ring-inset ring-[#C25E38]' : ($isWeddingDay ? 'bg-[#F9EBE6]/40' : ($cell['isCurrentMonth'] ? 'bg-[#FFFFFF] hover:bg-[#FBF9F7]' : 'bg-[#FBF9F7]/50 text-[#6E625F]/70')) }}">
                                    <div class="flex items-center justify-between gap-1">
                                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-xs sm:text-sm font-semibold tabular-nums {{ $cell['isToday'] || $isWeddingDay ? 'bg-[#C25E38] text-white' : ($cell['isCurrentMonth'] ? 'text-[#2C2523]' : 'text-[#6E625F]/60') }}">
                                            {{ $cell['day'] }}
                                        </span>

                                        @if ($isWeddingDay)
                                            <span class="hidden sm:inline-flex items-center rounded-md bg-[#C25E38] px-1.5 py-0.5 text-[10px] font-bold text-white">
                                                Grande Dia
                                            </span>
                                        @endif
                                    </div>

                                    {{-- Mobile Dots --}}
                                    <div class="mt-1 flex flex-wrap items-center gap-1 lg:hidden">
                                        @if ($isWeddingDay)
                                            <span class="h-2 w-2 rounded-full bg-[#C25E38]"></span>
                                        @endif
                                        @foreach ($dayEvents->take(3) as $dotEvent)
                                            <span class="h-2 w-2 rounded-full {{ $dotEvent->isCompleted() ? 'bg-[#5A8F7B]' : ($dotEvent->isCancelled() ? 'bg-[#6E625F]/50' : 'bg-[#C25E38]') }}"></span>
                                        @endforeach
                                        @if ($dayChecklist->isNotEmpty())
                                            <span class="h-2 w-2 rounded-full bg-[#2C2523]"></span>
                                        @endif
                                    </div>

                                    {{-- Desktop Chips --}}
                                    <div class="mt-1.5 hidden lg:flex lg:flex-col lg:gap-1">
                                        @php
                                            $renderedCount = 0;
                                        @endphp
                                        @foreach ($dayEvents->take(2) as $chipEvent)
                                            @php
                                                $renderedCount++;
                                                $chipClasses = match ($chipEvent->status) {
                                                    \App\Models\WeddingEvent::STATUS_CONCLUIDO => 'bg-[#EBF3F0] text-[#5A8F7B]',
                                                    \App\Models\WeddingEvent::STATUS_CANCELADO => 'bg-[#FBF9F7] text-[#6E625F] line-through',
                                                    default => 'bg-[#F9EBE6] text-[#C25E38]',
                                                };
                                            @endphp
                                            <span class="truncate rounded-md px-1.5 py-0.5 text-[11px] font-semibold {{ $chipClasses }}">
                                                @if ($chipEvent->formattedStartTime() !== null)
                                                    <span class="tabular-nums">{{ $chipEvent->formattedStartTime() }}</span>
                                                @endif
                                                {{ $chipEvent->title }}
                                            </span>
                                        @endforeach

                                        @if ($renderedCount < 3 && $dayChecklist->isNotEmpty())
                                            @foreach ($dayChecklist->take(3 - $renderedCount) as $chipChecklist)
                                                @php $renderedCount++; @endphp
                                                <span class="truncate rounded-md border border-[#EAE0DA] bg-[#FBF9F7] px-1.5 py-0.5 text-[11px] font-medium text-[#2C2523]">
                                                    Checklist: {{ $chipChecklist->title }}
                                                </span>
                                            @endforeach
                                        @endif

                                        @if (($dayEvents->count() + $dayChecklist->count()) > $renderedCount)
                                            <span class="text-[11px] font-semibold text-[#6E625F] tabular-nums">
                                                +{{ ($dayEvents->count() + $dayChecklist->count()) - $renderedCount }} mais
                                            </span>
                                        @endif
                                    </div>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    {{-- Selected Day Detail Panel --}}
                    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-5 space-y-4" aria-label="Agenda do dia selecionado">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                                    Dia Selecionado
                                </p>
                                <h3 class="font-serif text-xl font-semibold text-[#2C2523] tabular-nums">
                                    Agenda de {{ $selectedDateFormatted }}
                                </h3>
                            </div>

                            <button type="button"
                                    wire:click="openNewEventModal('{{ $selectedDate }}')"
                                    class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-4 py-2.5 min-h-[44px] text-xs sm:text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                                + Novo Compromisso em {{ $selectedDateFormatted }}
                            </button>
                        </div>

                        @if ($selectedDateIsWeddingDay)
                            <article class="rounded-2xl border border-[#C25E38] bg-[#F9EBE6] p-4 flex items-center justify-between gap-3">
                                <div class="space-y-1">
                                    <span class="inline-flex items-center rounded-lg bg-[#C25E38] px-2.5 py-0.5 text-xs font-semibold text-white">
                                        Grande Dia
                                    </span>
                                    <h4 class="font-serif text-lg font-semibold text-[#2C2523]">
                                        Casamento de {{ $wedding->coupleTitle() }}
                                    </h4>
                                    <p class="text-xs text-[#2C2523]">
                                        {{ filled($wedding->venue_name) ? $wedding->venue_name.' • ' : '' }}{{ $wedding->city }} - {{ $wedding->state }}
                                    </p>
                                </div>
                            </article>
                        @endif

                        @if ($selectedDateEvents->isEmpty() && $selectedDateChecklist->isEmpty() && ! $selectedDateIsWeddingDay)
                            <div class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FFFFFF] p-6 text-center space-y-2">
                                <p class="font-serif text-base font-semibold text-[#2C2523]">
                                    Nenhum compromisso para {{ $selectedDateFormatted }}
                                </p>
                                <p class="text-xs text-[#6E625F]">
                                    Adicione reuniões, degustações, provas de traje ou vencimentos importantes para esta data.
                                </p>
                            </div>
                        @else
                            <div class="space-y-3">
                                @foreach ($selectedDateEvents as $event)
                                    @php
                                        $eventBadgeClasses = match ($event->status) {
                                            \App\Models\WeddingEvent::STATUS_CONCLUIDO => 'bg-[#EBF3F0] text-[#5A8F7B]',
                                            \App\Models\WeddingEvent::STATUS_CANCELADO => 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#6E625F]',
                                            default => 'bg-[#F9EBE6] text-[#C25E38]',
                                        };
                                    @endphp
                                    <article wire:key="couple-day-event-{{ $event->id }}"
                                             class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 space-y-3">
                                        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                                            <div class="space-y-1.5">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="inline-flex items-center rounded-lg px-2.5 py-0.5 text-xs font-semibold {{ $eventBadgeClasses }}">
                                                        {{ $event->statusLabel() }}
                                                    </span>
                                                    <span class="inline-flex items-center rounded-lg border border-[#EAE0DA] bg-[#FBF9F7] px-2.5 py-0.5 text-xs font-medium text-[#2C2523]">
                                                        {{ $event->eventTypeLabel() }}
                                                    </span>
                                                    @if ($event->timeRangeLabel() !== null)
                                                        <span class="text-xs font-semibold tabular-nums text-[#2C2523]">
                                                            {{ $event->timeRangeLabel() }}
                                                        </span>
                                                    @endif
                                                    @if ($event->created_by_side === \App\Models\WeddingEvent::SIDE_CERIMONIALISTA)
                                                        <span class="inline-flex items-center rounded-lg bg-[#F9EBE6] px-2.5 py-0.5 text-xs font-medium text-[#C25E38]">
                                                            Adicionado pelo Cerimonialista
                                                        </span>
                                                    @endif
                                                </div>

                                                <h4 class="font-serif text-lg font-semibold text-[#2C2523] {{ $event->isCancelled() ? 'line-through opacity-75' : '' }}">
                                                    {{ $event->title }}
                                                </h4>

                                                <p class="text-xs text-[#6E625F] flex flex-wrap items-center gap-x-2 gap-y-1">
                                                    <span>Responsável: <strong class="font-medium text-[#2C2523]">{{ $event->assignedToLabel($wedding) }}</strong></span>
                                                    @if ($event->vendor !== null)
                                                        <span>•</span>
                                                        <span>Fornecedor: <strong class="font-medium text-[#2C2523]">{{ $event->vendor->vendor_name }}</strong></span>
                                                    @endif
                                                    @if (filled($event->location))
                                                        <span>•</span>
                                                        <span>{{ $event->location }}</span>
                                                    @endif
                                                </p>

                                                @if (filled($event->notes))
                                                    <p class="text-xs text-[#6E625F] leading-relaxed">{{ $event->notes }}</p>
                                                @endif
                                            </div>

                                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                                <button type="button"
                                                        wire:click="toggleEventCompleted({{ $event->id }})"
                                                        class="inline-flex items-center justify-center rounded-xl px-3.5 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $event->isCompleted() ? 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38]' : 'border border-[#5A8F7B]/40 bg-[#EBF3F0] text-[#5A8F7B] hover:bg-[#5A8F7B] hover:text-white' }}">
                                                    {{ $event->isCompleted() ? 'Reabrir' : 'Concluir' }}
                                                </button>

                                                <button type="button"
                                                        wire:click="openEditEventModal({{ $event->id }})"
                                                        class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                                    Editar
                                                </button>

                                                @if (! $event->isCancelled())
                                                    <button type="button"
                                                            wire:click="cancelEvent({{ $event->id }})"
                                                            class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-medium text-[#6E625F] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                                        Cancelar
                                                    </button>
                                                @endif

                                                <button type="button"
                                                        wire:click="deleteEvent({{ $event->id }})"
                                                        wire:confirm="Tem certeza que deseja excluir este compromisso do calendário?"
                                                        class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-medium text-red-700 hover:bg-red-50 hover:border-red-300 transition-colors cursor-pointer">
                                                    Excluir
                                                </button>
                                            </div>
                                        </div>
                                    </article>
                                @endforeach

                                @foreach ($selectedDateChecklist as $checklistItem)
                                    <article wire:key="couple-day-checklist-{{ $checklistItem->id }}"
                                             class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                        <div class="space-y-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="inline-flex items-center rounded-lg bg-[#2C2523] px-2.5 py-0.5 text-xs font-semibold text-white">
                                                    Prazo do Checklist
                                                </span>
                                                <span class="inline-flex items-center rounded-lg px-2.5 py-0.5 text-xs font-semibold {{ $checklistItem->status === \App\Models\WeddingChecklistItem::STATUS_CONCLUIDO ? 'bg-[#EBF3F0] text-[#5A8F7B]' : 'bg-[#F9EBE6] text-[#C25E38]' }}">
                                                    {{ $checklistItem->statusLabel() }}
                                                </span>
                                            </div>
                                            <h4 class="font-serif text-base font-semibold text-[#2C2523]">
                                                {{ $checklistItem->title }}
                                            </h4>
                                            <p class="text-xs text-[#6E625F]">
                                                {{ $checklistItem->categoryLabel() }} • Responsável: {{ $checklistItem->assignedToLabel($wedding) }}
                                            </p>
                                        </div>

                                        <a href="{{ route('checklist.index') }}"
                                           wire:navigate
                                           class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors shrink-0">
                                            Ver no Checklist
                                        </a>
                                    </article>
                                @endforeach
                            </div>
                        @endif
                    </section>
                </div>
            @else
                {{-- Unified Chronological List View --}}
                @if ($listTimeline->isEmpty())
                    <div class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-8 text-center space-y-3">
                        <p class="font-serif text-lg font-semibold text-[#2C2523]">
                            Nenhum compromisso encontrado para este filtro
                        </p>
                        <p class="text-sm text-[#6E625F] max-w-md mx-auto">
                            Cadastre reuniões, degustações e provas ou ajuste os filtros acima para visualizar sua programação.
                        </p>
                        <button type="button"
                                wire:click="openNewEventModal('{{ $selectedDate }}')"
                                class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                            + Novo Compromisso
                        </button>
                    </div>
                @else
                    <div class="space-y-3">
                        @foreach ($listTimeline as $timelineRow)
                            @if ($timelineRow['kind'] === 'wedding_day')
                                <article class="rounded-2xl border border-[#C25E38] bg-[#F9EBE6] p-4 flex items-center justify-between gap-3">
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-2">
                                            <span class="inline-flex items-center rounded-lg bg-[#C25E38] px-2.5 py-0.5 text-xs font-semibold text-white">
                                                Grande Dia
                                            </span>
                                            <span class="text-xs font-semibold tabular-nums text-[#2C2523]">
                                                {{ $wedding->wedding_date?->format('d/m/Y') }}
                                            </span>
                                        </div>
                                        <h3 class="font-serif text-lg font-semibold text-[#2C2523]">
                                            Casamento de {{ $wedding->coupleTitle() }}
                                        </h3>
                                    </div>
                                </article>
                            @elseif ($timelineRow['kind'] === 'event')
                                @php
                                    /** @var \App\Models\WeddingEvent $event */
                                    $event = $timelineRow['model'];
                                    $eventBadgeClasses = match ($event->status) {
                                        \App\Models\WeddingEvent::STATUS_CONCLUIDO => 'bg-[#EBF3F0] text-[#5A8F7B]',
                                        \App\Models\WeddingEvent::STATUS_CANCELADO => 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#6E625F]',
                                        default => 'bg-[#F9EBE6] text-[#C25E38]',
                                    };
                                @endphp
                                <article wire:key="couple-list-event-{{ $event->id }}"
                                         class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                    <div class="space-y-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-xs font-semibold tabular-nums text-[#2C2523]">
                                                {{ $event->event_date->format('d/m/Y') }}
                                                @if ($event->timeRangeLabel() !== null)
                                                    • {{ $event->timeRangeLabel() }}
                                                @endif
                                            </span>
                                            <span class="inline-flex items-center rounded-lg px-2.5 py-0.5 text-xs font-semibold {{ $eventBadgeClasses }}">
                                                {{ $event->statusLabel() }}
                                            </span>
                                            <span class="inline-flex items-center rounded-lg border border-[#EAE0DA] bg-[#FBF9F7] px-2.5 py-0.5 text-xs font-medium text-[#2C2523]">
                                                {{ $event->eventTypeLabel() }}
                                            </span>
                                        </div>
                                        <h3 class="font-serif text-lg font-semibold text-[#2C2523] {{ $event->isCancelled() ? 'line-through opacity-75' : '' }}">
                                            {{ $event->title }}
                                        </h3>
                                        <p class="text-xs text-[#6E625F]">
                                            {{ $event->assignedToLabel($wedding) }}
                                            @if ($event->vendor !== null)
                                                • {{ $event->vendor->vendor_name }}
                                            @endif
                                            @if (filled($event->location))
                                                • {{ $event->location }}
                                            @endif
                                        </p>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                                        <button type="button"
                                                wire:click="toggleEventCompleted({{ $event->id }})"
                                                class="inline-flex items-center justify-center rounded-xl px-3.5 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $event->isCompleted() ? 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523]' : 'border border-[#5A8F7B]/40 bg-[#EBF3F0] text-[#5A8F7B]' }}">
                                            {{ $event->isCompleted() ? 'Reabrir' : 'Concluir' }}
                                        </button>
                                        <button type="button"
                                                wire:click="openEditEventModal({{ $event->id }})"
                                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] cursor-pointer">
                                            Editar
                                        </button>
                                        <button type="button"
                                                wire:click="deleteEvent({{ $event->id }})"
                                                wire:confirm="Tem certeza que deseja excluir este compromisso do calendário?"
                                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-medium text-red-700 cursor-pointer">
                                            Excluir
                                        </button>
                                    </div>
                                </article>
                            @else
                                @php
                                    /** @var \App\Models\WeddingChecklistItem $checklistItem */
                                    $checklistItem = $timelineRow['model'];
                                @endphp
                                <article wire:key="couple-list-checklist-{{ $checklistItem->id }}"
                                         class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                    <div class="space-y-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-xs font-semibold tabular-nums text-[#2C2523]">
                                                {{ $checklistItem->due_date?->format('d/m/Y') }}
                                            </span>
                                            <span class="inline-flex items-center rounded-lg bg-[#2C2523] px-2.5 py-0.5 text-xs font-semibold text-white">
                                                Prazo do Checklist
                                            </span>
                                            <span class="inline-flex items-center rounded-lg px-2.5 py-0.5 text-xs font-semibold {{ $checklistItem->status === \App\Models\WeddingChecklistItem::STATUS_CONCLUIDO ? 'bg-[#EBF3F0] text-[#5A8F7B]' : 'bg-[#F9EBE6] text-[#C25E38]' }}">
                                                {{ $checklistItem->statusLabel() }}
                                            </span>
                                        </div>
                                        <h3 class="font-serif text-base font-semibold text-[#2C2523]">
                                            {{ $checklistItem->title }}
                                        </h3>
                                    </div>

                                    <a href="{{ route('checklist.index') }}"
                                       wire:navigate
                                       class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors shrink-0">
                                        Ver no Checklist
                                    </a>
                                </article>
                            @endif
                        @endforeach
                    </div>
                @endif
            @endif
        </div>
    </section>

    {{-- New / Edit Event Modal --}}
    @if ($showEventModal)
        <div @click.self="closeEventModal()"
             class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-[#2C2523]/50 p-0 sm:p-4"
             role="dialog"
             aria-modal="true"
             aria-labelledby="couple-event-modal-title">
        <div class="w-full sm:max-w-2xl max-h-[90vh] overflow-y-auto rounded-t-3xl sm:rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-xl space-y-5">
            <div class="flex items-center justify-between gap-3">
                <h2 id="couple-event-modal-title"
                    class="font-serif text-xl font-semibold text-[#2C2523]">
                    {{ $editingEventId !== null ? 'Editar Compromisso' : 'Novo Compromisso no Calendário' }}
                </h2>
                <button type="button"
                        @click="closeEventModal()"
                        aria-label="Fechar modal"
                        class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-[#EAE0DA] text-[#6E625F] hover:text-[#2C2523] cursor-pointer">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form wire:submit="saveEvent" class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="event_title" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Título do Compromisso
                        </label>
                        <input id="event_title"
                               type="text"
                               wire:model="title"
                               placeholder="Ex.: Degustação do Buffet"
                               class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        @error('title')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="event_type" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Tipo
                        </label>
                        <select id="event_type"
                                wire:model="event_type"
                                class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @foreach ($eventTypeLabels as $typeKey => $typeLabel)
                                <option value="{{ $typeKey }}">{{ $typeLabel }}</option>
                            @endforeach
                        </select>
                        @error('event_type')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="event_date" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Data
                        </label>
                        <input id="event_date"
                               type="date"
                               wire:model="event_date"
                               class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        @error('event_date')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="event_start_time" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Horário de Início (opcional)
                        </label>
                        <input id="event_start_time"
                               type="time"
                               wire:model="start_time"
                               class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        @error('start_time')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="event_end_time" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Horário de Término (opcional)
                        </label>
                        <input id="event_end_time"
                               type="time"
                               wire:model="end_time"
                               class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        @error('end_time')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="event_assigned_to" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Responsável
                        </label>
                        <select id="event_assigned_to"
                                wire:model="assigned_to"
                                class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @foreach ($assignedToLabels as $assignKey => $assignLabel)
                                <option value="{{ $assignKey }}">{{ $assignLabel }}</option>
                            @endforeach
                        </select>
                        @error('assigned_to')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="event_status" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Status
                        </label>
                        <select id="event_status"
                                wire:model="status"
                                class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @foreach ($eventStatusLabels as $statusKey => $statusLabel)
                                <option value="{{ $statusKey }}">{{ $statusLabel }}</option>
                            @endforeach
                        </select>
                        @error('status')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="event_vendor_id" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Fornecedor Vinculado (opcional)
                        </label>
                        <select id="event_vendor_id"
                                wire:model="wedding_vendor_id"
                                class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            <option value="">Sem vínculo com fornecedor</option>
                            @foreach ($this->vendors as $vendorOption)
                                <option value="{{ $vendorOption->id }}">{{ $vendorOption->vendor_name }} ({{ $vendorOption->categoryLabel() }})</option>
                            @endforeach
                        </select>
                        @error('wedding_vendor_id')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="event_location" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Local ou Link da Reunião (opcional)
                        </label>
                        <input id="event_location"
                               type="text"
                               wire:model="location"
                               placeholder="Ex.: Espaço Jardim ou Google Meet"
                               class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        @error('location')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="event_notes" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Observações (opcional)
                        </label>
                        <textarea id="event_notes"
                                  rows="3"
                                  wire:model="notes"
                                  placeholder="Pauta da reunião, documentos para levar ou detalhes da prova..."
                                  class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none"></textarea>
                        @error('notes')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-2">
                    <button type="button"
                            @click="closeEventModal()"
                            class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-5 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] cursor-pointer">
                        Cancelar
                    </button>
                    <button type="submit"
                            wire:loading.attr="disabled"
                            wire:target="saveEvent"
                            class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-6 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                        <span wire:loading.remove wire:target="saveEvent">
                            {{ $editingEventId !== null ? 'Salvar Alterações' : 'Adicionar Compromisso' }}
                        </span>
                        <span wire:loading wire:target="saveEvent">Salvando...</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
