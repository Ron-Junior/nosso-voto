<div @keydown.escape.window="if ($wire.showCalendarEventModal) { $wire.closeCalendarEventModal(); }">
    <x-toast :message="$statusMessage" />

    @php
        $wedding = $this->wedding;
        $calendar = $this->calendar;
        $calendarEventsByDate = collect();
        $calendarChecklistByDate = collect();
        $calendarListTimeline = collect();

        if ($calendarViewMode === 'calendar' && $calendar !== null) {
            $rangeData = $this->calendarRangeData;
            $calendarEventsByDate = $rangeData['eventsByDate'];
            $calendarChecklistByDate = $rangeData['checklistByDate'];
        } else {
            $calendarListTimeline = $this->listTimeline;
        }

        $calendarSelectedDateEvents = $calendarEventsByDate->get($calendarSelectedDate, collect());
        $calendarSelectedDateChecklist = $calendarChecklistByDate->get($calendarSelectedDate, collect());
    @endphp

    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5" aria-label="Calendário do casamento">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div>
                <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                    Calendário do Casamento
                </h2>
                <p class="text-sm text-[#6E625F]">
                    Gerencie reuniões, degustações, provas e prazos do checklist em colaboração direta com os noivos.
                </p>
            </div>

            <div class="flex flex-wrap gap-2 shrink-0">
                @if ($wedding->wedding_date !== null)
                    <button type="button"
                            wire:click="goToWeddingDate"
                            class="inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2.5 min-h-[44px] text-xs sm:text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer">
                        Ir para o mês do Grande Dia
                    </button>
                @endif

                <button type="button"
                        wire:click="openNewCalendarEventModal('{{ $calendarSelectedDate }}')"
                        class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-4 py-2.5 min-h-[44px] text-xs sm:text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                    + Novo Compromisso
                </button>
            </div>
        </div>

        {{-- View Switcher & Filters --}}
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div class="inline-flex rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-1 gap-1 self-start" role="tablist" aria-label="Modo de visualização do calendário">
                <button type="button"
                        role="tab"
                        aria-selected="{{ $calendarViewMode === 'calendar' ? 'true' : 'false' }}"
                        wire:click="setCalendarViewMode('calendar')"
                        class="inline-flex items-center justify-center rounded-lg px-4 py-2 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer {{ $calendarViewMode === 'calendar' ? 'bg-[#C25E38] text-white shadow-sm' : 'text-[#6E625F] hover:text-[#2C2523]' }}">
                    Calendário Mensal
                </button>

                <button type="button"
                        role="tab"
                        aria-selected="{{ $calendarViewMode === 'list' ? 'true' : 'false' }}"
                        wire:click="setCalendarViewMode('list')"
                        class="inline-flex items-center justify-center rounded-lg px-4 py-2 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer {{ $calendarViewMode === 'list' ? 'bg-[#C25E38] text-white shadow-sm' : 'text-[#6E625F] hover:text-[#2C2523]' }}">
                    Lista
                </button>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 lg:w-[440px]">
                <div>
                    <label for="cerimonial_cal_type_filter" class="sr-only">Filtrar por tipo</label>
                    <select id="cerimonial_cal_type_filter"
                            wire:model.live="calendarTypeFilter"
                            class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        <option value="all">Todos os tipos</option>
                        @foreach ($eventTypeLabels as $typeKey => $typeLabel)
                            <option value="{{ $typeKey }}">{{ $typeLabel }}</option>
                        @endforeach
                        <option value="checklist">Prazo do Checklist</option>
                    </select>
                </div>

                <div>
                    <label for="cerimonial_cal_status_filter" class="sr-only">Filtrar por status</label>
                    <select id="cerimonial_cal_status_filter"
                            wire:model.live="calendarStatusFilter"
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
             wire:target="setCalendarViewMode,calendarTypeFilter,calendarStatusFilter,previousCalendarMonth,nextCalendarMonth,goToCalendarToday,goToWeddingDate,selectCalendarDate,calendarMonth,calendarYear">
            @if ($calendarViewMode === 'calendar' && $calendar !== null)
                <div class="space-y-6">
                    {{-- Month Navigation --}}
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button"
                                    wire:click="previousCalendarMonth"
                                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                Mês Anterior
                            </button>

                            <button type="button"
                                    wire:click="goToCalendarToday"
                                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:border-[#C25E38] transition-colors cursor-pointer">
                                Hoje
                            </button>

                            <button type="button"
                                    wire:click="nextCalendarMonth"
                                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                Próximo Mês
                            </button>
                        </div>

                        <h3 class="font-serif text-xl font-semibold text-[#2C2523]">
                            {{ $calendar['monthLabel'] }}
                        </h3>

                        <div class="flex items-center gap-2">
                            <label for="cerimonial_cal_month" class="sr-only">Mês</label>
                            <select id="cerimonial_cal_month"
                                    wire:model.live="calendarMonth"
                                    class="rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:outline-none">
                                @foreach ($calendarMonthOptions as $mNum => $mName)
                                    <option value="{{ $mNum }}">{{ $mName }}</option>
                                @endforeach
                            </select>

                            <label for="cerimonial_cal_year" class="sr-only">Ano</label>
                            <select id="cerimonial_cal_year"
                                    wire:model.live="calendarYear"
                                    class="rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:outline-none">
                                @foreach ($calendarYearOptions as $yOption)
                                    <option value="{{ $yOption }}">{{ $yOption }}</option>
                                @endforeach
                            </select>
                        </div>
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
                                    $dayEvents = $calendarEventsByDate->get($cellDate, collect());
                                    $dayChecklist = $calendarChecklistByDate->get($cellDate, collect());
                                    $isWeddingDay = $weddingDateKey !== null && $cellDate === $weddingDateKey;
                                @endphp
                                <button type="button"
                                        wire:key="cerimonial-cal-cell-{{ $cellDate }}"
                                        wire:click="selectCalendarDate('{{ $cellDate }}')"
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

                                    <div class="mt-1.5 hidden lg:flex lg:flex-col lg:gap-1">
                                        @php $renderedCount = 0; @endphp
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
                                <h4 class="font-serif text-xl font-semibold text-[#2C2523] tabular-nums">
                                    Agenda de {{ $calendarSelectedDateFormatted }}
                                </h4>
                            </div>

                            <button type="button"
                                    wire:click="openNewCalendarEventModal('{{ $calendarSelectedDate }}')"
                                    class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-4 py-2.5 min-h-[44px] text-xs sm:text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                                + Novo Compromisso em {{ $calendarSelectedDateFormatted }}
                            </button>
                        </div>

                        @if ($calendarSelectedDateIsWeddingDay)
                            <article class="rounded-2xl border border-[#C25E38] bg-[#F9EBE6] p-4 space-y-1">
                                <span class="inline-flex items-center rounded-lg bg-[#C25E38] px-2.5 py-0.5 text-xs font-semibold text-white">
                                    Grande Dia
                                </span>
                                <h5 class="font-serif text-lg font-semibold text-[#2C2523]">
                                    Casamento de {{ $wedding->coupleTitle() }}
                                </h5>
                                <p class="text-xs text-[#2C2523]">
                                    {{ filled($wedding->venue_name) ? $wedding->venue_name.' • ' : '' }}{{ $wedding->city }} - {{ $wedding->state }}
                                </p>
                            </article>
                        @endif

                        @if ($calendarSelectedDateEvents->isEmpty() && $calendarSelectedDateChecklist->isEmpty() && ! $calendarSelectedDateIsWeddingDay)
                            <div class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FFFFFF] p-6 text-center space-y-2">
                                <p class="font-serif text-base font-semibold text-[#2C2523]">
                                    Nenhum compromisso para {{ $calendarSelectedDateFormatted }}
                                </p>
                                <p class="text-xs text-[#6E625F]">
                                    Cadastre uma reunião, prova ou alinhamento para o casal nesta data.
                                </p>
                            </div>
                        @else
                            <div class="space-y-3">
                                @foreach ($calendarSelectedDateEvents as $event)
                                    @php
                                        $eventBadgeClasses = match ($event->status) {
                                            \App\Models\WeddingEvent::STATUS_CONCLUIDO => 'bg-[#EBF3F0] text-[#5A8F7B]',
                                            \App\Models\WeddingEvent::STATUS_CANCELADO => 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#6E625F]',
                                            default => 'bg-[#F9EBE6] text-[#C25E38]',
                                        };
                                    @endphp
                                    <article wire:key="cerimonial-day-event-{{ $event->id }}"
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
                                                </div>

                                                <h5 class="font-serif text-lg font-semibold text-[#2C2523] {{ $event->isCancelled() ? 'line-through opacity-75' : '' }}">
                                                    {{ $event->title }}
                                                </h5>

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
                                                        wire:click="toggleCalendarEventCompleted({{ $event->id }})"
                                                        class="inline-flex items-center justify-center rounded-xl px-3.5 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $event->isCompleted() ? 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38]' : 'border border-[#5A8F7B]/40 bg-[#EBF3F0] text-[#5A8F7B] hover:bg-[#5A8F7B] hover:text-white' }}">
                                                    {{ $event->isCompleted() ? 'Reabrir' : 'Concluir' }}
                                                </button>

                                                <button type="button"
                                                        wire:click="openEditCalendarEventModal({{ $event->id }})"
                                                        class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                                    Editar
                                                </button>

                                                @if (! $event->isCancelled())
                                                    <button type="button"
                                                            wire:click="cancelCalendarEvent({{ $event->id }})"
                                                            class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-medium text-[#6E625F] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                                        Cancelar
                                                    </button>
                                                @endif
                                            </div>
                                        </div>
                                    </article>
                                @endforeach

                                @foreach ($calendarSelectedDateChecklist as $checklistItem)
                                    <article wire:key="cerimonial-day-checklist-{{ $checklistItem->id }}"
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
                                            <h5 class="font-serif text-base font-semibold text-[#2C2523]">
                                                {{ $checklistItem->title }}
                                            </h5>
                                        </div>

                                        <button type="button"
                                                wire:click="goToChecklist"
                                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer shrink-0">
                                            Ver no Checklist
                                        </button>
                                    </article>
                                @endforeach
                            </div>
                        @endif
                    </section>
                </div>
            @else
                {{-- Chronological List Mode --}}
                @if ($calendarListTimeline->isEmpty())
                    <div class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-8 text-center space-y-3">
                        <p class="font-serif text-lg font-semibold text-[#2C2523]">
                            Nenhum compromisso encontrado
                        </p>
                        <p class="text-sm text-[#6E625F] max-w-md mx-auto">
                            Cadastre reuniões, degustações ou provas para acompanhar o planejamento dos noivos.
                        </p>
                    </div>
                @else
                    <div class="space-y-3">
                        @foreach ($calendarListTimeline as $timelineRow)
                            @if ($timelineRow['kind'] === 'wedding_day')
                                <article class="rounded-2xl border border-[#C25E38] bg-[#F9EBE6] p-4 space-y-1">
                                    <div class="flex items-center gap-2">
                                        <span class="inline-flex items-center rounded-lg bg-[#C25E38] px-2.5 py-0.5 text-xs font-semibold text-white">
                                            Grande Dia
                                        </span>
                                        <span class="text-xs font-semibold tabular-nums text-[#2C2523]">
                                            {{ $wedding->wedding_date?->format('d/m/Y') }}
                                        </span>
                                    </div>
                                    <h4 class="font-serif text-lg font-semibold text-[#2C2523]">
                                        Casamento de {{ $wedding->coupleTitle() }}
                                    </h4>
                                </article>
                            @elseif ($timelineRow['kind'] === 'event')
                                @php
                                    /** @var \App\Models\WeddingEvent $event */
                                    $event = $timelineRow['model'];
                                @endphp
                                <article wire:key="cerimonial-list-event-{{ $event->id }}"
                                         class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                    <div class="space-y-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-xs font-semibold tabular-nums text-[#2C2523]">
                                                {{ $event->event_date->format('d/m/Y') }}
                                                @if ($event->timeRangeLabel() !== null)
                                                    • {{ $event->timeRangeLabel() }}
                                                @endif
                                            </span>
                                            <span class="inline-flex items-center rounded-lg bg-[#F9EBE6] px-2.5 py-0.5 text-xs font-semibold text-[#C25E38]">
                                                {{ $event->statusLabel() }}
                                            </span>
                                            <span class="inline-flex items-center rounded-lg border border-[#EAE0DA] bg-[#FBF9F7] px-2.5 py-0.5 text-xs font-medium text-[#2C2523]">
                                                {{ $event->eventTypeLabel() }}
                                            </span>
                                        </div>
                                        <h4 class="font-serif text-lg font-semibold text-[#2C2523]">
                                            {{ $event->title }}
                                        </h4>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                                        <button type="button"
                                                wire:click="toggleCalendarEventCompleted({{ $event->id }})"
                                                class="inline-flex items-center justify-center rounded-xl px-3.5 py-2 min-h-[44px] text-xs font-semibold cursor-pointer {{ $event->isCompleted() ? 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523]' : 'border border-[#5A8F7B]/40 bg-[#EBF3F0] text-[#5A8F7B]' }}">
                                            {{ $event->isCompleted() ? 'Reabrir' : 'Concluir' }}
                                        </button>
                                        <button type="button"
                                                wire:click="openEditCalendarEventModal({{ $event->id }})"
                                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] cursor-pointer">
                                            Editar
                                        </button>
                                    </div>
                                </article>
                            @else
                                @php
                                    /** @var \App\Models\WeddingChecklistItem $checklistItem */
                                    $checklistItem = $timelineRow['model'];
                                @endphp
                                <article wire:key="cerimonial-list-checklist-{{ $checklistItem->id }}"
                                         class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                    <div class="space-y-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-xs font-semibold tabular-nums text-[#2C2523]">
                                                {{ $checklistItem->due_date?->format('d/m/Y') }}
                                            </span>
                                            <span class="inline-flex items-center rounded-lg bg-[#2C2523] px-2.5 py-0.5 text-xs font-semibold text-white">
                                                Prazo do Checklist
                                            </span>
                                        </div>
                                        <h4 class="font-serif text-base font-semibold text-[#2C2523]">
                                            {{ $checklistItem->title }}
                                        </h4>
                                    </div>

                                    <button type="button"
                                            wire:click="goToChecklist"
                                            class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] cursor-pointer shrink-0">
                                        Ver no Checklist
                                    </button>
                                </article>
                            @endif
                        @endforeach
                    </div>
                @endif
            @endif
        </div>
    </section>

    {{-- Cerimonialista Create/Edit Calendar Event Modal --}}
    @if ($showCalendarEventModal)
        @php
            $calendarVendorsForSelect = $this->vendorsForSelect;
        @endphp
        <div wire:click.self="closeCalendarEventModal"
             class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-[#2C2523]/50 p-0 sm:p-4"
             role="dialog"
             aria-modal="true"
             aria-labelledby="cerimonial-event-modal-title">
            <div class="w-full sm:max-w-2xl max-h-[90vh] overflow-y-auto rounded-t-3xl sm:rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-xl space-y-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="cerimonial-event-modal-title"
                        class="font-serif text-xl font-semibold text-[#2C2523]">
                        {{ $editingCalendarEventId !== null ? 'Editar Compromisso do Casal' : 'Novo Compromisso no Calendário' }}
                    </h2>
                    <button type="button"
                            wire:click="closeCalendarEventModal"
                            aria-label="Fechar modal"
                            class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-[#EAE0DA] text-[#6E625F] hover:text-[#2C2523] cursor-pointer">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form wire:submit="saveCalendarEvent" class="space-y-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="cerimonial_event_title" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Título do Compromisso
                            </label>
                            <input id="cerimonial_event_title"
                                   type="text"
                                   wire:model="event_title"
                                   placeholder="Ex.: Visita técnica ao espaço"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('event_title')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="cerimonial_event_type" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Tipo
                            </label>
                            <select id="cerimonial_event_type"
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
                            <label for="cerimonial_event_date" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Data
                            </label>
                            <input id="cerimonial_event_date"
                                   type="date"
                                   wire:model="event_date"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('event_date')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="cerimonial_event_start_time" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Horário de Início (opcional)
                            </label>
                            <input id="cerimonial_event_start_time"
                                   type="time"
                                   wire:model="event_start_time"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('event_start_time')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="cerimonial_event_end_time" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Horário de Término (opcional)
                            </label>
                            <input id="cerimonial_event_end_time"
                                   type="time"
                                   wire:model="event_end_time"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('event_end_time')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="cerimonial_event_assigned_to" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Responsável
                            </label>
                            <select id="cerimonial_event_assigned_to"
                                    wire:model="event_assigned_to"
                                    class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                @foreach ($eventAssignedToLabels as $assignKey => $assignLabel)
                                    <option value="{{ $assignKey }}">{{ $assignLabel }}</option>
                                @endforeach
                            </select>
                            @error('event_assigned_to')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="cerimonial_event_status" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Status
                            </label>
                            <select id="cerimonial_event_status"
                                    wire:model="event_status"
                                    class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                @foreach ($eventStatusLabels as $statusKey => $statusLabel)
                                    <option value="{{ $statusKey }}">{{ $statusLabel }}</option>
                                @endforeach
                            </select>
                            @error('event_status')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="cerimonial_event_vendor_id" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Fornecedor Vinculado (opcional)
                            </label>
                            <select id="cerimonial_event_vendor_id"
                                    wire:model="event_wedding_vendor_id"
                                    class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                <option value="">Sem vínculo com fornecedor</option>
                                @foreach ($calendarVendorsForSelect as $vendorOption)
                                    <option value="{{ $vendorOption->id }}">{{ $vendorOption->vendor_name }} ({{ $vendorOption->categoryLabel() }})</option>
                                @endforeach
                            </select>
                            @error('event_wedding_vendor_id')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="cerimonial_event_location" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Local ou Link (opcional)
                            </label>
                            <input id="cerimonial_event_location"
                                   type="text"
                                   wire:model="event_location"
                                   placeholder="Ex.: Salão Nobre ou Google Meet"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('event_location')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <label for="cerimonial_event_notes" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Observações (opcional)
                            </label>
                            <textarea id="cerimonial_event_notes"
                                      rows="3"
                                      wire:model="event_notes"
                                      placeholder="Pauta, participantes ou pendências..."
                                      class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none"></textarea>
                            @error('event_notes')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-2">
                        <button type="button"
                                wire:click="closeCalendarEventModal"
                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-5 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] cursor-pointer">
                            Cancelar
                        </button>
                        <button type="submit"
                                wire:loading.attr="disabled"
                                wire:target="saveCalendarEvent"
                                class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-6 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                            <span wire:loading.remove wire:target="saveCalendarEvent">
                                {{ $editingCalendarEventId !== null ? 'Salvar Alterações' : 'Adicionar Compromisso' }}
                            </span>
                            <span wire:loading wire:target="saveCalendarEvent">Salvando...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>

