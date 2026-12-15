<div class="space-y-6">

    @php
        $recommendedPhase = $summary['recommended_phase'];
        $overduePhases = $summary['overdue_phases'];
    @endphp

    {{-- Header & Overall Progress --}}
    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                        Checklist &amp; Lista do Grande Dia
                    </span>
                    <span class="text-[#EAE0DA]">•</span>
                    <span class="text-xs text-[#6E625F]">{{ $wedding->coupleTitle() }}</span>
                </div>

                <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-[#2C2523]">
                    Organização por Linha do Tempo
                </h1>

                <div class="flex flex-wrap items-center gap-2 text-xs text-[#6E625F]">
                    @if ($recommendedPhase !== null)
                        <span class="inline-flex items-center gap-1.5 rounded-xl bg-[#F9EBE6] px-3 py-1.5 font-semibold text-[#C25E38]"
                              data-recommended-phase="{{ $recommendedPhase }}">
                            Fase Atual Recomendada: {{ $phaseLabels[$recommendedPhase] ?? $recommendedPhase }}
                        </span>
                    @else
                        <span class="inline-flex items-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3 py-1.5 font-medium text-[#6E625F]">
                            Defina a data do casamento no painel para destacar sua fase atual
                        </span>
                    @endif

                    @if ($daysUntilWedding !== null)
                        <span class="tabular-nums font-medium text-[#2C2523]">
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
                </div>
            </div>

            <div class="flex flex-col sm:flex-row gap-2.5 shrink-0">
                <a href="{{ route('dashboard') }}"
                   wire:navigate
                   class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                    Voltar ao Painel
                </a>

                <button type="button"
                        @click="$dispatch('open-modal', { modal: 'wedding.checklist-item', title: 'Adicionar Item ao Checklist', maxWidth: '2xl' })"
                        class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                    + Adicionar item
                </button>
            </div>
        </div>

        {{-- Main Progress Bar + Essential Progress --}}
        <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 sm:p-5 space-y-3">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div class="space-y-0.5">
                    <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                        Progresso Geral do Grande Dia
                    </p>
                    <p class="text-sm font-medium text-[#2C2523] tabular-nums">
                        <strong class="font-semibold">{{ $summary['completed_items'] }} de {{ $summary['total_items'] }} itens prontos</strong>
                        <span class="text-[#6E625F]">•</span>
                        <strong class="font-semibold text-[#C25E38]">{{ $summary['essential_completed_items'] }} de {{ $summary['essential_total_items'] }} indispensáveis prontos</strong>
                    </p>
                </div>

                <div class="flex items-center gap-3">
                    @if ($summary['vendor_tasks_total'] > 0)
                        <span class="inline-flex items-center rounded-lg border border-[#EAE0DA] bg-[#FFFFFF] px-2.5 py-1 text-xs font-medium tabular-nums text-[#6E625F]">
                            Fornecedores: {{ $summary['vendor_tasks_completed'] }}/{{ $summary['vendor_tasks_total'] }}
                        </span>
                    @endif

                    <span class="font-serif text-2xl font-semibold tabular-nums text-[#5A8F7B]">
                        {{ $summary['completion_percentage'] }}%
                    </span>
                </div>
            </div>

            <x-wedding.checklist-progress :percentage="$summary['completion_percentage']" height="h-3" />

            @if ($summary['overdue_essential_count'] > 0)
                <div data-checklist-overdue-alert
                     class="rounded-xl border border-[#C25E38]/40 bg-[#F9EBE6] px-3.5 py-2.5 text-xs font-medium text-[#2C2523] flex items-center gap-2">
                    <span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-[#C25E38] text-white font-semibold tabular-nums">
                        {{ $summary['overdue_essential_count'] }}
                    </span>
                    <span>
                        {{ $summary['overdue_essential_count'] === 1 ? 'Existe 1 item indispensável de fase anterior ainda pendente.' : "Existem {$summary['overdue_essential_count']} itens indispensáveis de fases anteriores ainda pendentes." }}
                    </span>
                </div>
            @endif
        </div>

        {{-- 3 Compact Status Cards --}}
        <div class="grid gap-3 grid-cols-1 sm:grid-cols-3" aria-label="Resumo do status do checklist">
            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Falta Providenciar</p>
                <p class="font-serif text-2xl font-semibold tabular-nums text-[#2C2523]">
                    {{ $summary['pending_items'] }}
                </p>
                <p class="text-xs text-[#6E625F]">Itens pendentes ou a pagar</p>
            </article>

            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Completando</p>
                <p class="font-serif text-2xl font-semibold tabular-nums text-[#C25E38]">
                    {{ $summary['in_progress_items'] }}
                </p>
                <p class="text-xs text-[#6E625F]">Em andamento, cotação ou parcial</p>
            </article>

            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Já Temos / Pronto</p>
                <p class="font-serif text-2xl font-semibold tabular-nums text-[#5A8F7B]">
                    {{ $summary['completed_items'] }}
                </p>
                <p class="text-xs text-[#6E625F]">Concluídos, contratados ou quitados</p>
            </article>
        </div>
    </section>

    {{-- 1-Click Starter Suggestions Banner --}}
    @if (! $hasGeneralItems)
        <section class="rounded-2xl border border-dashed border-[#C25E38]/60 bg-[#F9EBE6]/50 p-6 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div class="space-y-1.5">
                    <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                        Comece com a lista curada do Grande Dia
                    </h2>
                    <p class="text-sm text-[#6E625F] max-w-2xl">
                        Carregue com 1 clique os itens essenciais e opcionais distribuídos por linha do tempo (de 12+ meses até a semana do casamento). Depois, você pode editar ou remover qualquer item livremente.
                    </p>
                </div>

                <button type="button"
                        wire:click="loadDefaultSuggestions"
                        wire:loading.attr="disabled"
                        wire:target="loadDefaultSuggestions"
                        class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer shrink-0 disabled:opacity-60">
                    <span wire:loading.remove wire:target="loadDefaultSuggestions">Carregar sugestões do Grande Dia</span>
                    <span wire:loading wire:target="loadDefaultSuggestions">Carregando...</span>
                </button>
            </div>
        </section>
    @endif

    {{-- Filters Bar (Mobile-First min-h-[44px]) --}}
    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-4">
        {{-- Timeline Phase Pills --}}
        <div class="space-y-2">
            <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                Linha do Tempo (Cronograma)
            </p>
            <div class="flex flex-wrap gap-2">
                <button type="button"
                        wire:click="setPhaseFilter('all')"
                        class="inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $phaseFilter === 'all' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38]' }}">
                    Todas as Fases
                </button>

                @foreach ($phaseShortLabels as $phaseKey => $phaseShort)
                    @php
                        $isRecommended = $recommendedPhase === $phaseKey;
                        $hasOverdue = in_array($phaseKey, $overduePhases, true);
                    @endphp
                    <button type="button"
                            wire:click="setPhaseFilter('{{ $phaseKey }}')"
                            class="inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $phaseFilter === $phaseKey ? 'bg-[#C25E38] text-white' : ($isRecommended ? 'border border-[#C25E38] bg-[#F9EBE6] text-[#C25E38]' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38]') }}">
                        <span>{{ $phaseShort }}</span>
                        @if ($isRecommended)
                            <span class="rounded-md px-1.5 py-0.5 text-[10px] font-bold uppercase {{ $phaseFilter === $phaseKey ? 'bg-white/20 text-white' : 'bg-[#C25E38] text-white' }}">
                                Atual
                            </span>
                        @elseif ($hasOverdue)
                            <span class="h-2 w-2 rounded-full {{ $phaseFilter === $phaseKey ? 'bg-white' : 'bg-[#C25E38]' }}" title="Itens indispensáveis pendentes"></span>
                        @endif
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Relevance + Status Pills --}}
        <div class="grid gap-4 lg:grid-cols-2">
            <div class="space-y-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                    Prioridade
                </p>
                <div class="flex flex-wrap gap-2">
                    <button type="button"
                            wire:click="setEssentialFilter('all')"
                            class="inline-flex items-center rounded-xl px-3.5 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $essentialFilter === 'all' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F] hover:border-[#C25E38]' }}">
                        Todos
                    </button>
                    <button type="button"
                            wire:click="setEssentialFilter('essential')"
                            class="inline-flex items-center rounded-xl px-3.5 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $essentialFilter === 'essential' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38]' }}">
                        Indispensáveis
                    </button>
                    <button type="button"
                            wire:click="setEssentialFilter('optional')"
                            class="inline-flex items-center rounded-xl px-3.5 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $essentialFilter === 'optional' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F] hover:border-[#C25E38]' }}">
                        Opcionais (Não obrigatórios)
                    </button>
                </div>
            </div>

            <div class="space-y-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                    Status
                </p>
                <div class="flex flex-wrap gap-2">
                    <button type="button"
                            wire:click="setStatusFilter('all')"
                            class="inline-flex items-center rounded-xl px-3.5 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $statusFilter === 'all' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F] hover:border-[#C25E38]' }}">
                        Todos
                    </button>
                    <button type="button"
                            wire:click="setStatusFilter('pendente')"
                            class="inline-flex items-center rounded-xl px-3.5 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $statusFilter === 'pendente' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F] hover:border-[#C25E38]' }}">
                        Falta
                    </button>
                    <button type="button"
                            wire:click="setStatusFilter('em_andamento')"
                            class="inline-flex items-center rounded-xl px-3.5 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $statusFilter === 'em_andamento' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38]' }}">
                        Completando
                    </button>
                    <button type="button"
                            wire:click="setStatusFilter('concluido')"
                            class="inline-flex items-center rounded-xl px-3.5 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $statusFilter === 'concluido' ? 'bg-[#5A8F7B] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#5A8F7B] hover:border-[#5A8F7B]' }}">
                        Já Temos
                    </button>
                </div>
            </div>
        </div>

        {{-- Category & Search --}}
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label for="checklist_category_filter" class="sr-only">Filtrar por categoria</label>
                <select id="checklist_category_filter"
                        wire:model.live="categoryFilter"
                        class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                    <option value="all">Todas as categorias</option>
                    @foreach ($categoryLabels as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="checklist_search" class="sr-only">Buscar item do checklist</label>
                <input id="checklist_search"
                       type="search"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Buscar por item, fornecedor ou observação..."
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
            </div>
        </div>
    </section>

    {{-- Grouped Timeline Phases --}}
    <div wire:loading.class="opacity-60 transition-opacity"
         wire:target="phaseFilter,essentialFilter,statusFilter,categoryFilter,search"
         class="space-y-6">
        @if (empty($groupedPhases))
            <section class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FFFFFF] p-8 text-center space-y-3">
                <p class="font-serif text-lg font-semibold text-[#2C2523]">
                    Nenhum item encontrado para os filtros selecionados
                </p>
                <p class="text-sm text-[#6E625F] max-w-md mx-auto">
                    Limpe os filtros, adicione um novo item ou carregue as sugestões do Grande Dia para começar.
                </p>
                <div class="flex flex-wrap justify-center gap-2.5 pt-2">
                    <button type="button"
                            @click="$dispatch('open-modal', { modal: 'wedding.checklist-item', title: 'Adicionar Item ao Checklist', maxWidth: '2xl' })"
                            class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                        + Adicionar item
                    </button>
                </div>
            </section>
        @else
            @foreach ($groupedPhases as $phaseKey => $phaseItems)
                @php
                    $isCurrentPhase = $recommendedPhase === $phaseKey;
                    $phaseHasOverdue = in_array($phaseKey, $overduePhases, true);
                    $phaseDoneCount = $phaseItems->where('status', \App\Models\WeddingChecklistItem::STATUS_CONCLUIDO)->count();
                @endphp

                <section data-timeline-phase="{{ $phaseKey }}"
                         class="rounded-2xl border {{ $isCurrentPhase ? 'border-[#C25E38]' : 'border-[#EAE0DA]' }} bg-[#FFFFFF] p-5 sm:p-6 shadow-sm space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 border-b border-[#EAE0DA]">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                                    {{ $phaseLabels[$phaseKey] ?? $phaseKey }}
                                </h2>

                                @if ($isCurrentPhase)
                                    <span class="inline-flex items-center rounded-lg bg-[#F9EBE6] px-2.5 py-1 text-xs font-semibold text-[#C25E38]">
                                        Fase Atual Recomendada
                                    </span>
                                @endif

                                @if ($phaseHasOverdue)
                                    <span class="inline-flex items-center rounded-lg bg-[#C25E38] px-2.5 py-1 text-xs font-semibold text-white">
                                        Indispensáveis pendentes
                                    </span>
                                @endif
                            </div>

                            <p class="text-xs text-[#6E625F]">
                                {{ $phaseDescriptions[$phaseKey] ?? '' }}
                            </p>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <span class="text-xs font-semibold tabular-nums text-[#6E625F]">
                                {{ $phaseDoneCount }}/{{ $phaseItems->count() }} prontos
                            </span>
                            <button type="button"
                                    @click="$dispatch('open-modal', { modal: 'wedding.checklist-item', title: 'Adicionar Item ao Checklist', params: { presetPhase: '{{ $phaseKey }}' }, maxWidth: '2xl' })"
                                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3 py-1.5 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                + Nesta fase
                            </button>
                        </div>
                    </div>

                    <div class="space-y-3">
                        @foreach ($phaseItems as $item)
                            @php
                                $isDone = $item->status === \App\Models\WeddingChecklistItem::STATUS_CONCLUIDO;
                                $isInProgress = $item->status === \App\Models\WeddingChecklistItem::STATUS_EM_ANDAMENTO;
                                $vendor = $item->vendor;
                            @endphp

                            <article wire:key="checklist-item-{{ $item->id }}"
                                     data-checklist-item="{{ $item->id }}"
                                     class="rounded-2xl border {{ $isDone ? 'border-[#5A8F7B]/35 bg-[#EBF3F0]/25' : ($item->isOverdueForRecommendedPhase($recommendedPhase) ? 'border-[#C25E38]/50 bg-[#F9EBE6]/20' : 'border-[#EAE0DA] bg-[#FFFFFF]') }} p-4 sm:p-5 space-y-3">
                                <div class="flex items-start gap-3">
                                    {{-- 1-tap "Já temos" checkbox --}}
                                    <x-wedding.checklist-check-button
                                        wire:click="toggleItemCompleted({{ $item->id }})"
                                        :done="$isDone"
                                        :label="'Marcar '.$item->title.' como Já temos'" />

                                    <div class="flex-1 min-w-0 space-y-2">
                                        {{-- Badges --}}
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            @if ($item->is_essential)
                                                <span class="inline-flex items-center rounded-lg bg-[#F9EBE6] px-2.5 py-0.5 text-[11px] font-semibold text-[#C25E38]">
                                                    Indispensável
                                                </span>
                                            @else
                                                <span class="inline-flex items-center rounded-lg border border-[#EAE0DA] bg-[#FBF9F7] px-2.5 py-0.5 text-[11px] font-medium text-[#6E625F]">
                                                    Opcional
                                                </span>
                                            @endif

                                            <span class="inline-flex items-center rounded-lg border border-[#EAE0DA] bg-[#FFFFFF] px-2.5 py-0.5 text-[11px] font-medium text-[#2C2523]">
                                                {{ $phaseShortLabels[$item->timeline_phase] ?? $item->timeline_phase }}
                                            </span>

                                            <span class="inline-flex items-center rounded-lg bg-[#FBF9F7] px-2.5 py-0.5 text-[11px] text-[#6E625F]">
                                                {{ $item->categoryLabel() }}
                                            </span>

                                            @if ($item->isVendorTask())
                                                <span class="inline-flex items-center rounded-lg bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B]">
                                                    {{ $item->taskTypeLabel() }}
                                                </span>
                                            @endif
                                        </div>

                                        {{-- Title & Meta --}}
                                        <div class="space-y-1">
                                            <h3 class="font-serif text-base sm:text-lg font-semibold {{ $isDone ? 'line-through text-[#6E625F]' : 'text-[#2C2523]' }}">
                                                {{ $item->title }}
                                            </h3>

                                            @if ($vendor !== null)
                                                <p class="text-xs text-[#6E625F] tabular-nums">
                                                    Fornecedor: <strong class="font-medium text-[#2C2523]">{{ $vendor->vendor_name }}</strong>
                                                    @if ($item->task_type === \App\Models\WeddingChecklistItem::TASK_TYPE_VENDOR_PAYMENT)
                                                        • Pago:
                                                        <strong class="font-semibold text-[#5A8F7B]">R$ {{ number_format((float) $vendor->paid_amount, 2, ',', '.') }}</strong>
                                                        de
                                                        <strong class="font-semibold text-[#2C2523]">R$ {{ number_format((float) $vendor->contracted_amount, 2, ',', '.') }}</strong>
                                                    @else
                                                        • Status do contrato: <strong class="font-medium text-[#2C2523]">{{ $vendor->statusLabel() }}</strong>
                                                    @endif
                                                </p>
                                            @endif

                                            <p class="text-xs text-[#6E625F] flex flex-wrap items-center gap-x-3 gap-y-1">
                                                <span>Responsável: <strong class="font-medium text-[#2C2523]">{{ $item->assignedToLabel($wedding) }}</strong></span>
                                                @if ($item->due_date !== null)
                                                    <span class="tabular-nums">Prazo: {{ $item->due_date->format('d/m/Y') }}</span>
                                                @endif
                                                @if ($item->completed_at !== null && $isDone)
                                                    <span class="tabular-nums text-[#5A8F7B]">Concluído em {{ $item->completed_at->format('d/m/Y') }}</span>
                                                @endif
                                            </p>

                                            @if (filled($item->notes))
                                                <p class="text-xs sm:text-sm text-[#6E625F] leading-relaxed">
                                                    {{ $item->notes }}
                                                </p>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                {{-- Controls Row: Quantity, Quick Status, Payment/Edit/Delete --}}
                                <div class="pt-3 border-t border-[#EAE0DA] flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                                    <div class="flex flex-wrap items-center gap-2">
                                        {{-- 3-State Quick Switcher --}}
                                        @foreach ($statusLabels as $statusKey => $statusLabel)
                                            @php
                                                $isActiveStatus = $item->status === $statusKey;
                                                $activeClasses = match ($statusKey) {
                                                    \App\Models\WeddingChecklistItem::STATUS_CONCLUIDO => 'bg-[#5A8F7B] text-white',
                                                    \App\Models\WeddingChecklistItem::STATUS_EM_ANDAMENTO => 'bg-[#C25E38] text-white',
                                                    default => 'border border-[#C25E38] bg-[#F9EBE6] text-[#C25E38]',
                                                };
                                            @endphp
                                            <button type="button"
                                                    wire:click="setItemStatus({{ $item->id }}, '{{ $statusKey }}')"
                                                    class="inline-flex items-center justify-center rounded-xl px-3 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $isActiveStatus ? $activeClasses : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F] hover:border-[#C25E38] hover:text-[#C25E38]' }}">
                                                {{ $statusLabel }}
                                            </button>
                                        @endforeach

                                        {{-- Quantity +/- Controls when quantity_needed > 1 --}}
                                        @if ($item->quantity_needed > 1)
                                            <x-wedding.checklist-quantity-stepper :item="$item" />
                                        @endif
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($vendor !== null && $item->task_type === \App\Models\WeddingChecklistItem::TASK_TYPE_VENDOR_PAYMENT)
                                            <button type="button"
                                                    @click="$dispatch('open-modal', { modal: 'wedding.checklist-payment', title: 'Atualizar Pagamento', subtitle: @js($vendor->vendor_name), params: { itemId: {{ $item->id }} }, maxWidth: 'md' })"
                                                    class="inline-flex items-center justify-center rounded-xl border border-[#5A8F7B] bg-[#EBF3F0] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#5A8F7B] hover:bg-[#5A8F7B] hover:text-white transition-colors cursor-pointer">
                                                Registrar Pagamento
                                            </button>
                                        @endif

                                        <button type="button"
                                                @click="$dispatch('open-modal', { modal: 'wedding.checklist-item', title: 'Editar Item do Checklist', params: { itemId: {{ $item->id }} }, maxWidth: '2xl' })"
                                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                            Editar
                                        </button>

                                        <button type="button"
                                                wire:click="deleteItem({{ $item->id }})"
                                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#6E625F] hover:border-red-300 hover:text-red-600 transition-colors cursor-pointer">
                                            Remover
                                        </button>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endforeach
        @endif
    </div>
</div>
