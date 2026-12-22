<div class="space-y-6"
     x-data="{
         syncCityOptions(selectEl, uf, preferredCity = '') {
             const currentCity = preferredCity !== '' ? preferredCity : ($wire.city || '');
             $wire.city = window.syncBrazilCitySelect(selectEl, uf, currentCity, 'Selecione o estado primeiro', 'Selecione a cidade');
         }
     }">

    @if ($wedding === null)
        @include('livewire.wedding.partials.onboarding-form')
    @else
        {{-- Wedding Header + Countdown --}}
        <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5">
            <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
                <div class="space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                            {{ $user->roleLabel() }}
                        </span>
                        <span class="text-[#EAE0DA]">•</span>
                        <span class="text-xs text-[#6E625F]">Olá, {{ $user->name }}</span>
                    </div>

                    <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-[#2C2523]">
                        {{ $wedding->coupleTitle() }}
                    </h1>

                    <div class="flex flex-wrap items-center gap-2.5 text-sm text-[#6E625F]">
                        @if ($wedding->wedding_date !== null)
                            <span class="inline-flex items-center gap-1.5 rounded-xl bg-[#F9EBE6] px-3 py-1.5 text-xs font-semibold text-[#C25E38]">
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
                            <span>{{ $wedding->wedding_date->format('d/m/Y') }}</span>
                        @else
                            <span class="inline-flex items-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3 py-1.5 text-xs font-medium text-[#6E625F]">
                                Data a definir
                            </span>
                        @endif

                        <span>•</span>
                        <span>{{ $wedding->city }} - {{ $wedding->state }}</span>

                        @if (filled($wedding->venue_name))
                            <span>•</span>
                            <span>{{ $wedding->venue_name }}</span>
                        @endif
                    </div>

                    <p class="text-xs text-[#6E625F]">
                        Endereço do casal:
                        <a href="{{ route('gifts.public', ['slug' => $wedding->slug]) }}"
                           target="_blank"
                           rel="noopener noreferrer"
                           class="font-mono text-[#C25E38] hover:underline">/casamento/{{ $wedding->slug }}</a>
                    </p>

                    @if ($wedding->publicProfileUrl() !== null)
                        <div class="flex flex-wrap items-center gap-2 text-xs text-[#6E625F]">
                            <span>
                                Perfil para fornecedores:
                                <a href="{{ $wedding->publicProfileUrl() }}"
                                   target="_blank"
                                   rel="noopener noreferrer"
                                   class="font-mono text-[#C25E38] hover:underline">/noivos/{{ $wedding->slug }}</a>
                            </span>
                            <button type="button"
                                    x-data="{ url: @js($wedding->publicProfileUrl()) }"
                                    @click="window.copyToClipboard(url, 'Link do perfil dos noivos copiado!')"
                                    class="inline-flex items-center justify-center rounded-lg border border-[#EAE0DA] bg-[#FBF9F7] px-2.5 py-1 min-h-[32px] text-[11px] font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                Copiar link
                            </button>
                        </div>
                    @endif
                </div>

                <div class="flex flex-col sm:flex-row gap-2.5 shrink-0">
                    <button type="button"
                            @click="$dispatch('open-modal', { modal: 'wedding.settings', title: 'Dados do Casamento', maxWidth: 'xl' })"
                            class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                        Editar Casamento
                    </button>

                    <button type="button"
                            @click="$dispatch('open-modal', { modal: 'wedding.vendor-form', title: 'Novo Fornecedor / Contrato', maxWidth: '2xl' })"
                            class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                        + Novo Fornecedor
                    </button>
                </div>
            </div>

            {{-- Inline Quick Budget Edit --}}
            <form wire:submit="saveBudget" class="pt-4 border-t border-[#EAE0DA] flex flex-col sm:flex-row sm:items-end gap-3">
                <div class="flex-1 max-w-xs">
                    <label for="quick_estimated_budget" class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F] mb-1.5">
                        Orçamento Pretendido (R$)
                    </label>
                    <input id="quick_estimated_budget"
                           type="number"
                           step="0.01"
                           min="0"
                           wire:model="estimated_budget"
                           class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-semibold tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                    @error('estimated_budget')
                        <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit"
                        wire:loading.attr="disabled"
                        wire:target="saveBudget"
                        class="inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                    <span wire:loading.remove wire:target="saveBudget">Atualizar Orçamento</span>
                    <span wire:loading wire:target="saveBudget">Salvando...</span>
                </button>
            </form>
        </section>

        {{-- 4 Financial Summary Cards --}}
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" aria-label="Resumo financeiro do casamento">
            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1.5">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Orçamento Pretendido</p>
                <p class="font-serif text-2xl font-semibold tabular-nums text-[#2C2523]">
                    R$ {{ number_format((float) $wedding->estimated_budget, 2, ',', '.') }}
                </p>
                <p class="text-xs font-medium tabular-nums {{ $budgetBalance < 0 ? 'text-[#C25E38]' : 'text-[#5A8F7B]' }}">
                    @if ($budgetBalance < 0)
                        Estouro de R$ {{ number_format(abs($budgetBalance), 2, ',', '.') }}
                    @else
                        Saldo disponível: R$ {{ number_format($budgetBalance, 2, ',', '.') }}
                    @endif
                </p>
            </article>

            <article class="rounded-2xl border {{ $isOverBudget ? 'border-[#C25E38] bg-[#F9EBE6]/40' : 'border-[#EAE0DA] bg-[#FFFFFF]' }} p-5 shadow-sm space-y-1.5">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Total Fechado</p>
                <p class="font-serif text-2xl font-semibold tabular-nums {{ $isOverBudget ? 'text-[#C25E38]' : 'text-[#2C2523]' }}">
                    R$ {{ number_format($totalContracted, 2, ',', '.') }}
                </p>
                <p class="text-xs text-[#6E625F] tabular-nums">
                    Teto previsto nos itens: R$ {{ number_format($totalEstimatedVendors, 2, ',', '.') }}
                </p>
            </article>

            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1.5">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Total Pago</p>
                <p class="font-serif text-2xl font-semibold tabular-nums text-[#5A8F7B]">
                    R$ {{ number_format($totalPaid, 2, ',', '.') }}
                </p>
                @php
                    $paidPercent = $totalContracted > 0 ? min(100, (int) round(($totalPaid / $totalContracted) * 100)) : 0;
                @endphp
                <p class="text-xs text-[#6E625F] tabular-nums">
                    {{ $paidPercent }}% do valor fechado quitado
                </p>
            </article>

            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1.5">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Saldo a Pagar</p>
                <p class="font-serif text-2xl font-semibold tabular-nums text-[#2C2523]">
                    R$ {{ number_format($remainingToPay, 2, ',', '.') }}
                </p>
                <p class="text-xs text-[#6E625F] tabular-nums">
                    {{ $allVendorsCount }} {{ $allVendorsCount === 1 ? 'fornecedor cadastrado' : 'fornecedores cadastrados' }}
                </p>
            </article>
        </section>

        {{-- Global Budget Overrun Alert --}}
        @if ($isOverBudget)
            <section data-budget-alert="global"
                     role="alert"
                     class="rounded-2xl border border-[#C25E38] bg-[#F9EBE6] p-4 sm:p-5 flex items-start gap-3.5">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#C25E38] text-white">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                    </svg>
                </span>
                <div class="space-y-1">
                    <h2 class="font-serif text-base font-semibold text-[#2C2523]">
                        Alerta de estouro no orçamento geral
                    </h2>
                    <p class="text-sm text-[#2C2523] tabular-nums">
                        O total fechado (<strong>R$ {{ number_format($totalContracted, 2, ',', '.') }}</strong>) ultrapassou o orçamento pretendido (<strong>R$ {{ number_format((float) $wedding->estimated_budget, 2, ',', '.') }}</strong>) em <strong>R$ {{ number_format(abs($budgetBalance), 2, ',', '.') }}</strong>.
                    </p>
                </div>
            </section>
        @endif

        {{-- Checklist Quick Summary --}}
        @island(name: 'checklist-summary')
            @php
                $checklistSummary = $this->checklistSummary;
                $checklistPhaseLabels = \App\Models\WeddingChecklistItem::timelinePhaseLabels();
            @endphp
            @if ($checklistSummary !== null)
                <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-3"
                         aria-label="Resumo do checklist do Grande Dia">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-serif text-lg font-semibold text-[#2C2523]">
                                    Checklist do Grande Dia
                                </h2>
                                @if ($checklistSummary['recommended_phase'] !== null)
                                    <span class="inline-flex items-center rounded-lg bg-[#F9EBE6] px-2.5 py-0.5 text-xs font-semibold text-[#C25E38]">
                                        Fase atual: {{ $checklistPhaseLabels[$checklistSummary['recommended_phase']] ?? $checklistSummary['recommended_phase'] }}
                                    </span>
                                @endif
                            </div>

                            <p class="text-xs sm:text-sm text-[#6E625F] tabular-nums">
                                <strong class="font-semibold text-[#2C2523]">{{ $checklistSummary['completed_items'] }} de {{ $checklistSummary['total_items'] }} itens prontos</strong>
                                •
                                <strong class="font-semibold text-[#C25E38]">{{ $checklistSummary['essential_completed_items'] }} de {{ $checklistSummary['essential_total_items'] }} indispensáveis prontos</strong>
                                @if ($checklistSummary['overdue_essential_count'] > 0)
                                    • <span class="font-semibold text-[#C25E38]">{{ $checklistSummary['overdue_essential_count'] }} em atraso</span>
                                @endif
                            </p>
                        </div>

                        <div class="flex items-center gap-3 shrink-0">
                            <span class="font-serif text-xl font-semibold tabular-nums text-[#5A8F7B]">
                                {{ $checklistSummary['completion_percentage'] }}%
                            </span>
                            <a href="{{ route('checklist.index') }}"
                               wire:navigate
                               class="inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2 min-h-[44px] text-xs sm:text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors">
                                Abrir Checklist
                            </a>
                        </div>
                    </div>

                    <x-wedding.checklist-progress :percentage="$checklistSummary['completion_percentage']" />
                </section>
            @endif
        @endisland

        {{-- Upcoming Calendar Events Summary --}}
        @island(name: 'upcoming-events')
            @php
                $upcomingEvents = $this->upcomingEvents;
            @endphp
            <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-3"
                     aria-label="Próximos compromissos do casamento"
                     data-upcoming-events-card>
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="space-y-0.5">
                        <h2 class="font-serif text-lg font-semibold text-[#2C2523]">
                            Próximos Compromissos
                        </h2>
                        <p class="text-xs sm:text-sm text-[#6E625F]">
                            Reuniões, degustações, provas e vencimentos agendados no calendário.
                        </p>
                    </div>

                    <a href="{{ route('calendar.index') }}"
                       wire:navigate
                       class="inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2 min-h-[44px] text-xs sm:text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors shrink-0">
                        Abrir Calendário
                    </a>
                </div>

                @if ($upcomingEvents->isEmpty())
                    <div class="rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 text-xs text-[#6E625F]">
                        Nenhum compromisso futuro agendado ainda. Use o calendário para organizar reuniões e provas com fornecedores.
                    </div>
                @else
                    <div class="grid gap-3 sm:grid-cols-3">
                        @foreach ($upcomingEvents as $upcomingEvent)
                            <article wire:key="dashboard-upcoming-event-{{ $upcomingEvent->id }}"
                                     class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-3.5 space-y-1.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="inline-flex items-center rounded-lg bg-[#F9EBE6] px-2 py-0.5 text-[11px] font-semibold text-[#C25E38]">
                                        {{ $upcomingEvent->eventTypeLabel() }}
                                    </span>
                                    <span class="text-xs font-semibold tabular-nums text-[#2C2523]">
                                        {{ $upcomingEvent->event_date->format('d/m/Y') }}
                                    </span>
                                </div>
                                <h3 class="font-serif text-sm font-semibold text-[#2C2523] truncate">
                                    {{ $upcomingEvent->title }}
                                </h3>
                                <p class="text-xs text-[#6E625F] truncate">
                                    @if ($upcomingEvent->timeRangeLabel() !== null)
                                        <span class="tabular-nums font-medium text-[#2C2523]">{{ $upcomingEvent->timeRangeLabel() }}</span>
                                    @endif
                                    @if ($upcomingEvent->vendor !== null)
                                        {{ $upcomingEvent->timeRangeLabel() !== null ? '• ' : '' }}{{ $upcomingEvent->vendor->vendor_name }}
                                    @elseif (filled($upcomingEvent->location))
                                        {{ $upcomingEvent->timeRangeLabel() !== null ? '• ' : '' }}{{ $upcomingEvent->location }}
                                    @endif
                                </p>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>
        @endisland

        {{-- Vendors & Autonomous Contracts List --}}
        <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                        Fornecedores e Contratos
                    </h2>
                    <p class="text-sm text-[#6E625F]">
                        Cadastre e acompanhe fornecedores externos mesmo que eles ainda não utilizem a plataforma.
                    </p>
                </div>

                <div class="flex flex-wrap gap-2.5 shrink-0">
                    <a href="{{ route('showcase.index') }}"
                       wire:navigate
                       class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                        Explorar Vitrine
                    </a>

                    <button type="button"
                            @click="$dispatch('open-modal', { modal: 'wedding.vendor-form', title: 'Novo Fornecedor / Contrato', maxWidth: '2xl' })"
                            class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer shrink-0">
                        + Adicionar Fornecedor
                    </button>
                </div>
            </div>

            {{-- Filters --}}
            <div class="grid gap-3 sm:grid-cols-3">
                <div>
                    <label for="vendor_search" class="sr-only">Buscar fornecedor</label>
                    <input id="vendor_search"
                           type="search"
                           wire:model.live.debounce.350ms="search"
                           placeholder="Buscar por nome, contato ou nota..."
                           class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                </div>

                <div>
                    <label for="vendor_category_filter" class="sr-only">Filtrar por categoria</label>
                    <select id="vendor_category_filter"
                            wire:model.live="categoryFilter"
                            class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        <option value="all">Todas as categorias</option>
                        @foreach ($categoryLabels as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="vendor_status_filter" class="sr-only">Filtrar por status</label>
                    <select id="vendor_status_filter"
                            wire:model.live="statusFilter"
                            class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        <option value="all">Todos os status</option>
                        @foreach ($statusLabels as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Scannable Mobile-First Vendor Cards --}}
            <div wire:loading.class="opacity-60 transition-opacity" wire:target="search,categoryFilter,statusFilter">
                @if ($vendors->isEmpty())
                    <div class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-8 text-center space-y-3">
                        <p class="font-serif text-lg font-semibold text-[#2C2523]">
                            {{ $allVendorsCount === 0 ? 'Nenhum fornecedor cadastrado ainda' : 'Nenhum fornecedor encontrado para este filtro' }}
                        </p>
                        <p class="text-sm text-[#6E625F] max-w-md mx-auto">
                            {{ $allVendorsCount === 0
                                ? 'Adicione seu primeiro fornecedor manualmente com teto previsto, valor fechado, pagamentos e link exclusivo de convite.'
                                : 'Tente limpar a busca ou selecionar outra categoria/status.' }}
                        </p>
                        @if ($allVendorsCount === 0)
                            <button type="button"
                                    @click="$dispatch('open-modal', { modal: 'wedding.vendor-form', title: 'Novo Fornecedor / Contrato', maxWidth: '2xl' })"
                                    class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                                Cadastrar Primeiro Fornecedor
                            </button>
                        @endif
                    </div>
                @else
                    <div class="space-y-4">
                        @foreach ($vendors as $vendor)
                            <x-wedding.vendor-card wire:key="vendor-{{ $vendor->id }}" :vendor="$vendor" />
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endif

    <livewire:shared.api-token-card key="couple-dashboard-api-token-card" />
</div>

