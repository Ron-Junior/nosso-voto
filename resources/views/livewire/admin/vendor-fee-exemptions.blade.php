<div class="space-y-6">
    <x-admin.nav-tabs />

    <header class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-1.5">
        <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
            Painel Administrativo
        </p>
        <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-[#2C2523]">
            Fornecedores &amp; Isenções de Taxas
        </h1>
        <p class="text-sm text-[#6E625F]">
            Conceda isenções por módulo (permanentes ou temporárias) para parceiros fundadores, permutas ou contas de teste com trilha completa de auditoria.
        </p>
    </header>

    {{-- KPIs isolados em ilha Livewire 4 --}}
    @island(name: 'exemptions-summary')
        @php
            $metrics = $this->summaryMetrics;
        @endphp
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.stat-card label="Total de Fornecedores"
                            :value="$metrics['totalVendors']"
                            hint="Perfis cadastrados" />
            <x-ui.stat-card label="Com Isenção Ativa"
                            :value="$metrics['exemptVendors']"
                            accent="sage"
                            hint="Ao menos 1 módulo isento" />
            <x-ui.stat-card label="Perfil Verificado Isento"
                            :value="$metrics['verifiedExemptVendors']"
                            accent="terracotta"
                            hint="Conexão oficial com o Instagram continua obrigatória" />
            <x-ui.stat-card label="Expirando em 7 Dias"
                            :value="$metrics['expiringSoonVendors']"
                            hint="Cortesias temporárias" />
        </section>
    @endisland

    {{-- Filtros --}}
    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12">
            <div class="sm:col-span-2 lg:col-span-5">
                <label for="exemptions_search" class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F] mb-1.5">
                    Buscar Fornecedor
                </label>
                <input id="exemptions_search"
                       type="search"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Nome comercial, responsável, e-mail ou cidade..."
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
            </div>

            <div class="lg:col-span-3">
                <label for="exemptions_status_filter" class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F] mb-1.5">
                    Status
                </label>
                <select id="exemptions_status_filter"
                        wire:model.live="statusFilter"
                        class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                    <option value="all">Todos os fornecedores</option>
                    <option value="exempt">Com isenção ativa</option>
                    <option value="non_exempt">Sem isenção</option>
                    <option value="expiring_soon">Expirando em 7 dias</option>
                    <option value="hidden">Ocultos na Vitrine</option>
                </select>
            </div>

            <div class="lg:col-span-3">
                <label for="exemptions_fee_type_filter" class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F] mb-1.5">
                    Módulo Isento
                </label>
                <select id="exemptions_fee_type_filter"
                        wire:model.live="feeTypeFilter"
                        class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                    <option value="all">Todos os módulos</option>
                    @foreach ($feeTypeLabels as $typeKey => $typeLabel)
                        <option value="{{ $typeKey }}">{{ $typeLabel }}</option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-1 flex items-end">
                @if ($search !== '' || $statusFilter !== 'all' || $feeTypeFilter !== 'all')
                    <button type="button"
                            wire:click="clearFilters"
                            class="w-full inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3 py-2.5 min-h-[44px] text-xs font-semibold text-[#6E625F] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                        Limpar
                    </button>
                @endif
            </div>
        </div>
    </section>

    {{-- Listagem mobile-first --}}
    <section class="space-y-3" wire:loading.class="opacity-60 transition-opacity" wire:target="search,statusFilter,feeTypeFilter,clearFilters">
        @if ($vendors->isEmpty())
            <x-ui.empty-state title="Nenhum fornecedor encontrado"
                              description="Ajuste a busca ou os filtros acima para visualizar os perfis cadastrados." />
        @else
            @foreach ($vendors as $vendor)
                @php
                    $activeExemptions = $vendor->activeFeeExemptions;
                    $hasActiveExemptions = $activeExemptions->isNotEmpty();
                    $latestExemption = $hasActiveExemptions
                        ? $activeExemptions->sortByDesc('granted_at')->first()
                        : null;
                    $earliestExpiry = $hasActiveExemptions
                        ? $activeExemptions->whereNotNull('expires_at')->sortBy('expires_at')->first()?->expires_at
                        : null;
                    $allPermanent = $hasActiveExemptions && $activeExemptions->every(fn ($ex) => $ex->isPermanent());
                @endphp
                <article wire:key="admin-vendor-exemption-{{ $vendor->id }}"
                         class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div class="space-y-2 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-serif text-lg font-semibold text-[#2C2523]">
                                {{ $vendor->business_name }}
                            </h2>
                            @if ($vendor->is_hidden_from_directory)
                                <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-2.5 py-0.5 text-[11px] font-semibold text-[#C25E38]">
                                    Oculto na Vitrine
                                </span>
                            @endif
                            @if ($hasActiveExemptions)
                                <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B]">
                                    {{ $activeExemptions->count() }} {{ $activeExemptions->count() === 1 ? 'isenção ativa' : 'isenções ativas' }}
                                </span>
                            @else
                                <span class="inline-flex items-center rounded-full bg-[#FBF9F7] border border-[#EAE0DA] px-2.5 py-0.5 text-[11px] font-medium text-[#6E625F]">
                                    Cobrança padrão
                                </span>
                            @endif
                        </div>

                        <p class="text-xs text-[#6E625F]">
                            <span class="font-medium text-[#2C2523]">{{ $vendor->user?->name ?? 'Responsável' }}</span>
                            @if (filled($vendor->user?->email))
                                • {{ $vendor->user->email }}
                            @endif
                            • {{ $vendor->city }} - {{ $vendor->state }}
                        </p>

                        @if ($hasActiveExemptions)
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($activeExemptions as $exemption)
                                    <span class="inline-flex items-center rounded-lg bg-[#F9EBE6] px-2.5 py-1 text-[11px] font-semibold text-[#C25E38]">
                                        {{ $exemption->feeTypeLabel() }}
                                    </span>
                                @endforeach
                            </div>

                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-[#6E625F]">
                                <span class="tabular-nums">
                                    Validade:
                                    <strong class="font-medium text-[#2C2523]">
                                        @if ($allPermanent)
                                            Permanente
                                        @elseif ($earliestExpiry !== null)
                                            Até {{ $earliestExpiry->format('d/m/Y') }}
                                        @else
                                            Permanente / Mista
                                        @endif
                                    </strong>
                                </span>

                                @if (filled($latestExemption?->reason))
                                    <span>
                                        Motivo: <strong class="font-medium text-[#2C2523]">{{ $latestExemption->reason }}</strong>
                                    </span>
                                @endif

                                @if ($latestExemption?->grantedBy !== null)
                                    <span>
                                        Por: <strong class="font-medium text-[#2C2523]">{{ $latestExemption->grantedBy->name }}</strong>
                                    </span>
                                @endif
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2 shrink-0">
                        <button type="button"
                                @click="$dispatch('open-modal', { modal: 'admin.vendor-fee-exemption', title: 'Gerenciar Isenções de Taxas', params: { vendorProfileId: {{ $vendor->id }} }, maxWidth: 'lg' })"
                                class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                            Gerenciar Isenções
                        </button>

                        <button type="button"
                                wire:click="toggleDirectoryVisibility({{ $vendor->id }})"
                                wire:loading.attr="disabled"
                                wire:target="toggleDirectoryVisibility({{ $vendor->id }})"
                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer disabled:opacity-60">
                            {{ $vendor->is_hidden_from_directory ? 'Exibir na Vitrine' : 'Ocultar da Vitrine' }}
                        </button>

                        @if ($hasActiveExemptions)
                            <button type="button"
                                    wire:click="revokeAll({{ $vendor->id }})"
                                    wire:confirm="Revogar todas as isenções ativas de {{ addslashes($vendor->business_name) }}? O histórico de auditoria será preservado."
                                    wire:loading.attr="disabled"
                                    wire:target="revokeAll({{ $vendor->id }})"
                                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#6E625F] hover:border-red-300 hover:text-red-700 transition-colors cursor-pointer disabled:opacity-60">
                                Revogar Todas
                            </button>
                        @endif
                    </div>
                </article>
            @endforeach

            @if ($vendors->hasPages())
                <div class="pt-2">
                    {{ $vendors->links() }}
                </div>
            @endif
        @endif
    </section>
</div>
