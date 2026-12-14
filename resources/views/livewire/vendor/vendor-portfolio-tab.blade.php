<div class="space-y-6">
    <x-toast :message="$statusMessage" />

    @if ($vendorProfile === null)
        <section class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
            <div class="space-y-1.5">
                <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                    Configure seu perfil profissional primeiro
                </h2>
                <p class="text-sm text-[#6E625F]">
                    Antes de ativar o Portfólio Pago e conectar sua conta do Instagram, cadastre seu nome comercial, cidade/UF e áreas de atuação.
                </p>
            </div>

            <button type="button"
                    @click="$dispatch('open-vendor-profile-modal')"
                    class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                Configurar Perfil Profissional
            </button>
        </section>
    @else
        @php
            $portfolioActive = $vendorProfile->hasActivePaidPortfolio();
            $portfolioExpired = $vendorProfile->hasExpiredPaidPortfolio();
            $instagramConnected = $vendorProfile->hasConnectedInstagram();
            $visibleItemsCount = $portfolioItems->where('is_visible', true)->count();
        @endphp

        <div class="grid gap-6 lg:grid-cols-12">
            {{-- Card Assinatura do Portfólio Pago --}}
            <section class="lg:col-span-6 rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm flex flex-col justify-between space-y-4">
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                            Módulo de Portfólio
                        </span>

                        @if ($portfolioActive)
                            <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-3 py-1 text-xs font-semibold text-[#5A8F7B]">
                                Portfólio Ativo
                            </span>
                        @elseif ($portfolioExpired)
                            <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-3 py-1 text-xs font-semibold text-[#C25E38]">
                                Assinatura Expirada
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-[#FBF9F7] border border-[#EAE0DA] px-3 py-1 text-xs font-medium text-[#6E625F]">
                                Não Ativado
                            </span>
                        @endif
                    </div>

                    <div class="space-y-1">
                        <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                            Portfólio na Vitrine • <span class="tabular-nums">R$ {{ number_format((float) $settings->portfolio_monthly_price, 2, ',', '.') }}/mês</span>
                        </h2>

                        @if ($portfolioActive)
                            <p class="text-sm text-[#5A8F7B] font-medium">
                                Válido até {{ $vendorProfile->portfolio_expires_at->format('d/m/Y') }}. Sua galeria visual está visível para os noivos na Vitrine Regional.
                            </p>
                        @elseif ($portfolioExpired)
                            <p class="text-sm text-[#C25E38]">
                                Sua assinatura expirou em {{ $vendorProfile->portfolio_expires_at->format('d/m/Y') }}. A galeria foi ocultada da Vitrine pública, mas todas as fotos sincronizadas permanecem salvas.
                            </p>
                        @else
                            <p class="text-sm text-[#6E625F]">
                                Ative o Portfólio Pago para exibir sua galeria completa de trabalhos no perfil da Vitrine Regional e importar automaticamente seu feed do Instagram.
                            </p>
                        @endif
                    </div>

                    @error('portfolio_subscription')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-col sm:flex-row flex-wrap gap-2.5 pt-2">
                    <button type="button"
                            wire:click="activatePaidPortfolio"
                            wire:loading.attr="disabled"
                            wire:target="activatePaidPortfolio"
                            class="flex-1 inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60">
                        <span wire:loading.remove wire:target="activatePaidPortfolio">
                            @if ($portfolioActive)
                                Renovar Portfólio (+30 dias)
                            @elseif ($portfolioExpired)
                                Reativar Portfólio Pago
                            @else
                                Ativar Portfólio Pago
                            @endif
                        </span>
                        <span wire:loading wire:target="activatePaidPortfolio">Processando...</span>
                    </button>

                    <a href="{{ route('showcase.show', $vendorProfile->slug) }}"
                       wire:navigate
                       class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                        Ver Perfil na Vitrine
                    </a>
                </div>
            </section>

            {{-- Card Conexão & Sincronização com Instagram --}}
            <section class="lg:col-span-6 rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm flex flex-col justify-between space-y-4">
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                                Integração Instagram
                            </span>
                            @if ($instagramDriverIsSimulated)
                                <span class="inline-flex items-center rounded-full bg-[#FBF9F7] border border-[#EAE0DA] px-2.5 py-0.5 text-[11px] font-medium text-[#6E625F]">
                                    Modo Simulado (Dev/Testes)
                                </span>
                            @endif
                        </div>

                        @if ($instagramConnected)
                            <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-3 py-1 text-xs font-semibold text-[#5A8F7B]">
                                Instagram Conectado
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-[#FBF9F7] border border-[#EAE0DA] px-3 py-1 text-xs font-medium text-[#6E625F]">
                                Não conectado
                            </span>
                        @endif
                    </div>

                    <div class="space-y-1">
                        <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                            Sincronização Automática do Feed
                        </h2>

                        @if ($instagramConnected)
                            <p class="text-sm text-[#6E625F]">
                                Conta vinculada:
                                <strong class="text-[#2C2523]">{{ $vendorProfile->instagram ?: $vendorProfile->instagram_user_id }}</strong>
                                @if (filled($vendorProfile->instagram_user_id))
                                    <span class="text-xs text-[#6E625F]">(ID: {{ $vendorProfile->instagram_user_id }})</span>
                                @endif
                            </p>
                            <p class="text-xs text-[#6E625F]">
                                Última sincronização:
                                <strong class="text-[#2C2523]">
                                    {{ $vendorProfile->instagram_last_synced_at ? $vendorProfile->instagram_last_synced_at->format('d/m/Y H:i') : 'Ainda não sincronizado' }}
                                </strong>
                            </p>
                        @else
                            <p class="text-sm text-[#6E625F]">
                                Conecte via OAuth oficial (Meta Graph / Instagram) para importar suas fotos, carrosséis e reels recentes sem duplicatas.
                            </p>
                        @endif
                    </div>

                    @error('instagram_sync')
                        <div class="rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-3 text-xs font-medium text-[#C25E38]">
                            {{ $message }}
                        </div>
                    @enderror
                </div>

                <div class="flex flex-col sm:flex-row flex-wrap gap-2.5 pt-2">
                    @if ($instagramConnected)
                        <button type="button"
                                wire:click="syncInstagramFeed"
                                wire:loading.attr="disabled"
                                wire:target="syncInstagramFeed"
                                @disabled(! $portfolioActive)
                                class="flex-1 inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed">
                            <span wire:loading.remove wire:target="syncInstagramFeed">Sincronizar Feed Agora</span>
                            <span wire:loading wire:target="syncInstagramFeed">Sincronizando...</span>
                        </button>

                        @if ($portfolioActive)
                            <a href="{{ route('vendor.instagram.connect') }}"
                               class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                                Reconectar
                            </a>
                        @endif

                        <button type="button"
                                wire:click="disconnectInstagram"
                                wire:loading.attr="disabled"
                                wire:target="disconnectInstagram"
                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#6E625F] hover:border-red-300 hover:text-red-700 transition-colors cursor-pointer">
                            Desconectar Instagram
                        </button>
                    @elseif ($portfolioActive)
                        <a href="{{ route('vendor.instagram.connect') }}"
                           class="w-full sm:w-auto inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors">
                            Conectar Conta do Instagram
                        </a>
                    @else
                        <div class="w-full rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 text-xs text-[#6E625F]">
                            Ative o Portfólio Pago ao lado para liberar o botão de conexão com o Instagram.
                        </div>
                    @endif
                </div>
            </section>
        </div>

        {{-- Grade Gerenciável do Portfólio --}}
        <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div class="space-y-1">
                    <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                        Galeria do Portfólio
                    </h2>
                    <p class="text-sm text-[#6E625F] tabular-nums">
                        {{ $portfolioItems->count() }} {{ $portfolioItems->count() === 1 ? 'item cadastrado' : 'itens cadastrados' }}
                        • {{ $visibleItemsCount }} {{ $visibleItemsCount === 1 ? 'visível na Vitrine' : 'visíveis na Vitrine' }}
                    </p>
                </div>
            </div>

            @if ($portfolioItems->isEmpty())
                <div class="rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-6 text-center text-sm text-[#6E625F]">
                    Nenhum item no seu portfólio ainda. Conecte sua conta do Instagram acima e clique em "Sincronizar Feed Agora" para importar suas publicações recentes.
                </div>
            @else
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($portfolioItems as $item)
                        <article wire:key="portfolio-item-{{ $item->id }}"
                                 data-portfolio-item-id="{{ $item->id }}"
                                 class="rounded-2xl border {{ $item->is_visible ? 'border-[#EAE0DA]' : 'border-dashed border-[#EAE0DA] opacity-80' }} bg-[#FBF9F7] overflow-hidden flex flex-col justify-between">
                            <div>
                                <div class="relative aspect-[4/3] w-full bg-[#FFFFFF] border-b border-[#EAE0DA] overflow-hidden">
                                    <img src="{{ $item->displayImageUrl() }}"
                                         alt="{{ $item->caption ?: $vendorProfile->business_name }}"
                                         class="h-full w-full object-cover"
                                         loading="lazy">

                                    @if ($item->isVideo())
                                        <span class="absolute top-2.5 right-2.5 inline-flex items-center rounded-lg bg-[#2C2523]/80 px-2.5 py-1 text-[11px] font-semibold text-white">
                                            Vídeo / Reel
                                        </span>
                                    @elseif ($item->isCarousel())
                                        <span class="absolute top-2.5 right-2.5 inline-flex items-center rounded-lg bg-[#2C2523]/80 px-2.5 py-1 text-[11px] font-semibold text-white">
                                            Carrossel
                                        </span>
                                    @endif
                                </div>

                                <div class="p-4 space-y-2.5">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center rounded-lg px-2 py-0.5 text-[11px] font-semibold {{ $item->isFromInstagram() ? 'bg-[#F9EBE6] text-[#C25E38]' : 'bg-[#FFFFFF] border border-[#EAE0DA] text-[#2C2523]' }}">
                                            {{ $item->sourceLabel() }}
                                        </span>
                                        <span class="inline-flex items-center rounded-lg px-2 py-0.5 text-[11px] font-medium bg-[#FFFFFF] border border-[#EAE0DA] text-[#6E625F]">
                                            {{ $item->mediaTypeLabel() }}
                                        </span>
                                        <span class="inline-flex items-center rounded-lg px-2 py-0.5 text-[11px] font-semibold {{ $item->is_visible ? 'bg-[#EBF3F0] text-[#5A8F7B]' : 'bg-[#FFFFFF] border border-[#EAE0DA] text-[#6E625F]' }}">
                                            {{ $item->is_visible ? 'Visível' : 'Oculto' }}
                                        </span>
                                    </div>

                                    @if (filled($item->caption))
                                        <p class="text-sm text-[#2C2523] leading-relaxed line-clamp-3">
                                            {{ $item->caption }}
                                        </p>
                                    @else
                                        <p class="text-xs text-[#6E625F]">Sem legenda cadastrada.</p>
                                    @endif

                                    @if (filled($item->permalink))
                                        <a href="{{ $item->permalink }}"
                                           target="_blank"
                                           rel="noopener noreferrer"
                                           class="inline-flex items-center text-xs font-semibold text-[#C25E38] hover:text-[#A84D2B] underline underline-offset-2">
                                            Ver publicação original
                                        </a>
                                    @endif
                                </div>
                            </div>

                            <div class="p-3 border-t border-[#EAE0DA] bg-[#FFFFFF] flex flex-wrap items-center gap-2">
                                <button type="button"
                                        wire:click="movePortfolioItemUp({{ $item->id }})"
                                        @disabled($loop->first)
                                        aria-label="Mover item para cima"
                                        class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 15.75 7.5-7.5 7.5 7.5" />
                                    </svg>
                                </button>

                                <button type="button"
                                        wire:click="movePortfolioItemDown({{ $item->id }})"
                                        @disabled($loop->last)
                                        aria-label="Mover item para baixo"
                                        class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                    </svg>
                                </button>

                                <button type="button"
                                        wire:click="togglePortfolioItemVisibility({{ $item->id }})"
                                        class="flex-1 inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                    {{ $item->is_visible ? 'Ocultar' : 'Exibir' }}
                                </button>

                                <button type="button"
                                        wire:click="deletePortfolioItem({{ $item->id }})"
                                        class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2 min-h-[44px] text-xs font-semibold text-red-700 hover:border-red-300 hover:bg-red-50 transition-colors cursor-pointer">
                                    Excluir
                                </button>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    @endif
</div>

