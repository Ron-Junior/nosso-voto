<div class="space-y-6"
     x-data="{
         activePeriod: $wire.entangle('periodFilter')
     }">

    {{-- Agenda Header --}}
    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
            <div class="space-y-1.5 min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                        {{ $user->roleLabel() }}
                    </p>
                    @if ($vendorProfile !== null)
                        <span class="text-[#EAE0DA]">•</span>
                        <span class="inline-flex items-center rounded-lg bg-[#F9EBE6] px-2.5 py-0.5 text-xs font-semibold text-[#C25E38]">
                            {{ $vendorProfile->business_name }}
                        </span>
                        <span class="text-xs text-[#6E625F]">
                            {{ $vendorProfile->categoryLabel() }} • {{ $vendorProfile->city }} - {{ $vendorProfile->state }}
                        </span>
                    @endif
                </div>

                <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-[#2C2523]">
                    Agenda de Próximos Noivos
                </h1>
                <p class="text-sm text-[#6E625F]">
                    Linha do tempo unificada com casais da plataforma e noivos cadastrados manualmente por você.
                </p>
            </div>

            <div class="flex flex-col sm:flex-row flex-wrap gap-2.5 shrink-0">
                <a href="{{ route('vendor.dashboard') }}"
                   wire:navigate
                   class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                    Voltar ao Painel
                </a>

                <button type="button"
                        @click="$dispatch('open-modal', { modal: 'vendor.schedule-entry', title: 'Novo Casamento na Agenda', maxWidth: '2xl' })"
                        class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                    + Novo Casamento na Agenda
                </button>
            </div>
        </div>
    </section>

    {{-- 4 Agenda Financial & Operational Summary Cards --}}
    @island(name: 'schedule-summary')
        @php
            $islandScheduleSummary = $this->scheduleSummary;
        @endphp
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" aria-label="Resumo da agenda do fornecedor">
            <x-ui.stat-card label="Próximos Casamentos" :value="$islandScheduleSummary['upcomingCount']">
                <p class="text-xs text-[#6E625F] tabular-nums">
                    {{ $islandScheduleSummary['pastCount'] }} {{ $islandScheduleSummary['pastCount'] === 1 ? 'evento passado' : 'eventos passados' }}
                </p>
            </x-ui.stat-card>

            <x-ui.stat-card label="Total Contratado" :value="'R$ '.number_format($islandScheduleSummary['totalContracted'], 2, ',', '.')">
                <p class="text-xs text-[#6E625F] tabular-nums">
                    {{ $islandScheduleSummary['totalEntriesCount'] }} {{ $islandScheduleSummary['totalEntriesCount'] === 1 ? 'casamento na agenda' : 'casamentos na agenda' }}
                </p>
            </x-ui.stat-card>

            @php
                $receivedPercent = $islandScheduleSummary['totalContracted'] > 0
                    ? min(100, (int) round(($islandScheduleSummary['totalPaid'] / $islandScheduleSummary['totalContracted']) * 100))
                    : 0;
            @endphp
            <x-ui.stat-card label="Total Recebido" accent="sage" :value="'R$ '.number_format($islandScheduleSummary['totalPaid'], 2, ',', '.')">
                <p class="text-xs text-[#6E625F] tabular-nums">
                    {{ $receivedPercent }}% dos contratos recebidos
                </p>
            </x-ui.stat-card>

            <x-ui.stat-card label="Saldo a Receber" accent="terracotta" :value="'R$ '.number_format($islandScheduleSummary['remainingToReceive'], 2, ',', '.')">
                <p class="text-xs text-[#6E625F]">
                    Valores em aberto na agenda
                </p>
            </x-ui.stat-card>
        </section>
    @endisland

    {{-- Unified Chronological Vendor Agenda --}}
    <section id="agenda" class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5">
        {{-- View Mode Switcher & Period Tabs --}}
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div class="inline-flex rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-1 gap-1 self-start" role="tablist" aria-label="Modo de visualização da agenda">
                <button type="button"
                        role="tab"
                        aria-selected="{{ $viewMode === 'list' ? 'true' : 'false' }}"
                        wire:click="setViewMode('list')"
                        class="inline-flex items-center justify-center rounded-lg px-4 py-2 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer {{ $viewMode === 'list' ? 'bg-[#C25E38] text-white shadow-sm' : 'text-[#6E625F] hover:text-[#2C2523]' }}">
                    Lista
                </button>

                <button type="button"
                        role="tab"
                        aria-selected="{{ $viewMode === 'calendar' ? 'true' : 'false' }}"
                        wire:click="setViewMode('calendar')"
                        class="inline-flex items-center justify-center rounded-lg px-4 py-2 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer {{ $viewMode === 'calendar' ? 'bg-[#C25E38] text-white shadow-sm' : 'text-[#6E625F] hover:text-[#2C2523]' }}">
                    Calendário Mensal
                </button>
            </div>

            @if ($viewMode === 'list')
                <div class="flex flex-wrap gap-2" role="tablist" aria-label="Filtro de período da agenda">
                    <button type="button"
                            @click="activePeriod = 'upcoming'"
                            wire:click="setPeriodFilter('upcoming')"
                            :class="activePeriod === 'upcoming' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F] hover:border-[#C25E38] hover:text-[#2C2523]'"
                            class="inline-flex items-center justify-center rounded-xl px-4 py-2 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer">
                        Próximos Casamentos ({{ $scheduleSummary['upcomingCount'] }})
                    </button>

                    <button type="button"
                            @click="activePeriod = 'past'"
                            wire:click="setPeriodFilter('past')"
                            :class="activePeriod === 'past' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F] hover:border-[#C25E38] hover:text-[#2C2523]'"
                            class="inline-flex items-center justify-center rounded-xl px-4 py-2 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer">
                        Eventos Passados ({{ $scheduleSummary['pastCount'] }})
                    </button>

                    <button type="button"
                            @click="activePeriod = 'all'"
                            wire:click="setPeriodFilter('all')"
                            :class="activePeriod === 'all' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F] hover:border-[#C25E38] hover:text-[#2C2523]'"
                            class="inline-flex items-center justify-center rounded-xl px-4 py-2 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer">
                        Todos ({{ $scheduleSummary['totalEntriesCount'] }})
                    </button>
                </div>
            @else
                <div class="flex flex-wrap gap-2">
                    <button type="button"
                            @click="$dispatch('open-modal', { modal: 'vendor.block-dates', title: 'Bloquear Datas Indisponíveis', params: { presetDate: '{{ $selectedDate }}' }, maxWidth: 'lg' })"
                            class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                        </svg>
                        <span>Bloquear Datas</span>
                    </button>
                </div>
            @endif
        </div>

        {{-- Search & Status Filters --}}
        <div class="grid gap-3 sm:grid-cols-3">
            <div class="sm:col-span-2">
                <label for="schedule_search" class="sr-only">Buscar na agenda</label>
                <input id="schedule_search"
                       type="search"
                       wire:model.live.debounce.350ms="search"
                       placeholder="Buscar por nome do casal, cidade, local ou nota..."
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
            </div>

            <div>
                <label for="schedule_status_filter" class="sr-only">Filtrar por status</label>
                <select id="schedule_status_filter"
                        wire:model.live="statusFilter"
                        class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                    <option value="all">Todos os status</option>
                    @foreach ($statusLabels as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        {{-- Agenda Content (Lista ou Calendário Mensal) --}}
        <div wire:loading.class="opacity-60 transition-opacity" wire:target="setViewMode,setPeriodFilter,search,statusFilter,previousMonth,nextMonth,goToToday,selectDate,calendarMonth,calendarYear">
            @if ($viewMode === 'calendar')
                @php
                    $calendar = $this->calendar;
                    $calendarData = $this->calendarData;
                    $calendarEntriesByDate = $calendarData['entriesByDate'];
                    $undatedScheduleEntries = $calendarData['undatedEntries'];
                    $blockedDatesByDate = $calendarData['blockedDatesByDate'];
                    $selectedDateEntries = $calendarEntriesByDate->get($this->selectedDate, collect());
                    $selectedDateBlock = $blockedDatesByDate->get($this->selectedDate);
                @endphp
                @php
                    $activeDayDates = $calendarEntriesByDate->keys()
                        ->merge($blockedDatesByDate->keys())
                        ->unique()
                        ->values()
                        ->all();
                    $blockedDateKeys = $blockedDatesByDate->keys()->values()->all();
                @endphp
                <div wire:key="vendor-cal-view-{{ $calendarYear }}-{{ $calendarMonth }}"
                     x-data="{
                         activeDate: @js($selectedDate),
                         activeDayDates: @js($activeDayDates),
                         blockedDateKeys: @js($blockedDateKeys),
                         formatBrDate(iso) {
                             if (!iso || iso.length < 10) return '';
                             const [y, m, d] = iso.slice(0, 10).split('-');
                             return `${d}/${m}/${y}`;
                         }
                     }"
                     x-init="$wire.$watch('selectedDate', (v) => { if (v) activeDate = v; })"
                     class="space-y-6">
                    {{-- Month Navigation --}}
                    <x-calendar.month-nav
                        :month-label="$calendar['monthLabel']"
                        :month-options="$calendarMonthOptions"
                        :year-options="$calendarYearOptions"
                        month-id="vendor_cal_month"
                        year-id="vendor_cal_year" />

                    {{-- Semantic Legend --}}
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-[#6E625F]">
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-2.5 w-2.5 rounded-full bg-[#5A8F7B]"></span>
                            <span>Quitado</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-2.5 w-2.5 rounded-full bg-[#C25E38]"></span>
                            <span>Contratado</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-2.5 w-2.5 rounded-full bg-[#6E625F]"></span>
                            <span>Em Cotação</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <svg class="h-3.5 w-3.5 text-[#2C2523]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                            </svg>
                            <span>Data Bloqueada</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5 font-medium text-[#C25E38]">
                            <span class="inline-block h-2.5 w-2.5 rounded-sm bg-[#C25E38]"></span>
                            <span>Conflito (2+ casamentos no mesmo dia)</span>
                        </span>
                    </div>

                    {{-- Monthly Grid (Dom..Sáb) --}}
                    <x-calendar.month-grid :weekdays="$calendar['weekdays']">
                        @foreach ($calendar['days'] as $cell)
                            @php
                                $cellDate = $cell['date'];
                                $dayEntries = $calendarEntriesByDate->get($cellDate, collect());
                                $dayBlock = $blockedDatesByDate->get($cellDate);
                                $hasConflict = $dayEntries->count() >= 2;
                                $defaultBg = $dayBlock !== null
                                    ? 'bg-[#FBF9F7]'
                                    : ($cell['isCurrentMonth'] ? 'bg-[#FFFFFF] hover:bg-[#FBF9F7]' : 'bg-[#FBF9F7]/50 text-[#6E625F]/70');
                            @endphp
                            <x-calendar.day-cell
                                wire:key="vendor-cal-cell-{{ $cellDate }}"
                                :cell="$cell"
                                :default-bg="$defaultBg"
                                :badge-active="$cell['isToday']"
                                :data-date-conflict="$hasConflict ? $cellDate : null"
                                :data-date-blocked="$dayBlock !== null ? $cellDate : null">
                                @if ($hasConflict || $dayBlock !== null)
                                    <x-slot:topRight>
                                        <div class="flex items-center gap-1">
                                            @if ($hasConflict)
                                                <span title="Conflito de agenda: {{ $dayEntries->count() }} casamentos neste dia"
                                                      class="inline-flex items-center rounded-md bg-[#C25E38] px-1.5 py-0.5 text-[10px] font-bold tabular-nums text-white">
                                                    {{ $dayEntries->count() }}x
                                                </span>
                                            @endif
                                            @if ($dayBlock !== null)
                                                <span title="Bloqueado: {{ $dayBlock->displayLabel() }}"
                                                      class="inline-flex h-5 w-5 items-center justify-center rounded-md bg-[#EAE0DA] text-[#2C2523]">
                                                    <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                                                    </svg>
                                                </span>
                                            @endif
                                        </div>
                                    </x-slot:topRight>
                                @endif

                                {{-- Mobile Dots --}}
                                <div class="mt-1 flex flex-wrap items-center gap-1 lg:hidden">
                                    @foreach ($dayEntries->take(4) as $dotEntry)
                                        @php
                                            $dotColor = match ($dotEntry->status) {
                                                \App\Models\WeddingVendor::STATUS_PAID => 'bg-[#5A8F7B]',
                                                \App\Models\WeddingVendor::STATUS_CONTRACTED => 'bg-[#C25E38]',
                                                default => 'bg-[#6E625F]',
                                            };
                                        @endphp
                                        <span class="h-2 w-2 rounded-full {{ $dotColor }}"></span>
                                    @endforeach
                                    @if ($dayEntries->count() > 4)
                                        <span class="text-[10px] font-semibold text-[#6E625F]">+</span>
                                    @endif
                                </div>

                                {{-- Desktop Event Chips --}}
                                <div class="mt-1.5 hidden lg:flex lg:flex-col lg:gap-1">
                                    @if ($dayBlock !== null)
                                        <span class="truncate rounded-md border border-[#EAE0DA] bg-[#FBF9F7] px-1.5 py-0.5 text-[11px] font-medium text-[#2C2523]">
                                            Bloqueado: {{ $dayBlock->displayLabel() }}
                                        </span>
                                    @endif

                                    @foreach ($dayEntries->take(2) as $chipEntry)
                                        @php
                                            $chipClasses = match ($chipEntry->status) {
                                                \App\Models\WeddingVendor::STATUS_PAID => 'bg-[#EBF3F0] text-[#5A8F7B]',
                                                \App\Models\WeddingVendor::STATUS_CONTRACTED => 'bg-[#F9EBE6] text-[#C25E38]',
                                                default => 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F]',
                                            };
                                        @endphp
                                        <span class="truncate rounded-md px-1.5 py-0.5 text-[11px] font-semibold {{ $chipClasses }}">
                                            {{ $chipEntry->resolvedCoupleNames() }}
                                        </span>
                                    @endforeach

                                    @if ($dayEntries->count() > 2)
                                        <span class="text-[11px] font-semibold text-[#6E625F] tabular-nums">
                                            +{{ $dayEntries->count() - 2 }} mais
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
                                <h3 class="font-serif text-xl font-semibold text-[#2C2523] tabular-nums">
                                    <span x-text="'Agenda de ' + formatBrDate(activeDate)">Agenda de {{ $selectedDateFormatted }}</span>
                                </h3>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button type="button"
                                        x-show="! blockedDateKeys.includes(activeDate)"
                                        @if ($selectedDateBlock !== null) x-cloak @endif
                                        @click="$dispatch('open-modal', { modal: 'vendor.block-dates', title: 'Bloquear Datas Indisponíveis', params: { presetDate: activeDate }, maxWidth: 'lg' })"
                                        class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2.5 min-h-[44px] text-xs sm:text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                    <span x-text="'Bloquear ' + formatBrDate(activeDate)">Bloquear {{ $selectedDateFormatted }}</span>
                                </button>

                                <button type="button"
                                        @click="$dispatch('open-modal', { modal: 'vendor.schedule-entry', title: 'Novo Casamento na Agenda', params: { presetDate: activeDate }, maxWidth: '2xl' })"
                                        class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-4 py-2.5 min-h-[44px] text-xs sm:text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                                    <span x-text="'+ Novo Casamento em ' + formatBrDate(activeDate)">+ Novo Casamento em {{ $selectedDateFormatted }}</span>
                                </button>
                            </div>
                        </div>

                        @foreach ($activeDayDates as $dayKey)
                            @php
                                $dayPanelEntries = $calendarEntriesByDate->get($dayKey, collect());
                                $dayPanelBlock = $blockedDatesByDate->get($dayKey);
                                $dayPanelFormatted = \App\Support\CalendarMonthBuilder::formatBrazilianDate($dayKey);
                            @endphp
                            <div wire:key="vendor-day-panel-{{ $dayKey }}"
                                 x-show="activeDate === '{{ $dayKey }}'"
                                 @if ($dayKey !== $selectedDate) x-cloak @endif
                                 class="space-y-3">
                                @if ($dayPanelEntries->count() >= 2)
                                    <div role="alert"
                                         data-day-conflict-alert
                                         class="rounded-xl border border-[#C25E38] bg-[#F9EBE6] p-4 flex items-start gap-3">
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#C25E38] text-white">
                                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                                            </svg>
                                        </span>
                                        <div class="space-y-0.5">
                                            <p class="text-sm font-semibold text-[#2C2523]">
                                                Conflito de agenda: {{ $dayPanelEntries->count() }} casamentos na mesma data
                                            </p>
                                            <p class="text-xs text-[#6E625F]">
                                                Verifique se sua equipe consegue atender todos os eventos simultaneamente em {{ $dayPanelFormatted }}.
                                            </p>
                                        </div>
                                    </div>
                                @endif

                                @if ($dayPanelBlock !== null)
                                    <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                        <div class="flex items-start gap-3">
                                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#EAE0DA] text-[#2C2523]">
                                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                                                </svg>
                                            </span>
                                            <div class="space-y-1">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="inline-flex items-center rounded-lg bg-[#EAE0DA]/70 px-2.5 py-0.5 text-xs font-semibold text-[#2C2523]">
                                                        {{ $dayPanelBlock->blockTypeLabel() }}
                                                    </span>
                                                    <span class="text-xs text-[#6E625F] tabular-nums">{{ $dayPanelFormatted }}</span>
                                                </div>
                                                <p class="font-serif text-base font-semibold text-[#2C2523]">
                                                    {{ $dayPanelBlock->displayLabel() }}
                                                </p>
                                                @if (filled($dayPanelBlock->notes))
                                                    <p class="text-xs text-[#6E625F]">{{ $dayPanelBlock->notes }}</p>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="flex flex-wrap gap-2 shrink-0">
                                            <button type="button"
                                                    @click="$dispatch('open-modal', { modal: 'vendor.block-dates', title: 'Editar Bloqueio de Data', params: { blockId: {{ $dayPanelBlock->id }} }, maxWidth: 'lg' })"
                                                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                                Editar Bloqueio
                                            </button>
                                            <button type="button"
                                                    wire:click="deleteBlockedDate({{ $dayPanelBlock->id }})"
                                                    class="inline-flex items-center justify-center rounded-xl border border-[#5A8F7B]/40 bg-[#EBF3F0] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#5A8F7B] hover:bg-[#5A8F7B] hover:text-white transition-colors cursor-pointer">
                                                Desbloquear
                                            </button>
                                        </div>
                                    </article>
                                @endif

                                @foreach ($dayPanelEntries as $entry)
                                    @php
                                        $statusBadgeClasses = match ($entry->status) {
                                            \App\Models\WeddingVendor::STATUS_PAID => 'bg-[#EBF3F0] text-[#5A8F7B]',
                                            \App\Models\WeddingVendor::STATUS_CONTRACTED => 'bg-[#F9EBE6] text-[#C25E38]',
                                            default => 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#6E625F]',
                                        };
                                        $whatsappHref = $entry->whatsappUrl();
                                        $phoneHref = $entry->phoneHref();
                                    @endphp
                                    <article wire:key="cal-day-entry-{{ $entry->id }}"
                                             class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 space-y-3">
                                        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                                            <div class="space-y-1">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="inline-flex items-center rounded-lg px-2.5 py-0.5 text-xs font-semibold {{ $statusBadgeClasses }}">
                                                        {{ $entry->statusLabel() }}
                                                    </span>
                                                    <span class="inline-flex items-center rounded-lg bg-[#FBF9F7] border border-[#EAE0DA] px-2.5 py-0.5 text-xs font-medium text-[#6E625F]">
                                                        {{ $entry->originLabel() }}
                                                    </span>
                                                </div>
                                                <h4 class="font-serif text-lg font-semibold text-[#2C2523]">
                                                    {{ $entry->resolvedCoupleNames() }}
                                                </h4>
                                                <p class="text-xs text-[#6E625F]">
                                                    {{ $entry->resolvedEventCity() ?: 'Cidade a definir' }}
                                                    @if (filled($entry->resolvedEventVenue()))
                                                        • {{ $entry->resolvedEventVenue() }}
                                                    @endif
                                                </p>
                                            </div>

                                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                                @if ($whatsappHref !== null)
                                                    <a href="{{ $whatsappHref }}"
                                                       target="_blank"
                                                       rel="noopener noreferrer"
                                                       class="inline-flex items-center justify-center rounded-xl border border-[#5A8F7B]/40 bg-[#EBF3F0] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#5A8F7B] hover:bg-[#5A8F7B] hover:text-white transition-colors">
                                                        WhatsApp
                                                    </a>
                                                @elseif ($phoneHref !== null)
                                                    <a href="{{ $phoneHref }}"
                                                       class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                                                        Ligar
                                                    </a>
                                                @endif

                                                @if ($entry->isPlatformCouple())
                                                    <a href="{{ route('vendor.wedding.access', $entry->invite_token) }}"
                                                       wire:navigate
                                                       class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-white hover:bg-[#A84D2B] transition-colors">
                                                        {{ $entry->isCerimonialista() ? 'Painel Consolidado' : 'Ver Casamento' }}
                                                    </a>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-[#EAE0DA]">
                                            <div class="text-xs text-[#6E625F] tabular-nums">
                                                Contratado: <strong class="text-[#2C2523]">R$ {{ number_format((float) $entry->contracted_amount, 2, ',', '.') }}</strong>
                                                • Recebido: <strong class="text-[#5A8F7B]">R$ {{ number_format((float) $entry->paid_amount, 2, ',', '.') }}</strong>
                                            </div>

                                            <div class="flex flex-wrap items-center gap-2">
                                                @foreach ($statusLabels as $statusKey => $statusLabel)
                                                    @if ($entry->status !== $statusKey)
                                                        <button type="button"
                                                                wire:click="updateScheduleStatus({{ $entry->id }}, '{{ $statusKey }}')"
                                                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2 min-h-[44px] text-xs font-medium text-[#6E625F] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                                            Marcar {{ $statusLabel }}
                                                        </button>
                                                    @endif
                                                @endforeach

                                                <button type="button"
                                                        @click="$dispatch('open-modal', { modal: 'vendor.schedule-entry', title: 'Editar Casamento na Agenda', params: { entryId: {{ $entry->id }} }, maxWidth: '2xl' })"
                                                        class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                                    Editar
                                                </button>

                                                <button type="button"
                                                        wire:click="deleteScheduleEntry({{ $entry->id }})"
                                                        wire:confirm="{{ $entry->isPlatformCouple() && $entry->created_by_side === \App\Models\WeddingVendor::SIDE_COUPLE ? 'Desvincular este casamento da sua agenda? Os dados do casal serão mantidos.' : 'Tem certeza que deseja excluir este casamento da sua agenda?' }}"
                                                        class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-medium text-red-700 hover:bg-red-50 hover:border-red-300 transition-colors cursor-pointer">
                                                    {{ $entry->isPlatformCouple() && $entry->created_by_side === \App\Models\WeddingVendor::SIDE_COUPLE ? 'Desvincular' : 'Excluir' }}
                                                </button>
                                            </div>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        @endforeach

                        <div x-show="! activeDayDates.includes(activeDate)"
                             @if (in_array($selectedDate, $activeDayDates, true)) x-cloak @endif
                             class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FFFFFF] p-6 text-center space-y-2">
                            <p class="font-serif text-base font-semibold text-[#2C2523]">
                                <span x-text="'Nenhum casamento agendado para ' + formatBrDate(activeDate)">Nenhum casamento agendado para {{ $selectedDateFormatted }}</span>
                            </p>
                            <p class="text-xs text-[#6E625F]">
                                Você pode cadastrar um novo casamento nesta data ou bloqueá-la como indisponível.
                            </p>
                        </div>
                    </section>

                    {{-- Undated Schedule Entries --}}
                    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 space-y-4" aria-label="Casamentos sem data definida">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <h3 class="font-serif text-lg font-semibold text-[#2C2523]">
                                    Sem data definida
                                </h3>
                                <p class="text-xs text-[#6E625F]">
                                    Casamentos cadastrados que ainda aguardam confirmação de data para aparecer na grade mensal.
                                </p>
                            </div>
                            <span class="inline-flex items-center rounded-lg bg-[#FBF9F7] border border-[#EAE0DA] px-2.5 py-1 text-xs font-semibold tabular-nums text-[#2C2523]">
                                {{ $undatedScheduleEntries->count() }}
                            </span>
                        </div>

                        @if ($undatedScheduleEntries->isEmpty())
                            <p class="text-xs text-[#6E625F]">
                                Todos os casamentos filtrados já possuem data definida.
                            </p>
                        @else
                            <div class="grid gap-3 sm:grid-cols-2">
                                @foreach ($undatedScheduleEntries as $undated)
                                    <article wire:key="undated-entry-{{ $undated->id }}"
                                             class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 flex items-center justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="font-serif text-base font-semibold text-[#2C2523] truncate">
                                                {{ $undated->resolvedCoupleNames() }}
                                            </p>
                                            <p class="text-xs text-[#6E625F]">
                                                {{ $undated->statusLabel() }} • {{ $undated->resolvedEventCity() ?: 'Cidade a definir' }}
                                            </p>
                                        </div>
                                        <button type="button"
                                                @click="$dispatch('open-modal', { modal: 'vendor.schedule-entry', title: 'Editar Casamento na Agenda', params: { entryId: {{ $undated->id }} }, maxWidth: '2xl' })"
                                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer shrink-0">
                                            Definir Data
                                        </button>
                                    </article>
                                @endforeach
                            </div>
                        @endif
                    </section>
                </div>
            @else
                @php
                    $scheduleEntries = $this->scheduleEntries;
                @endphp
                @if ($scheduleEntries->isEmpty())
                <div class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-8 text-center space-y-3">
                    <p class="font-serif text-lg font-semibold text-[#2C2523]">
                        @if ($scheduleSummary['totalEntriesCount'] === 0)
                            Nenhum casamento na sua agenda ainda
                        @elseif ($periodFilter === 'past' && blank($search) && $statusFilter === 'all')
                            Nenhum evento passado encontrado
                        @else
                            Nenhum casamento encontrado para este filtro
                        @endif
                    </p>
                    <p class="text-sm text-[#6E625F] max-w-md mx-auto">
                        @if ($scheduleSummary['totalEntriesCount'] === 0)
                            Cadastre seus próximos casamentos manualmente com data, local, contato e valores do contrato, mesmo que os noivos ainda não usem a plataforma.
                        @else
                            Tente alterar o período selecionado, limpar a busca ou escolher outro status.
                        @endif
                    </p>
                    @if ($scheduleSummary['totalEntriesCount'] === 0)
                        <button type="button"
                                @click="$dispatch('open-modal', { modal: 'vendor.schedule-entry', title: 'Novo Casamento na Agenda', maxWidth: '2xl' })"
                                class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                            Cadastrar Primeiro Casamento
                        </button>
                    @endif
                </div>
            @else
            <div class="space-y-4">
                @foreach ($scheduleEntries as $entry)
                    <x-vendor.schedule-entry-card
                        wire:key="schedule-entry-{{ $entry->id }}"
                        :entry="$entry"
                        :status-labels="$statusLabels" />
                @endforeach

                @if ($scheduleEntries->hasPages())
                    <div class="pt-2">
                        {{ $scheduleEntries->links() }}
                    </div>
                @endif
            </div>
                @endif
            @endif
        </div>
    </section>
</div>

