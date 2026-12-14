<div class="space-y-6"
     x-data="{
         closeModals() {
             if ($wire.showPaymentModal) {
                 $wire.closePaymentModal();
             } else if ($wire.showItemModal) {
                 $wire.closeItemModal();
             }
         }
     }"
     @keydown.escape.window="closeModals()">
    <x-toast :message="$statusMessage" />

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
                        wire:click="openNewItemModal()"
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

            <div class="h-3 w-full overflow-hidden rounded-full bg-[#EAE0DA]/70">
                <div class="h-full rounded-full transition-all duration-300 {{ $summary['completion_percentage'] >= 100 ? 'bg-[#5A8F7B]' : 'bg-[#C25E38]' }}"
                     style="width: {{ min(100, $summary['completion_percentage']) }}%"></div>
            </div>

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
                            wire:click="openNewItemModal()"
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
                                    wire:click="openNewItemModal('{{ $phaseKey }}')"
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
                                    <button type="button"
                                            wire:click="toggleItemCompleted({{ $item->id }})"
                                            aria-label="Marcar {{ $item->title }} como Já temos"
                                            class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-xl border transition-colors cursor-pointer {{ $isDone ? 'border-[#5A8F7B] bg-[#5A8F7B] text-white' : 'border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F] hover:border-[#C25E38] hover:text-[#C25E38]' }}">
                                        @if ($isDone)
                                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                            </svg>
                                        @else
                                            <span class="h-4 w-4 rounded-md border-2 border-current"></span>
                                        @endif
                                    </button>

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
                                            <div class="inline-flex items-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-0.5">
                                                <button type="button"
                                                        wire:click="decrementQuantity({{ $item->id }})"
                                                        aria-label="Diminuir quantidade de {{ $item->title }}"
                                                        class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg text-sm font-bold text-[#2C2523] hover:bg-[#FFFFFF] cursor-pointer">
                                                    -
                                                </button>
                                                <span class="px-2.5 text-xs font-semibold tabular-nums text-[#2C2523]">
                                                    {{ $item->quantity_acquired }} / {{ $item->quantity_needed }}
                                                </span>
                                                <button type="button"
                                                        wire:click="incrementQuantity({{ $item->id }})"
                                                        aria-label="Aumentar quantidade de {{ $item->title }}"
                                                        class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg text-sm font-bold text-[#2C2523] hover:bg-[#FFFFFF] cursor-pointer">
                                                    +
                                                </button>
                                            </div>
                                        @endif
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($vendor !== null && $item->task_type === \App\Models\WeddingChecklistItem::TASK_TYPE_VENDOR_PAYMENT)
                                            <button type="button"
                                                    wire:click="openPaymentModal({{ $item->id }})"
                                                    class="inline-flex items-center justify-center rounded-xl border border-[#5A8F7B] bg-[#EBF3F0] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#5A8F7B] hover:bg-[#5A8F7B] hover:text-white transition-colors cursor-pointer">
                                                Registrar Pagamento
                                            </button>
                                        @endif

                                        <button type="button"
                                                wire:click="openEditItemModal({{ $item->id }})"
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

    {{-- Create / Edit Checklist Item Modal --}}
    @if ($showItemModal)
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-[#2C2523]/50 p-0 sm:p-4"
             role="dialog"
             aria-modal="true"
             aria-labelledby="checklist-item-modal-title">
            <div class="w-full sm:max-w-2xl max-h-[90vh] overflow-y-auto rounded-t-3xl sm:rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-xl space-y-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="checklist-item-modal-title" class="font-serif text-xl font-semibold text-[#2C2523]">
                        {{ $editingItemId !== null ? 'Editar Item do Checklist' : 'Adicionar Item ao Checklist' }}
                    </h2>
                    <button type="button"
                            wire:click="closeItemModal"
                            aria-label="Fechar modal"
                            class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-[#EAE0DA] text-[#6E625F] hover:text-[#2C2523] cursor-pointer">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form wire:submit="saveItem" class="space-y-4">
                    <div>
                        <label for="item_title" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Título do Item ou Tarefa
                        </label>
                        <input id="item_title"
                               type="text"
                               wire:model="title"
                               placeholder="Ex.: Alianças gravadas, Kit toalete, Confirmar RSVP..."
                               class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        @error('title')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="item_timeline_phase" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Fase do Cronograma
                            </label>
                            <select id="item_timeline_phase"
                                    wire:model="timeline_phase"
                                    class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                @foreach ($phaseLabels as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('timeline_phase')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="item_category" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Categoria
                            </label>
                            <select id="item_category"
                                    wire:model="category"
                                    class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                @foreach ($categoryLabels as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('category')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="item_is_essential" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Classificação
                            </label>
                            <select id="item_is_essential"
                                    wire:model.boolean="is_essential"
                                    class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                <option value="1">Indispensável para o casamento</option>
                                <option value="0">Opcional / Não obrigatório</option>
                            </select>
                        </div>

                        <div>
                            <label for="item_status" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Status Atual
                            </label>
                            <select id="item_status"
                                    wire:model="status"
                                    class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                @foreach ($statusLabels as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="item_quantity_needed" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Quantidade Necessária
                            </label>
                            <input id="item_quantity_needed"
                                   type="number"
                                   min="1"
                                   wire:model="quantity_needed"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('quantity_needed')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="item_quantity_acquired" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Quantidade Já Adquirida
                            </label>
                            <input id="item_quantity_acquired"
                                   type="number"
                                   min="0"
                                   wire:model="quantity_acquired"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('quantity_acquired')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="item_assigned_to" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Responsável
                            </label>
                            <select id="item_assigned_to"
                                    wire:model="assigned_to"
                                    class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                @foreach ($assignedToLabels as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="item_due_date" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Prazo (opcional)
                            </label>
                            <input id="item_due_date"
                                   type="date"
                                   wire:model="due_date"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('due_date')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <label for="item_vendor_id" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Vincular Fornecedor (opcional)
                            </label>
                            <select id="item_vendor_id"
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
                    </div>

                    <div>
                        <label for="item_notes" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Observações (opcional)
                        </label>
                        <textarea id="item_notes"
                                  rows="3"
                                  wire:model="notes"
                                  placeholder="Ex.: Guardado na casa da mãe, faltam apenas os tamanhos 37/38..."
                                  class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none"></textarea>
                        @error('notes')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="pt-3 border-t border-[#EAE0DA] flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
                        <button type="button"
                                wire:click="closeItemModal"
                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-5 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] cursor-pointer">
                            Cancelar
                        </button>
                        <button type="submit"
                                wire:loading.attr="disabled"
                                wire:target="saveItem"
                                class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-6 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60">
                            <span wire:loading.remove wire:target="saveItem">
                                {{ $editingItemId !== null ? 'Salvar Alterações' : 'Adicionar ao Checklist' }}
                            </span>
                            <span wire:loading wire:target="saveItem">Salvando...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Quick Vendor Payment Modal --}}
    @if ($showPaymentModal)
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-[#2C2523]/50 p-0 sm:p-4"
             role="dialog"
             aria-modal="true"
             aria-labelledby="checklist-payment-modal-title">
            <div class="w-full sm:max-w-md rounded-t-3xl sm:rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-xl space-y-5">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-[#5A8F7B]">
                            Atualizar Pagamento
                        </p>
                        <h2 id="checklist-payment-modal-title" class="font-serif text-xl font-semibold text-[#2C2523]">
                            {{ $paymentVendorName }}
                        </h2>
                    </div>
                    <button type="button"
                            wire:click="closePaymentModal"
                            aria-label="Fechar modal de pagamento"
                            class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-[#EAE0DA] text-[#6E625F] hover:text-[#2C2523] cursor-pointer">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form wire:submit="saveVendorPayment" class="space-y-4">
                    <div>
                        <label for="payment_contracted_amount" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Valor Fechado (R$)
                        </label>
                        <input id="payment_contracted_amount"
                               type="number"
                               step="0.01"
                               min="0"
                               wire:model="paymentContractedAmount"
                               class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        @error('paymentContractedAmount')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="payment_paid_amount" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Valor Já Pago (R$)
                        </label>
                        <input id="payment_paid_amount"
                               type="number"
                               step="0.01"
                               min="0"
                               wire:model="paymentPaidAmount"
                               class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        @error('paymentPaidAmount')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="pt-3 border-t border-[#EAE0DA] flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
                        <button type="button"
                                wire:click="closePaymentModal"
                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-5 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] cursor-pointer">
                            Cancelar
                        </button>
                        <button type="submit"
                                wire:loading.attr="disabled"
                                wire:target="saveVendorPayment"
                                class="inline-flex items-center justify-center rounded-xl bg-[#5A8F7B] px-6 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#497866] transition-colors cursor-pointer disabled:opacity-60">
                            <span wire:loading.remove wire:target="saveVendorPayment">Salvar Pagamento</span>
                            <span wire:loading wire:target="saveVendorPayment">Salvando...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
