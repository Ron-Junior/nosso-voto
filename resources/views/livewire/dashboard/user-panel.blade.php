<div class="space-y-6">
    {{-- Header / Profile Card --}}
    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
            <div class="space-y-1.5 min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                        {{ $user->roleLabel() }}
                    </p>
                    @if ($isVendorArea && $vendorProfile !== null)
                        <span class="text-[#EAE0DA]">•</span>
                        @foreach ($vendorProfile->categoryLabelsList() as $catSlug => $catLabel)
                            <span class="inline-flex items-center rounded-lg px-2.5 py-0.5 text-xs font-semibold {{ $catSlug === $vendorProfile->category ? 'bg-[#F9EBE6] text-[#C25E38]' : 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#6E625F]' }}">
                                {{ $catLabel }}
                            </span>
                        @endforeach
                        <span class="text-xs text-[#6E625F]">
                            Sede: {{ $vendorProfile->city }} - {{ $vendorProfile->state }}
                        </span>
                        @if ($vendorProfile->serves_nationwide)
                            <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B]">
                                Atende todo o Brasil
                            </span>
                        @endif
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-[#2C2523]">
                        Olá, {{ $user->name }}
                    </h1>
                    @if ($isVendorArea && $vendorProfile !== null && $vendorProfile->isVerified())
                        <x-vendor.verified-badge :handle="$vendorProfile->officialInstagramHandle()" :url="$vendorProfile->instagramProfileUrl()" size="xs" />
                    @endif
                </div>

                @if ($isVendorArea && $vendorProfile !== null)
                    @php
                        $headerRegionNames = $vendorProfile->serviceRegionNames();
                    @endphp
                    @if (count($headerRegionNames) > 0)
                        <div class="flex flex-wrap items-center gap-1.5">
                            @foreach ($headerRegionNames as $headerRegionName)
                                <span class="inline-flex items-center rounded-full bg-[#FBF9F7] border border-[#EAE0DA] px-2.5 py-0.5 text-[11px] font-medium text-[#6E625F]">
                                    {{ $headerRegionName }}
                                </span>
                            @endforeach
                        </div>
                    @endif
                    @php
                        $preferredChannel = $vendorProfile->resolvedPreferredContactChannel();
                        $displayInstagram = $vendorProfile->publicInstagramHandle();
                    @endphp
                    <p class="text-sm text-[#6E625F] flex flex-wrap items-center gap-x-2 gap-y-1">
                        <strong class="font-semibold text-[#2C2523]">{{ $vendorProfile->business_name }}</strong>
                        @if (filled($vendorProfile->whatsapp))
                            <span>• WhatsApp: {{ $vendorProfile->whatsapp }}</span>
                        @endif
                        @if ($displayInstagram !== null)
                            <span>• {{ $displayInstagram }}</span>
                        @endif
                        @if ($preferredChannel !== null)
                            <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-2.5 py-0.5 text-[11px] font-semibold text-[#C25E38]">
                                Canal preferido: {{ $preferredChannel === \App\Models\VendorContactClick::CHANNEL_INSTAGRAM ? 'Instagram' : 'WhatsApp' }}
                            </span>
                        @endif
                    </p>
                    @if (filled($vendorProfile->description))
                        <p class="text-sm text-[#6E625F] leading-relaxed">
                            {{ $vendorProfile->description }}
                        </p>
                    @endif
                    <p class="text-xs text-[#6E625F]">
                        Perfil na Vitrine Regional:
                        <a href="{{ route('showcase.show', $vendorProfile->slug) }}"
                           wire:navigate
                           class="font-mono text-[#C25E38] hover:text-[#A84D2B] underline underline-offset-2">
                            /vitrine/{{ $vendorProfile->slug }}
                        </a>
                    </p>
                @else
                    <p class="text-sm text-[#6E625F]">
                        @if ($isVendorArea)
                            Configure seu perfil comercial, acompanhe casamentos vinculados por e-mail e gerencie seus módulos profissionais.
                        @else
                            Bem-vindo ao seu espaço de planejamento de casamento no Nosso Voto.
                        @endif
                    </p>
                @endif
            </div>

            <div class="flex flex-col sm:flex-row flex-wrap gap-2.5 shrink-0">
                @if ($isVendorArea)
                    <button type="button"
                            @click="$dispatch('open-vendor-profile-modal')"
                            class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                        {{ $vendorProfile !== null ? 'Editar Perfil Profissional' : 'Configurar Perfil Profissional' }}
                    </button>

                    <a href="{{ route('vendor.schedule') }}"
                       wire:navigate
                       class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors">
                        Abrir Agenda de Noivos
                    </a>
                @endif

                @if ($user->isAdmin())
                    <a href="{{ route('admin.settings') }}"
                       wire:navigate
                       class="inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors shrink-0">
                        Abrir Configurações Globais
                    </a>
                @endif
            </div>
        </div>
    </section>

    @if ($isVendorArea)
        <nav aria-label="Abas do painel do fornecedor"
             class="flex flex-wrap gap-2 rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-2 shadow-sm">
            <button type="button"
                    wire:click="setActiveTab('overview')"
                    class="flex-1 sm:flex-initial inline-flex items-center justify-center rounded-xl px-4 py-2.5 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer {{ $activeTab === 'overview' ? 'bg-[#C25E38] text-white' : 'bg-[#FBF9F7] text-[#6E625F] hover:text-[#2C2523]' }}">
                Visão Geral &amp; Vitrine
            </button>

            <button type="button"
                    wire:click="setActiveTab('portfolio')"
                    class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2.5 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer {{ $activeTab === 'portfolio' ? 'bg-[#C25E38] text-white' : 'bg-[#FBF9F7] text-[#6E625F] hover:text-[#2C2523]' }}">
                <span>Verificado &amp; Portfólio</span>
                @if ($this->portfolioItemsCount > 0)
                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums {{ $activeTab === 'portfolio' ? 'bg-white/20 text-white' : 'bg-[#F9EBE6] text-[#C25E38]' }}">
                        {{ $this->portfolioItemsCount }}
                    </span>
                @endif
            </button>
        </nav>
    @endif

    @if (! $isVendorArea || $activeTab === 'overview')
    {{-- Linked Weddings for Authenticated Vendor --}}
    @if ($user->isVendor())
        @island(name: 'linked-wedding-vendors', always: $this->shouldRenderLinkedWeddings())
            @php
                $islandUser = \Illuminate\Support\Facades\Auth::user();
                $islandVendorProfile = $this->vendorProfile;
                $linkedWeddingVendors = $this->linkedWeddingVendors;
            @endphp
            <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
                <div class="space-y-1">
                    <h2 class="font-serif text-lg font-semibold text-[#2C2523]">
                        Casamentos Vinculados à Sua Conta
                    </h2>
                    <p class="text-sm text-[#6E625F]">
                        Casamentos em que o seu e-mail (<span class="font-medium text-[#2C2523]">{{ $islandUser?->email }}</span>) foi cadastrado pelos noivos ou cerimonialista.
                    </p>
                </div>

                @if ($linkedWeddingVendors->isEmpty())
                    <div class="rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-5 text-sm text-[#6E625F]">
                        Nenhum casamento vinculado ao seu e-mail no momento. Quando um casal adicionar o seu contato, o acesso direto aparecerá aqui.
                    </div>
                @else
                    <div class="space-y-3">
                        @foreach ($linkedWeddingVendors as $linkedVendor)
                            @php
                                $linkedWedding = $linkedVendor->wedding;
                                $statusBadgeClasses = match ($linkedVendor->status) {
                                    \App\Models\WeddingVendor::STATUS_PAID => 'bg-[#EBF3F0] text-[#5A8F7B]',
                                    \App\Models\WeddingVendor::STATUS_CONTRACTED => 'bg-[#F9EBE6] text-[#C25E38]',
                                    default => 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#6E625F]',
                                };
                            @endphp

                            <article wire:key="linked-wedding-{{ $linkedVendor->id }}"
                                     class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                                <div class="space-y-1.5 min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="inline-flex items-center rounded-lg bg-[#FFFFFF] border border-[#EAE0DA] px-2.5 py-1 text-xs font-medium text-[#2C2523]">
                                            {{ $linkedVendor->categoryLabel() }}
                                        </span>
                                        <span class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-semibold {{ $statusBadgeClasses }}">
                                            {{ $linkedVendor->statusLabel() }}
                                        </span>
                                        @if ($linkedVendor->isCerimonialista())
                                            <span class="inline-flex items-center rounded-lg bg-[#F9EBE6] px-2.5 py-1 text-xs font-semibold text-[#C25E38]">
                                                Visão consolidada
                                            </span>
                                        @endif
                                    </div>

                                    <h3 class="font-serif text-base font-semibold text-[#2C2523]">
                                        {{ $linkedWedding->coupleTitle() }}
                                    </h3>

                                    <p class="text-xs text-[#6E625F]">
                                        {{ $linkedWedding->wedding_date?->format('d/m/Y') ?? 'Data a definir' }}
                                        • {{ $linkedWedding->city }} - {{ $linkedWedding->state }}
                                        @if (filled($linkedWedding->venue_name))
                                            • {{ $linkedWedding->venue_name }}
                                        @endif
                                    </p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 shrink-0">
                                    @if ($linkedVendor->vendor_profile_id === null)
                                        <button type="button"
                                                wire:click="linkEmailWeddingToAgenda({{ $linkedVendor->id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="linkEmailWeddingToAgenda({{ $linkedVendor->id }})"
                                                class="inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                                            Adicionar à Agenda
                                        </button>
                                    @elseif ($islandVendorProfile !== null && $linkedVendor->vendor_profile_id === $islandVendorProfile->id)
                                        <span class="inline-flex items-center rounded-xl bg-[#EBF3F0] px-3 py-2 text-xs font-semibold text-[#5A8F7B]">
                                            Na sua agenda
                                        </span>
                                    @endif

                                    <a href="{{ route('vendor.wedding.access', $linkedVendor->invite_token) }}"
                                       wire:navigate
                                       class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors shrink-0">
                                        {{ $linkedVendor->isCerimonialista() ? 'Abrir Painel Consolidado' : 'Acessar Casamento' }}
                                    </a>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>
        @endisland
    @endif

    {{-- Role Contextual Overview --}}
    @if ($isVendorArea)
        @island(name: 'vendor-contact-metrics')
            @php
                $contactMetrics = $this->contactMetrics;
            @endphp
            <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 sm:p-6 shadow-sm space-y-4"
                     aria-label="Métricas de conversas iniciadas">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                    <div class="space-y-0.5">
                        <h2 class="font-serif text-lg font-semibold text-[#2C2523]">
                            Conversas Iniciadas pela Vitrine
                        </h2>
                        <p class="text-xs text-[#6E625F]">
                            Cliques diretos agregados nos seus canais nos últimos 30 dias (sem dados pessoais individuais dos casais).
                        </p>
                    </div>
                </div>

                @if ($contactMetrics['totalAllTime'] === 0)
                    <x-ui.empty-state
                        title="Nenhuma conversa registrada ainda"
                        description="Assim que noivos ou visitantes clicarem em WhatsApp ou Instagram no seu perfil da Vitrine, os números aparecerão aqui.">
                        <button type="button"
                                @click="$dispatch('open-vendor-profile-modal')"
                                class="inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2.5 min-h-[44px] text-xs font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer">
                            Revisar canais e descrição
                        </button>
                    </x-ui.empty-state>
                @else
                    <div class="grid gap-4 sm:grid-cols-3">
                        <x-ui.stat-card
                            label="Conversas Iniciadas (30 dias)"
                            :value="$contactMetrics['total30Days']"
                            :hint="$contactMetrics['total7Days'].' nos últimos 7 dias • '.$contactMetrics['totalAllTime'].' no total'"
                            accent="terracotta" />

                        <x-ui.stat-card
                            label="Via WhatsApp (30 dias)"
                            :value="$contactMetrics['whatsapp30Days']"
                            :hint="$contactMetrics['whatsappSharePercent'].'% das conversas nos últimos 30 dias'"
                            accent="sage" />

                        <x-ui.stat-card
                            label="Via Instagram (30 dias)"
                            :value="$contactMetrics['instagram30Days']"
                            :hint="$contactMetrics['instagramSharePercent'].'% das conversas nos últimos 30 dias'" />
                    </div>
                @endif
            </section>
        @endisland

        <section class="grid gap-4 sm:grid-cols-2 {{ $showcaseHighlightsEnabled ? 'lg:grid-cols-3' : '' }}">
            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 space-y-3 flex flex-col justify-between">
                @php
                    $scheduleSummary = $this->scheduleSummary;
                @endphp
                <div class="space-y-1.5">
                    <span class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Agenda de Noivos</span>
                    <h2 class="font-serif text-lg font-semibold text-[#2C2523] tabular-nums">
                        {{ $scheduleSummary['upcomingCount'] }} {{ $scheduleSummary['upcomingCount'] === 1 ? 'Próximo Casamento' : 'Próximos Casamentos' }}
                    </h2>
                    <p class="text-sm text-[#6E625F] tabular-nums">
                        {{ $scheduleSummary['totalEntriesCount'] }} {{ $scheduleSummary['totalEntriesCount'] === 1 ? 'contrato registrado' : 'contratos registrados' }} • R$ {{ number_format($scheduleSummary['remainingToReceive'], 2, ',', '.') }} a receber.
                    </p>
                </div>

                <a href="{{ route('vendor.schedule') }}"
                   wire:navigate
                   class="inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors">
                    Gerenciar na Agenda
                </a>
            </article>

            {{-- Destaque por Praça --}}
            @if ($showcaseHighlightsEnabled)
                @php
                    $activeHighlightsCount = $vendorProfile !== null ? $vendorProfile->activeRegionalHighlights->count() : 0;
                    $hasHighlightExemption = $vendorProfile !== null && $vendorProfile->hasFeeExemption(\App\Models\VendorFeeExemption::TYPE_REGIONAL_HIGHLIGHT);
                @endphp
                <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 space-y-3 flex flex-col justify-between">
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Destaque por Praça</span>
                            @if ($hasHighlightExemption)
                                <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B]">
                                    Isento
                                </span>
                            @elseif ($activeHighlightsCount > 0)
                                <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B] tabular-nums">
                                    {{ $activeHighlightsCount }} {{ $activeHighlightsCount === 1 ? 'praça ativa' : 'praças ativas' }}
                                </span>
                            @else
                                <span class="inline-flex items-center rounded-full bg-[#FBF9F7] border border-[#EAE0DA] px-2.5 py-0.5 text-[11px] font-medium text-[#6E625F]">
                                    Orgânico
                                </span>
                            @endif
                        </div>

                        <h2 class="font-serif text-lg font-semibold text-[#2C2523] tabular-nums">
                            {{ $hasHighlightExemption ? 'R$ 0,00 (Isento)' : 'R$ '.number_format((float) $settings->regional_highlight_monthly_price, 2, ',', '.').'/mês' }}
                        </h2>

                        <p class="text-sm text-[#6E625F]">
                            Ative destaque individual por região e apareça em rotação justa no topo apenas na praça escolhida.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <a href="#destaque-regional-pracas"
                           class="flex-1 inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors">
                            Gerenciar Destaques
                        </a>

                        <a href="{{ route('showcase.index') }}"
                           wire:navigate
                           class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                            Ver Vitrine
                        </a>
                    </div>
                </article>
            @endif

            {{-- Perfil Verificado & Banner Info --}}
            @php
                $overviewVerified = $vendorProfile !== null && $vendorProfile->isVerified();
                $overviewVerifiedExemption = $vendorProfile !== null && $vendorProfile->hasFeeExemption(\App\Models\VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO);
                $overviewBannerExemption = $vendorProfile !== null && $vendorProfile->hasFeeExemption(\App\Models\VendorFeeExemption::TYPE_BANNER_CYCLE);
                $overviewSubscriptionActive = $vendorProfile !== null && $vendorProfile->hasActivePaidSubscription();
                $overviewPortfolioExpired = $vendorProfile !== null && ! $overviewVerifiedExemption && $vendorProfile->hasExpiredPaidPortfolio();
            @endphp
            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 space-y-3 {{ $showcaseHighlightsEnabled ? 'sm:col-span-2 lg:col-span-1' : '' }} flex flex-col justify-between">
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                            {{ $showcaseHighlightsEnabled ? 'Perfil Verificado & Banner' : 'Perfil Verificado & Portfólio' }}
                        </span>
                        @if ($overviewVerified)
                            <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B]">
                                Verificado
                            </span>
                        @elseif ($overviewSubscriptionActive)
                            <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-2.5 py-0.5 text-[11px] font-semibold text-[#C25E38]">
                                Falta conectar IG
                            </span>
                        @elseif ($overviewPortfolioExpired)
                            <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-2.5 py-0.5 text-[11px] font-semibold text-[#C25E38]">
                                Assinatura Expirada
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-[#FBF9F7] border border-[#EAE0DA] px-2.5 py-0.5 text-[11px] font-medium text-[#6E625F]">
                                Não verificado
                            </span>
                        @endif
                    </div>
                    <h2 class="font-serif text-lg font-semibold text-[#2C2523] tabular-nums">
                        @if ($overviewVerifiedExemption)
                            Verificado Isento
                        @else
                            Verificado R$ {{ number_format((float) $settings->portfolio_monthly_price, 2, ',', '.') }}/mês
                        @endif
                    </h2>
                    <p class="text-sm text-[#6E625F] tabular-nums">
                        @if ($showcaseHighlightsEnabled)
                            @if ($overviewBannerExemption)
                                Banner em ciclos de {{ $settings->banner_cycle_months }} meses (máx. {{ min((int) $settings->banner_max_slots, \App\Models\BannerCycle::HARD_MAX_SLOTS) }} vagas) • R$ 0,00 (Isento).
                            @else
                                Banner em ciclos de {{ $settings->banner_cycle_months }} meses (máx. {{ min((int) $settings->banner_max_slots, \App\Models\BannerCycle::HARD_MAX_SLOTS) }} vagas) por R$ {{ number_format((float) $settings->banner_cycle_price, 2, ',', '.') }}.
                            @endif
                        @else
                            Selo Verificado, @ oficial do Instagram e galeria de portfólio exclusiva na Vitrine.
                        @endif
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <button type="button"
                            wire:click="setActiveTab('portfolio')"
                            class="flex-1 inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-4 py-2.5 min-h-[44px] text-xs font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                        Gerenciar Verificação
                    </button>

                    @if ($showcaseHighlightsEnabled)
                        <a href="#banner-ciclo-regional"
                           class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-xs font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                            Candidatar ao Banner
                        </a>
                    @else
                        <a href="{{ route('showcase.index') }}"
                           wire:navigate
                           class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                            Ver Vitrine
                        </a>
                    @endif
                </div>
            </article>
        </section>

        @if ($showcaseHighlightsEnabled)
            {{-- Destaque Pago por Praça --}}
            <livewire:vendor.vendor-regional-highlights-section key="vendor-regional-highlights-section" />

            {{-- Banner Principal por Ciclo (Máx. 5 Vagas) --}}
            <livewire:vendor.vendor-banner-cycles-section key="vendor-banner-cycles-section" />
        @endif
    @else
        <section class="grid gap-4 sm:grid-cols-2">
            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 space-y-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Spec 02</span>
                <h3 class="font-serif text-lg font-semibold text-[#2C2523]">Orçamento & Contratos</h3>
                <p class="text-sm text-[#6E625F]">
                    Controle teto previsto, valor fechado, pagamentos e links de convite para cerimonialista e fornecedores.
                </p>
            </article>

            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 space-y-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Spec 09</span>
                <h3 class="font-serif text-lg font-semibold text-[#2C2523]">Checklist do Grande Dia</h3>
                <p class="text-sm text-[#6E625F]">
                    Organize tudo o que precisam para o casamento e marque o que está completando e o que já têm.
                </p>
            </article>

            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 space-y-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Spec 05</span>
                <h3 class="font-serif text-lg font-semibold text-[#2C2523]">Inspirações Pinterest</h3>
                <p class="text-sm text-[#6E625F]">
                    Salve referências em 10 categorias do casamento via web, extensão Chrome ou compartilhamento PWA.
                </p>
            </article>

            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 space-y-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Spec 08</span>
                <h3 class="font-serif text-lg font-semibold text-[#2C2523]">Lista de Presentes Pix</h3>
                <p class="text-sm text-[#6E625F]">
                    Taxa atual configurada na plataforma: {{ number_format((float) $settings->platform_gift_fee_percent, 2, ',', '.') }}% (opção de repassar ou absorver).
                </p>
            </article>
        </section>
    @endif
    @elseif ($isVendorArea && $activeTab === 'portfolio')
        <livewire:vendor.vendor-portfolio-tab key="vendor-portfolio-tab" />
    @endif

    <livewire:shared.api-token-card key="user-panel-api-token-card" />

    @if ($isVendorArea)
        <livewire:vendor.vendor-profile-modal key="vendor-profile-modal" />
    @endif
</div>
