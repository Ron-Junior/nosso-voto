<div class="space-y-6">
    @if ($vendorProfile === null)
        <section class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
            <div class="space-y-1.5">
                <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                    Configure seu perfil profissional primeiro
                </h2>
                <p class="text-sm text-[#6E625F]">
                    Antes de assinar o Perfil Verificado e conectar sua conta do Instagram, cadastre seu nome comercial, cidade/UF e áreas de atuação.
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
            $verifiedPortfolioExemption = $vendorProfile->activeFeeExemption(\App\Models\VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO);
            $hasVerifiedExemption = $verifiedPortfolioExemption !== null;
            $hasOwnPaidSubscription = $vendorProfile->has_paid_portfolio
                && $vendorProfile->portfolio_expires_at !== null
                && $vendorProfile->portfolio_expires_at->isFuture();
            $subscriptionActive = $vendorProfile->hasActivePaidSubscription();
            $subscriptionExpired = ! $hasVerifiedExemption && $vendorProfile->hasExpiredPaidPortfolio();
            $instagramVerified = $vendorProfile->hasVerifiedInstagram();
            $instagramTokenValid = $vendorProfile->hasConnectedInstagram();
            $instagramTokenExpired = $vendorProfile->hasExpiredInstagramToken();
            $isFullyVerified = $vendorProfile->isVerified();
            $officialHandle = $vendorProfile->officialInstagramHandle();
            $visibleItemsCount = $this->visiblePortfolioItemsCount;
            $exemptionValidityLabel = $hasVerifiedExemption
                ? ($verifiedPortfolioExemption->isPermanent()
                    ? 'Permanente'
                    : 'Válido até '.$verifiedPortfolioExemption->expires_at->format('d/m/Y'))
                : null;
        @endphp

        {{-- Overall Verified Status Banner --}}
        <section class="rounded-2xl border {{ $isFullyVerified ? 'border-[#5A8F7B]/35 bg-[#EBF3F0]/60' : ($subscriptionActive ? 'border-[#C25E38]/35 bg-[#F9EBE6]/60' : 'border-[#EAE0DA] bg-[#FFFFFF]') }} p-5 shadow-sm">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($isFullyVerified)
                            <x-vendor.verified-badge :handle="$officialHandle" :url="$vendorProfile->instagramProfileUrl()" size="sm" />
                        @elseif ($subscriptionActive && ! $instagramVerified)
                            <span class="inline-flex items-center rounded-full bg-[#C25E38] px-3 py-1 text-xs font-semibold text-white">
                                Falta 1 passo para ativar o selo
                            </span>
                        @elseif ($subscriptionExpired && $instagramVerified)
                            <span class="inline-flex items-center rounded-full bg-[#F9EBE6] border border-[#C25E38]/30 px-3 py-1 text-xs font-semibold text-[#C25E38]">
                                Selo pausado • Assinatura expirada
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-[#FBF9F7] border border-[#EAE0DA] px-3 py-1 text-xs font-medium text-[#6E625F]">
                                Perfil não verificado
                            </span>
                        @endif
                    </div>

                    <p class="text-sm text-[#2C2523]">
                        @if ($isFullyVerified)
                            @if ($hasVerifiedExemption && ! $hasOwnPaidSubscription)
                                Seu selo <strong>Verificado</strong>, o <strong>{{ $officialHandle ?? '@oficial' }}</strong> e sua galeria de portfólio estão visíveis na Vitrine (isenção administrativa • <strong class="tabular-nums">{{ $exemptionValidityLabel }}</strong>).
                            @else
                                Seu selo <strong>Verificado</strong>, o <strong>{{ $officialHandle ?? '@oficial' }}</strong> e sua galeria de portfólio estão visíveis na Vitrine até <strong class="tabular-nums">{{ $vendorProfile->portfolio_expires_at?->format('d/m/Y') }}</strong>.
                            @endif
                        @elseif ($subscriptionActive && ! $instagramVerified)
                            @if ($hasVerifiedExemption && ! $hasOwnPaidSubscription)
                                Seu perfil está isento de cobrança mensal (<strong class="tabular-nums">{{ $exemptionValidityLabel }}</strong>). Conecte sua conta oficial do Instagram abaixo para exibir o selo Verificado e liberar seu portfólio na Vitrine.
                            @else
                                Sua assinatura está ativa até <strong class="tabular-nums">{{ $vendorProfile->portfolio_expires_at?->format('d/m/Y') }}</strong>. Conecte sua conta oficial do Instagram abaixo para exibir o selo Verificado e liberar seu portfólio na Vitrine.
                            @endif
                        @elseif ($subscriptionExpired && $instagramVerified)
                            Sua conexão oficial ({{ $officialHandle ?? 'Instagram' }}) e as fotos importadas estão preservados. Renove a assinatura para reativar imediatamente o selo e o portfólio.
                        @else
                            Conclua os 2 passos abaixo (assinatura mensal + conexão com o Instagram) para exibir o selo <strong>Verificado</strong>, o <strong>@ oficial</strong> e a <strong>galeria exclusiva</strong> na Vitrine.
                        @endif
                    </p>
                </div>

                <a href="{{ route('showcase.show', $vendorProfile->slug) }}"
                   wire:navigate
                   class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors shrink-0">
                    Ver Perfil na Vitrine
                </a>
            </div>
        </section>

        {{-- 2-Step Checklist --}}
        <div class="grid gap-6 lg:grid-cols-12">
            {{-- Passo 1: Assinatura Verificada --}}
            <section class="lg:col-span-6 rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm flex flex-col justify-between space-y-4">
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                            Passo 1 • Assinatura Verificada
                        </span>

                        @if ($hasVerifiedExemption)
                            <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-3 py-1 text-xs font-semibold text-[#5A8F7B]">
                                Isento de cobrança pelo administrador
                            </span>
                        @elseif ($subscriptionActive)
                            <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-3 py-1 text-xs font-semibold text-[#5A8F7B]">
                                Ativa até {{ $vendorProfile->portfolio_expires_at?->format('d/m/Y') }}
                            </span>
                        @elseif ($subscriptionExpired)
                            <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-3 py-1 text-xs font-semibold text-[#C25E38]">
                                Expirada
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-[#FBF9F7] border border-[#EAE0DA] px-3 py-1 text-xs font-medium text-[#6E625F]">
                                Não assinada
                            </span>
                        @endif
                    </div>

                    <div class="space-y-1">
                        <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                            @if ($hasVerifiedExemption)
                                Perfil Verificado • <span class="text-[#5A8F7B]">Isento</span>
                            @else
                                Perfil Verificado • <span class="tabular-nums">R$ {{ number_format((float) $settings->portfolio_monthly_price, 2, ',', '.') }} / 30 dias</span>
                            @endif
                        </h2>

                        @if ($hasVerifiedExemption)
                            <p class="text-sm text-[#5A8F7B] font-medium tabular-nums">
                                Isento de cobrança pelo administrador ({{ $exemptionValidityLabel }}). Basta concluir o Passo 2 (conexão com o Instagram) para manter o selo Verificado e o portfólio ativos na Vitrine.
                            </p>
                            @if ($hasOwnPaidSubscription)
                                <p class="text-xs text-[#6E625F] tabular-nums">
                                    Você também possui uma assinatura paga própria válida até {{ $vendorProfile->portfolio_expires_at?->format('d/m/Y') }}.
                                </p>
                            @endif
                        @elseif ($subscriptionActive)
                            <p class="text-sm text-[#5A8F7B] font-medium">
                                Assinatura paga ativa até <span class="tabular-nums">{{ $vendorProfile->portfolio_expires_at?->format('d/m/Y') }}</span>. Ao renovar, mais 30 dias são somados ao período atual.
                            </p>
                        @elseif ($subscriptionExpired)
                            <p class="text-sm text-[#C25E38]">
                                Sua assinatura expirou em <span class="tabular-nums">{{ $vendorProfile->portfolio_expires_at?->format('d/m/Y') }}</span>. Selo e galeria foram ocultados da Vitrine, mas suas fotos e a conexão com o Instagram permanecem salvos.
                            </p>
                        @else
                            <p class="text-sm text-[#6E625F]">
                                Pague via Pix QR Code ou Cartão de Crédito (1x à vista) para liberar o selo Verificado e o portfólio exclusivo por 30 dias.
                            </p>
                        @endif
                    </div>
                </div>

                @if ($hasVerifiedExemption)
                    <div class="rounded-xl border border-[#5A8F7B]/30 bg-[#EBF3F0]/60 px-4 py-3 text-xs font-medium text-[#5A8F7B]">
                        Nenhuma cobrança mensal é necessária enquanto a isenção estiver ativa.
                    </div>
                @else
                    <div class="flex flex-col sm:flex-row flex-wrap gap-2.5 pt-2">
                        <button type="button"
                                @click="$dispatch('open-modal', { modal: 'vendor.verification-checkout', title: 'Assinar Perfil Verificado', maxWidth: 'lg' })"
                                class="flex-1 inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                            @if ($subscriptionActive)
                                Renovar Perfil Verificado
                            @elseif ($subscriptionExpired)
                                Reativar Perfil Verificado
                            @else
                                Assinar Perfil Verificado
                            @endif
                        </button>
                    </div>
                @endif
            </section>

            {{-- Passo 2: Conexão com o Instagram --}}
            <section class="lg:col-span-6 rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm flex flex-col justify-between space-y-4">
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                                Passo 2 • Conectar Instagram
                            </span>
                            @if ($instagramDriverIsSimulated)
                                <span class="inline-flex items-center rounded-full bg-[#FBF9F7] border border-[#EAE0DA] px-2.5 py-0.5 text-[11px] font-medium text-[#6E625F]">
                                    Modo de teste
                                </span>
                            @endif
                        </div>

                        @if ($instagramVerified && $instagramTokenExpired)
                            <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-3 py-1 text-xs font-semibold text-[#C25E38]">
                                Conexão expirada
                            </span>
                        @elseif ($instagramVerified)
                            <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-3 py-1 text-xs font-semibold text-[#5A8F7B]">
                                Verificado {{ $officialHandle ? '• '.$officialHandle : '' }}
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-[#FBF9F7] border border-[#EAE0DA] px-3 py-1 text-xs font-medium text-[#6E625F]">
                                Aguardando conexão
                            </span>
                        @endif
                    </div>

                    <div class="space-y-1">
                        <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                            Identidade Oficial &amp; Importação de Fotos
                        </h2>

                        @if ($instagramVerified)
                            <p class="text-sm text-[#6E625F]">
                                Conta oficial autenticada:
                                <strong class="text-[#2C2523]">{{ $officialHandle ?: $vendorProfile->instagram_user_id }}</strong>
                            </p>
                            @if ($instagramTokenExpired)
                                <p class="text-xs font-medium text-[#C25E38]">
                                    Conexão expirada — seu selo Verificado e portfólio continuam ativos na Vitrine até o fim da assinatura. Reconecte para atualizar suas fotos.
                                </p>
                            @endif
                            <p class="text-xs text-[#6E625F]">
                                Última atualização:
                                <strong class="text-[#2C2523] tabular-nums">
                                    {{ $vendorProfile->instagram_last_synced_at ? $vendorProfile->instagram_last_synced_at->format('d/m/Y H:i') : 'Ainda não atualizado' }}
                                </strong>
                            </p>
                        @else
                            <p class="text-sm text-[#6E625F]">
                                Faça a conexão oficial com o Instagram para comprovar que o <strong class="text-[#2C2523]">@</strong> é seu e importar suas publicações automaticamente.
                            </p>
                        @endif
                    </div>

                    @if ($instagramSyncPending)
                        <div wire:poll.3s="checkInstagramSyncStatus"
                             class="rounded-xl border border-[#C25E38]/30 bg-[#F9EBE6]/70 px-4 py-3 text-xs font-medium text-[#C25E38]">
                            Atualizando suas fotos do Instagram automaticamente. Elas aparecerão aqui em instantes.
                        </div>
                    @endif

                    @error('instagram_sync')
                        <div class="rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-3 text-xs font-medium text-[#C25E38]">
                            {{ $message }}
                        </div>
                    @enderror
                </div>

                <div class="flex flex-col sm:flex-row flex-wrap gap-2.5 pt-2">
                    @if ($instagramVerified)
                        @if ($instagramTokenValid)
                            <button type="button"
                                    wire:click="syncInstagramFeed"
                                    wire:loading.attr="disabled"
                                    wire:target="syncInstagramFeed"
                                    @disabled(! $subscriptionActive || $instagramSyncPending)
                                    class="flex-1 inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed">
                                @if ($instagramSyncPending)
                                    <span>Atualizando fotos...</span>
                                @else
                                    <span wire:loading.remove wire:target="syncInstagramFeed">Atualizar Fotos Agora</span>
                                    <span wire:loading wire:target="syncInstagramFeed">Atualizando...</span>
                                @endif
                            </button>
                        @endif

                        @if ($subscriptionActive)
                            <a href="{{ route('vendor.instagram.connect') }}"
                               x-data="{ connecting: false }"
                               @click="if (connecting) { $event.preventDefault(); return; } connecting = true"
                               @pageshow.window="connecting = false"
                               :aria-busy="connecting ? 'true' : 'false'"
                               :class="connecting ? 'opacity-75 pointer-events-none' : ''"
                               class="{{ $instagramTokenExpired ? 'flex-1 bg-[#C25E38] text-white hover:bg-[#A84D2B]' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38]' }} inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2.5 min-h-[44px] text-sm font-semibold transition-colors">
                                <svg x-show="connecting" x-cloak class="h-4 w-4 animate-spin shrink-0" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                    <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v3a5 5 0 0 0-5 5H4Z"></path>
                                </svg>
                                <span x-show="!connecting">{{ $instagramTokenExpired ? 'Reconectar Instagram' : 'Reconectar' }}</span>
                                <span x-show="connecting" x-cloak>Reconectando...</span>
                            </a>
                        @endif

                        <button type="button"
                                wire:click="disconnectInstagram"
                                wire:confirm="Desconectar o Instagram ocultará seu selo Verificado e o portfólio da Vitrine até reconectar. Suas fotos importadas e o período pago serão preservados. Deseja continuar?"
                                wire:loading.attr="disabled"
                                wire:target="disconnectInstagram"
                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#6E625F] hover:border-red-300 hover:text-red-700 transition-colors cursor-pointer">
                            Desconectar Instagram
                        </button>
                    @elseif ($subscriptionActive)
                        <a href="{{ route('vendor.instagram.connect') }}"
                           x-data="{ connecting: false }"
                           @click="if (connecting) { $event.preventDefault(); return; } connecting = true"
                           @pageshow.window="connecting = false"
                           :aria-busy="connecting ? 'true' : 'false'"
                           :class="connecting ? 'opacity-75 pointer-events-none' : ''"
                           class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors">
                            <svg x-show="connecting" x-cloak class="h-4 w-4 animate-spin shrink-0" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v3a5 5 0 0 0-5 5H4Z"></path>
                            </svg>
                            <span x-show="!connecting">Conectar Instagram</span>
                            <span x-show="connecting" x-cloak>Conectando...</span>
                        </a>
                    @else
                        <div class="w-full rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 text-xs text-[#6E625F]">
                            Conclua o Passo 1 (assinatura do Perfil Verificado) para liberar a conexão oficial com o Instagram.
                        </div>
                    @endif
                </div>
            </section>
        </div>

        {{-- Histórico de Pagamentos --}}
        <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
            <div class="space-y-1">
                <h2 class="font-serif text-lg font-semibold text-[#2C2523]">
                    Histórico de Pagamentos
                </h2>
                <p class="text-xs text-[#6E625F]">
                    Últimos 10 pedidos de contratação ou renovação do Perfil Verificado.
                </p>
            </div>

            @if ($recentOrders->isEmpty())
                <div class="rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-4 text-xs text-[#6E625F]">
                    Nenhum pagamento registrado ainda.
                </div>
            @else
                <div class="space-y-2.5">
                    @foreach ($recentOrders as $order)
                        @php
                            $orderStatusClass = match ($order->status) {
                                \App\Models\VendorVerificationOrder::STATUS_PAID => 'bg-[#EBF3F0] text-[#5A8F7B]',
                                \App\Models\VendorVerificationOrder::STATUS_FAILED, \App\Models\VendorVerificationOrder::STATUS_CANCELLED, \App\Models\VendorVerificationOrder::STATUS_EXPIRED => 'bg-[#F9EBE6] text-[#C25E38]',
                                default => 'bg-[#FFFFFF] border border-[#EAE0DA] text-[#6E625F]',
                            };
                        @endphp
                        <article wire:key="verif-order-{{ $order->id }}"
                                 class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                            <div class="space-y-0.5 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-[#2C2523] tabular-nums">
                                        R$ {{ number_format((float) $order->amount, 2, ',', '.') }}
                                    </span>
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $orderStatusClass }}">
                                        {{ $order->statusLabel() }}
                                    </span>
                                    <span class="text-xs text-[#6E625F]">
                                        {{ $order->paymentMethodLabel() }}
                                        @if (filled($order->card_last_four))
                                            • •••• {{ $order->card_last_four }}
                                        @endif
                                    </span>
                                </div>
                                <p class="text-xs text-[#6E625F] tabular-nums">
                                    Pedido #{{ $order->id }} • {{ $order->created_at?->format('d/m/Y H:i') }}
                                    @if ($order->period_starts_at && $order->period_ends_at)
                                        • Vigência: {{ $order->period_starts_at->format('d/m/Y') }} até {{ $order->period_ends_at->format('d/m/Y') }}
                                    @endif
                                </p>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Grade Gerenciável do Portfólio --}}
        <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div class="space-y-1">
                    <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                        Galeria do Portfólio
                    </h2>
                    <p class="text-sm text-[#6E625F] tabular-nums">
                        {{ $portfolioItems->total() }} {{ $portfolioItems->total() === 1 ? 'item cadastrado' : 'itens cadastrados' }}
                        • {{ $visibleItemsCount }} {{ $visibleItemsCount === 1 ? 'visível na Vitrine' : 'visíveis na Vitrine' }}
                    </p>
                </div>
            </div>

            @if ($portfolioItems->isEmpty())
                <div class="rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-6 text-center text-sm text-[#6E625F]">
                    Nenhum item no seu portfólio ainda. Conecte sua conta do Instagram acima e clique em "Atualizar Fotos Agora" para importar suas publicações recentes.
                </div>
            @else
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($portfolioItems as $item)
                        <x-vendor.portfolio-item-card wire:key="portfolio-item-{{ $item->id }}"
                                                       :item="$item"
                                                       :vendor-name="$vendorProfile->business_name"
                                                       mode="manage">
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
                        </x-vendor.portfolio-item-card>
                    @endforeach
                </div>

                @if ($portfolioItems->hasPages())
                    <div class="pt-2">
                        {{ $portfolioItems->links() }}
                    </div>
                @endif
            @endif
        </section>
    @endif
</div>
