<div>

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
                        @click="$dispatch('open-modal', { modal: 'wedding.calendar-event', title: 'Novo Compromisso no Calendário', maxWidth: '2xl', params: { defaultDate: @js($calendarSelectedDate), inviteToken: @js($token) } })"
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
                @php
                    $gridDates = collect($calendar['days'])->pluck('date');
                    $activeDayDates = $calendarEventsByDate->keys()
                        ->merge($calendarChecklistByDate->keys())
                        ->when(
                            $weddingDateKey !== null && $gridDates->contains($weddingDateKey),
                            fn ($collection) => $collection->push($weddingDateKey),
                        )
                        ->unique()
                        ->values()
                        ->all();
                @endphp
                <div wire:key="cerimonial-cal-view-{{ $calendarYear }}-{{ $calendarMonth }}"
                     x-data="{
                         activeDate: @js($calendarSelectedDate),
                         activeDayDates: @js($activeDayDates),
                         formatBrDate(iso) {
                             if (!iso || iso.length < 10) return '';
                             const [y, m, d] = iso.slice(0, 10).split('-');
                             return `${d}/${m}/${y}`;
                         }
                     }"
                     x-init="$wire.$watch('calendarSelectedDate', (v) => { if (v) activeDate = v; })"
                     class="space-y-6">
                    {{-- Month Navigation --}}
                    <x-calendar.month-nav
                        :month-label="$calendar['monthLabel']"
                        :month-options="$calendarMonthOptions"
                        :year-options="$calendarYearOptions"
                        prev-action="previousCalendarMonth"
                        today-action="goToCalendarToday"
                        next-action="nextCalendarMonth"
                        month-id="cerimonial_cal_month"
                        year-id="cerimonial_cal_year"
                        heading-tag="h3" />

                    {{-- Monthly Grid (Dom..Sáb) --}}
                    <x-calendar.month-grid :weekdays="$calendar['weekdays']">
                        @foreach ($calendar['days'] as $cell)
                            @php
                                $cellDate = $cell['date'];
                                $dayEvents = $calendarEventsByDate->get($cellDate, collect());
                                $dayChecklist = $calendarChecklistByDate->get($cellDate, collect());
                                $isWeddingDay = $weddingDateKey !== null && $cellDate === $weddingDateKey;
                                $defaultBg = $isWeddingDay
                                    ? 'bg-[#F9EBE6]/40'
                                    : ($cell['isCurrentMonth'] ? 'bg-[#FFFFFF] hover:bg-[#FBF9F7]' : 'bg-[#FBF9F7]/50 text-[#6E625F]/70');
                            @endphp
                            <x-calendar.day-cell
                                wire:key="cerimonial-cal-cell-{{ $cellDate }}"
                                :cell="$cell"
                                select-action="selectCalendarDate"
                                :default-bg="$defaultBg"
                                :badge-active="$cell['isToday'] || $isWeddingDay"
                                :data-wedding-day="$isWeddingDay ? $cellDate : null">
                                @if ($isWeddingDay)
                                    <x-slot:topRight>
                                        <span class="hidden sm:inline-flex items-center rounded-md bg-[#C25E38] px-1.5 py-0.5 text-[10px] font-bold text-white">
                                            Grande Dia
                                        </span>
                                    </x-slot:topRight>
                                @endif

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
                            </x-calendar.day-cell>
                        @endforeach
                    </x-calendar.month-grid>

                    {{-- Selected Day Detail Panel --}}
                    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-5 space-y-4" aria-label="Agenda do dia selecionado">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                                    Dia Selecionado
                                </p>
                                <h4 class="font-serif text-xl font-semibold text-[#2C2523] tabular-nums">
                                    <span x-text="'Agenda de ' + formatBrDate(activeDate)">Agenda de {{ $calendarSelectedDateFormatted }}</span>
                                </h4>
                            </div>

                            <button type="button"
                                    @click="$dispatch('open-modal', { modal: 'wedding.calendar-event', title: 'Novo Compromisso no Calendário', maxWidth: '2xl', params: { defaultDate: activeDate, inviteToken: @js($token) } })"
                                    class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-4 py-2.5 min-h-[44px] text-xs sm:text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                                <span x-text="'+ Novo Compromisso em ' + formatBrDate(activeDate)">+ Novo Compromisso em {{ $calendarSelectedDateFormatted }}</span>
                            </button>
                        </div>

                        @foreach ($activeDayDates as $dayKey)
                            @php
                                $dayPanelEvents = $calendarEventsByDate->get($dayKey, collect());
                                $dayPanelChecklist = $calendarChecklistByDate->get($dayKey, collect());
                                $dayPanelIsWedding = $weddingDateKey !== null && $dayKey === $weddingDateKey;
                            @endphp
                            <div wire:key="cerimonial-day-panel-{{ $dayKey }}"
                                 x-show="activeDate === '{{ $dayKey }}'"
                                 @if ($dayKey !== $calendarSelectedDate) x-cloak @endif
                                 class="space-y-3">
                                @if ($dayPanelIsWedding)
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

                                @foreach ($dayPanelEvents as $event)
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
                                                        @click="$dispatch('open-modal', { modal: 'wedding.calendar-event', title: 'Editar Compromisso do Casal', maxWidth: '2xl', params: { eventId: {{ $event->id }}, inviteToken: @js($token) } })"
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

                                @foreach ($dayPanelChecklist as $checklistItem)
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
                        @endforeach

                        <div x-show="! activeDayDates.includes(activeDate)"
                             @if (in_array($calendarSelectedDate, $activeDayDates, true)) x-cloak @endif
                             class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FFFFFF] p-6 text-center space-y-2">
                            <p class="font-serif text-base font-semibold text-[#2C2523]">
                                <span x-text="'Nenhum compromisso para ' + formatBrDate(activeDate)">Nenhum compromisso para {{ $calendarSelectedDateFormatted }}</span>
                            </p>
                            <p class="text-xs text-[#6E625F]">
                                Cadastre uma reunião, prova ou alinhamento para o casal nesta data.
                            </p>
                        </div>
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
                                                @click="$dispatch('open-modal', { modal: 'wedding.calendar-event', title: 'Editar Compromisso do Casal', maxWidth: '2xl', params: { eventId: {{ $event->id }}, inviteToken: @js($token) } })"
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
</div>

