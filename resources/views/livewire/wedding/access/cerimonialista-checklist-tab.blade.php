<div>
    <x-toast :message="$statusMessage" />

    @php
        $checklistSummary = $this->checklistSummary;
        $checklistGroupedPhases = $this->groupedPhases;
    @endphp

    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5"
             aria-label="Checklist do Grande Dia para conferência do cerimonialista">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="space-y-1">
                <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                    Checklist do Grande Dia
                </h2>
                <p class="text-sm text-[#6E625F] tabular-nums">
                    <strong class="font-semibold text-[#2C2523]">{{ $checklistSummary['completed_items'] }} de {{ $checklistSummary['total_items'] }} itens conferidos</strong>
                    •
                    <strong class="font-semibold text-[#C25E38]">{{ $checklistSummary['essential_completed_items'] }} de {{ $checklistSummary['essential_total_items'] }} indispensáveis prontos</strong>
                </p>
            </div>

            <span class="font-serif text-2xl font-semibold tabular-nums text-[#5A8F7B]">
                {{ $checklistSummary['completion_percentage'] }}%
            </span>
        </div>

        <div class="h-2.5 w-full overflow-hidden rounded-full bg-[#EAE0DA]/70">
            <div class="h-full rounded-full transition-all duration-300 {{ $checklistSummary['completion_percentage'] >= 100 ? 'bg-[#5A8F7B]' : 'bg-[#C25E38]' }}"
                 style="width: {{ min(100, $checklistSummary['completion_percentage']) }}%"></div>
        </div>

        @if ($checklistSummary['total_items'] === 0)
            <div class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-6 text-center text-sm text-[#6E625F]">
                Os noivos ainda não adicionaram itens ao checklist do Grande Dia.
            </div>
        @else
            {{-- Filters --}}
            <div class="space-y-3">
                <div class="flex flex-wrap gap-2">
                    <button type="button"
                            wire:click="setChecklistPhaseFilter('all')"
                            class="inline-flex items-center rounded-xl px-3 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $checklistPhaseFilter === 'all' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38]' }}">
                        Todas as Fases
                    </button>
                    @foreach ($checklistPhaseShortLabels as $phaseKey => $phaseShort)
                        <button type="button"
                                wire:click="setChecklistPhaseFilter('{{ $phaseKey }}')"
                                class="inline-flex items-center rounded-xl px-3 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $checklistPhaseFilter === $phaseKey ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38]' }}">
                            {{ $phaseShort }}
                        </button>
                    @endforeach
                </div>

                <div class="flex flex-wrap gap-2">
                    <button type="button"
                            wire:click="setChecklistEssentialFilter('all')"
                            class="inline-flex items-center rounded-xl px-3 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $checklistEssentialFilter === 'all' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F]' }}">
                        Todos
                    </button>
                    <button type="button"
                            wire:click="setChecklistEssentialFilter('essential')"
                            class="inline-flex items-center rounded-xl px-3 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $checklistEssentialFilter === 'essential' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523]' }}">
                        Indispensáveis
                    </button>
                    <button type="button"
                            wire:click="setChecklistEssentialFilter('optional')"
                            class="inline-flex items-center rounded-xl px-3 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $checklistEssentialFilter === 'optional' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F]' }}">
                        Opcionais
                    </button>
                    <span class="hidden sm:inline-block w-px bg-[#EAE0DA] mx-1"></span>
                    @foreach (['all' => 'Todos os status', 'pendente' => 'Falta', 'em_andamento' => 'Completando', 'concluido' => 'Conferidos'] as $stKey => $stLabel)
                        <button type="button"
                                wire:click="setChecklistStatusFilter('{{ $stKey }}')"
                                class="inline-flex items-center rounded-xl px-3 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $checklistStatusFilter === $stKey ? 'bg-[#5A8F7B] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F]' }}">
                            {{ $stLabel }}
                        </button>
                    @endforeach
                </div>
            </div>

            @if (empty($checklistGroupedPhases))
                <div class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-6 text-center text-sm text-[#6E625F]">
                    Nenhum item do checklist encontrado para este filtro.
                </div>
            @else
                <div class="space-y-4">
                    @foreach ($checklistGroupedPhases as $phaseKey => $phaseItems)
                        <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="font-serif text-base font-semibold text-[#2C2523]">
                                    {{ $checklistPhaseLabels[$phaseKey] ?? $phaseKey }}
                                </h3>
                                <span class="text-xs font-semibold tabular-nums text-[#6E625F]">
                                    {{ $phaseItems->where('status', \App\Models\WeddingChecklistItem::STATUS_CONCLUIDO)->count() }}/{{ $phaseItems->count() }}
                                </span>
                            </div>

                            <div class="space-y-2.5">
                                @foreach ($phaseItems as $item)
                                    @php
                                        $isDone = $item->status === \App\Models\WeddingChecklistItem::STATUS_CONCLUIDO;
                                    @endphp
                                    <article wire:key="cerimonial-checklist-{{ $item->id }}"
                                             class="rounded-xl border {{ $isDone ? 'border-[#5A8F7B]/35 bg-[#EBF3F0]/35' : 'border-[#EAE0DA] bg-[#FFFFFF]' }} p-4 space-y-3">
                                        <div class="flex items-start gap-3">
                                            <button type="button"
                                                    wire:click="toggleChecklistItemCompleted({{ $item->id }})"
                                                    aria-label="Conferir item {{ $item->title }}"
                                                    class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-xl border transition-colors cursor-pointer {{ $isDone ? 'border-[#5A8F7B] bg-[#5A8F7B] text-white' : 'border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F] hover:border-[#C25E38]' }}">
                                                @if ($isDone)
                                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                                    </svg>
                                                @else
                                                    <span class="h-4 w-4 rounded-md border-2 border-current"></span>
                                                @endif
                                            </button>

                                            <div class="flex-1 min-w-0 space-y-1">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <span class="inline-flex items-center rounded-lg px-2 py-0.5 text-[11px] font-semibold {{ $item->is_essential ? 'bg-[#F9EBE6] text-[#C25E38]' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F]' }}">
                                                        {{ $item->is_essential ? 'Indispensável' : 'Opcional' }}
                                                    </span>
                                                    <span class="inline-flex items-center rounded-lg bg-[#FBF9F7] px-2 py-0.5 text-[11px] text-[#6E625F]">
                                                        {{ $item->categoryLabel() }}
                                                    </span>
                                                </div>

                                                <p class="font-serif text-base font-semibold {{ $isDone ? 'line-through text-[#6E625F]' : 'text-[#2C2523]' }}">
                                                    {{ $item->title }}
                                                </p>

                                                @if (filled($item->notes))
                                                    <p class="text-xs text-[#6E625F]">{{ $item->notes }}</p>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-[#EAE0DA]">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                @foreach ($checklistStatusLabels as $stKey => $stLabel)
                                                    <button type="button"
                                                            wire:click="updateChecklistItemStatus({{ $item->id }}, '{{ $stKey }}')"
                                                            class="inline-flex items-center justify-center rounded-xl px-3 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer {{ $item->status === $stKey ? ($stKey === 'concluido' ? 'bg-[#5A8F7B] text-white' : ($stKey === 'em_andamento' ? 'bg-[#C25E38] text-white' : 'border border-[#C25E38] bg-[#F9EBE6] text-[#C25E38]')) : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F]' }}">
                                                        {{ $stLabel }}
                                                    </button>
                                                @endforeach
                                            </div>

                                            @if ($item->quantity_needed > 1)
                                                <div class="inline-flex items-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-0.5">
                                                    <button type="button"
                                                            wire:click="decrementChecklistItemQuantity({{ $item->id }})"
                                                            class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg text-sm font-bold text-[#2C2523] cursor-pointer">
                                                        -
                                                    </button>
                                                    <span class="px-2.5 text-xs font-semibold tabular-nums text-[#2C2523]">
                                                        {{ $item->quantity_acquired }} / {{ $item->quantity_needed }}
                                                    </span>
                                                    <button type="button"
                                                            wire:click="incrementChecklistItemQuantity({{ $item->id }})"
                                                            class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg text-sm font-bold text-[#2C2523] cursor-pointer">
                                                        +
                                                    </button>
                                                </div>
                                            @endif
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        @endif
    </section>
</div>

