<div class="space-y-6">
    {{-- Wedding Event Header --}}
    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center rounded-xl bg-[#F9EBE6] px-3 py-1 text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                        {{ $isCerimonialista ? 'Visão Consolidada do Cerimonialista' : 'Acesso do Profissional • '.$accessVendor->categoryLabel() }}
                    </span>
                    <span class="text-xs text-[#6E625F]">
                        Profissional: <strong class="font-medium text-[#2C2523]">{{ $accessVendor->vendor_name }}</strong>
                    </span>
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
            </div>

            @if ($isCerimonialista)
                <div class="flex shrink-0">
                    <button type="button"
                            wire:click="openNewVendorFromHeader"
                            class="w-full sm:w-auto inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                        + Adicionar Fornecedor para o Casal
                    </button>
                </div>
            @endif
        </div>
    </section>

    @if ($isCerimonialista)
        {{-- Executive Summary Cards --}}
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" aria-label="Resumo executivo do casamento">
            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1.5">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Total de Fornecedores</p>
                <p class="font-serif text-2xl font-semibold tabular-nums text-[#2C2523]">
                    {{ $totalVendorsCount }}
                </p>
                <p class="text-xs text-[#6E625F]">
                    {{ $totalVendorsCount === 1 ? 'Serviço vinculado ao evento' : 'Serviços vinculados ao evento' }}
                </p>
            </article>

            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1.5">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Em Cotação</p>
                <p class="font-serif text-2xl font-semibold tabular-nums text-[#2C2523]">
                    {{ $quotingCount }}
                </p>
                <p class="text-xs text-[#6E625F]">Aguardando definição</p>
            </article>

            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1.5">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Contratados</p>
                <p class="font-serif text-2xl font-semibold tabular-nums text-[#C25E38]">
                    {{ $contractedCount }}
                </p>
                <p class="text-xs text-[#6E625F]">Com contrato em andamento</p>
            </article>

            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1.5">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Quitados</p>
                <p class="font-serif text-2xl font-semibold tabular-nums text-[#5A8F7B]">
                    {{ $paidCount }}
                </p>
                <p class="text-xs text-[#6E625F]">Pagamentos integralizados</p>
            </article>
        </section>

        {{-- Consolidated Contract Financial Summary --}}
        <section class="grid gap-4 sm:grid-cols-3" aria-label="Resumo financeiro dos contratos">
            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Total Fechado nos Contratos</p>
                <p class="font-serif text-xl font-semibold tabular-nums text-[#2C2523]">
                    R$ {{ number_format($totalContracted, 2, ',', '.') }}
                </p>
            </article>

            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Total Já Pago</p>
                <p class="font-serif text-xl font-semibold tabular-nums text-[#5A8F7B]">
                    R$ {{ number_format($totalPaid, 2, ',', '.') }}
                </p>
            </article>

            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Saldo a Pagar</p>
                <p class="font-serif text-xl font-semibold tabular-nums text-[#2C2523]">
                    R$ {{ number_format($remainingToPay, 2, ',', '.') }}
                </p>
            </article>
        </section>

        {{-- Section Tabs --}}
        <div class="flex flex-wrap gap-2" role="tablist" aria-label="Áreas da cerimonialista">
            <button type="button"
                    role="tab"
                    aria-selected="{{ $activeSection === 'vendors' ? 'true' : 'false' }}"
                    wire:click="setActiveSection('vendors')"
                    class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer {{ $activeSection === 'vendors' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FFFFFF] text-[#2C2523] hover:border-[#C25E38]' }}">
                <span>Fornecedores</span>
                <span class="rounded-lg px-2 py-0.5 text-xs tabular-nums {{ $activeSection === 'vendors' ? 'bg-white/20 text-white' : 'bg-[#FBF9F7] text-[#6E625F]' }}">
                    {{ $totalVendorsCount }}
                </span>
            </button>

            <button type="button"
                    role="tab"
                    aria-selected="{{ $activeSection === 'checklist' ? 'true' : 'false' }}"
                    wire:click="setActiveSection('checklist')"
                    class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer {{ $activeSection === 'checklist' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FFFFFF] text-[#2C2523] hover:border-[#C25E38]' }}">
                <span>Checklist do Grande Dia</span>
                @if ($checklistSummary !== null)
                    <span class="rounded-lg px-2 py-0.5 text-xs tabular-nums {{ $activeSection === 'checklist' ? 'bg-white/20 text-white' : 'bg-[#FBF9F7] text-[#6E625F]' }}">
                        {{ $checklistSummary['completed_items'] }}/{{ $checklistSummary['total_items'] }}
                    </span>
                @endif
            </button>

            <button type="button"
                    role="tab"
                    aria-selected="{{ $activeSection === 'calendar' ? 'true' : 'false' }}"
                    wire:click="setActiveSection('calendar')"
                    class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer {{ $activeSection === 'calendar' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FFFFFF] text-[#2C2523] hover:border-[#C25E38]' }}">
                <span>Calendário do Casamento</span>
                <span class="rounded-lg px-2 py-0.5 text-xs tabular-nums {{ $activeSection === 'calendar' ? 'bg-white/20 text-white' : 'bg-[#FBF9F7] text-[#6E625F]' }}">
                    {{ $calendarScheduledCount }}
                </span>
            </button>

            @if ($supportsPinterestMoodboard)
                <button type="button"
                        role="tab"
                        aria-selected="{{ $activeSection === 'inspirations' ? 'true' : 'false' }}"
                        wire:click="setActiveSection('inspirations')"
                        class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer {{ $activeSection === 'inspirations' ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FFFFFF] text-[#2C2523] hover:border-[#C25E38]' }}">
                    <span>Inspirações</span>
                    <span class="rounded-lg px-2 py-0.5 text-xs tabular-nums {{ $activeSection === 'inspirations' ? 'bg-white/20 text-white' : 'bg-[#FBF9F7] text-[#6E625F]' }}">
                        {{ $pinterestTotalCount }}
                    </span>
                </button>
            @endif
        </div>

        @if ($activeSection === 'vendors')
            <livewire:wedding.access.cerimonialista-vendors-tab
                :token="$token"
                :open-on-mount="$openNewVendorOnMount"
                :key="'access-vendors-'.$token" />
        @elseif ($activeSection === 'checklist')
            <livewire:wedding.access.cerimonialista-checklist-tab
                :token="$token"
                :key="'access-checklist-'.$token" />
        @elseif ($activeSection === 'calendar')
            <livewire:wedding.access.cerimonialista-calendar-tab
                :token="$token"
                :key="'access-calendar-'.$token" />
        @elseif ($activeSection === 'inspirations' && $supportsPinterestMoodboard)
            <livewire:wedding.access.vendor-pinterest-tab
                :token="$token"
                :key="'access-inspirations-'.$token" />
        @endif
    @else
        {{-- Restricted Single-Vendor Access View (non-Cerimonialista categories) --}}
        <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5">
            @php
                $statusBadgeClasses = match ($accessVendor->status) {
                    \App\Models\WeddingVendor::STATUS_PAID => 'bg-[#EBF3F0] text-[#5A8F7B]',
                    \App\Models\WeddingVendor::STATUS_CONTRACTED => 'bg-[#F9EBE6] text-[#C25E38]',
                    default => 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#6E625F]',
                };
            @endphp

            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center rounded-lg bg-[#FBF9F7] border border-[#EAE0DA] px-2.5 py-1 text-xs font-medium text-[#2C2523]">
                        {{ $accessVendor->categoryLabel() }}
                    </span>
                    <span class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-semibold {{ $statusBadgeClasses }}">
                        {{ $accessVendor->statusLabel() }}
                    </span>
                </div>

                <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                    {{ $accessVendor->vendor_name }}
                </h2>

                @if (filled($accessVendor->contact_name) || filled($accessVendor->contact_phone) || filled($accessVendor->contact_email))
                    <p class="text-xs text-[#6E625F] flex flex-wrap items-center gap-x-3 gap-y-1">
                        @if (filled($accessVendor->contact_name))
                            <span>Contato: <strong class="font-medium text-[#2C2523]">{{ $accessVendor->contact_name }}</strong></span>
                        @endif
                        @if (filled($accessVendor->contact_phone))
                            <span>{{ $accessVendor->contact_phone }}</span>
                        @endif
                        @if (filled($accessVendor->contact_email))
                            <span>{{ $accessVendor->contact_email }}</span>
                        @endif
                    </p>
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-4">
                <div>
                    <span class="block text-[11px] font-medium uppercase tracking-wider text-[#6E625F]">Valor Fechado</span>
                    <span class="mt-0.5 block text-sm font-semibold tabular-nums text-[#2C2523]">
                        R$ {{ number_format((float) $accessVendor->contracted_amount, 2, ',', '.') }}
                    </span>
                </div>

                <div>
                    <span class="block text-[11px] font-medium uppercase tracking-wider text-[#6E625F]">Valor Pago</span>
                    <span class="mt-0.5 block text-sm font-semibold tabular-nums text-[#5A8F7B]">
                        R$ {{ number_format((float) $accessVendor->paid_amount, 2, ',', '.') }}
                    </span>
                </div>

                <div>
                    <span class="block text-[11px] font-medium uppercase tracking-wider text-[#6E625F]">Saldo a Receber</span>
                    <span class="mt-0.5 block text-sm font-semibold tabular-nums text-[#2C2523]">
                        R$ {{ number_format($accessVendor->remainingAmount(), 2, ',', '.') }}
                    </span>
                </div>
            </div>

            @if (filled($accessVendor->notes))
                <div class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-1">
                    <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Observações dos Noivos</p>
                    <p class="text-sm text-[#2C2523] leading-relaxed">{{ $accessVendor->notes }}</p>
                </div>
            @endif

            <p class="text-xs text-[#6E625F]">
                Este link exibe exclusivamente os detalhes do seu serviço para este casamento. A visão consolidada dos demais fornecedores é restrita à assessoria/cerimonialista do casal.
            </p>
        </section>

        @if ($supportsPinterestMoodboard)
            <livewire:wedding.access.vendor-pinterest-tab
                :token="$token"
                :key="'access-pinterest-'.$token" />
        @endif
    @endif
</div>
