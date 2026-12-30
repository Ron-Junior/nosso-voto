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
                && (
                    ($vendorProfile->portfolio_expires_at !== null && $vendorProfile->portfolio_expires_at->isFuture())
                    || $vendorProfile->isInSubscriptionGracePeriod()
                );
            $subscriptionActive = $vendorProfile->hasActivePaidSubscription();
            $subscriptionPastDue = ! $hasVerifiedExemption && $activeSubscription !== null && $activeSubscription->isPastDue();
            $subscriptionAutoActive = ! $hasVerifiedExemption && $activeSubscription !== null && $activeSubscription->isActive();
            $subscriptionCancelledWithinPeriod = ! $hasVerifiedExemption
                && $activeSubscription === null
                && $latestSubscription !== null
                && $latestSubscription->isCancelled()
                && $vendorProfile->portfolio_expires_at !== null
                && $vendorProfile->portfolio_expires_at->isFuture();
            $subscriptionSuspended = ! $hasVerifiedExemption
                && $activeSubscription === null
                && $latestSubscription !== null
                && $latestSubscription->isSuspended()
                && ! $subscriptionActive;
            $subscriptionExpired = ! $hasVerifiedExemption && ! $subscriptionPastDue && $vendorProfile->hasExpiredPaidPortfolio();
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
            $graceUntilDate = $activeSubscription?->grace_period_ends_at ?? $vendorProfile->portfolio_grace_until;
            $cardBrandLabel = filled($activeSubscription?->card_brand) ? strtoupper((string) $activeSubscription->card_brand) : null;
        @endphp

        {{-- Overall Verified Status Banner --}}
        <section class="rounded-2xl border {{ $subscriptionPastDue ? 'border-[#C25E38]/40 bg-[#F9EBE6]/80' : ($isFullyVerified ? 'border-[#5A8F7B]/35 bg-[#EBF3F0]/60' : ($subscriptionActive ? 'border-[#C25E38]/35 bg-[#F9EBE6]/60' : 'border-[#EAE0DA] bg-[#FFFFFF]')) }} p-5 shadow-sm">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($subscriptionPastDue)
                            <span class="inline-flex items-center rounded-full bg-[#C25E38] px-3 py-1 text-xs font-semibold text-white">
                                Pagamento pendente • 5 dias para regularizar
                            </span>
                        @elseif ($isFullyVerified)
                            <x-vendor.verified-badge :handle="$officialHandle" :url="$vendorProfile->instagramProfileUrl()" size="sm" />
                        @elseif ($subscriptionActive && ! $instagramVerified)
                            <span class="inline-flex items-center rounded-full bg-[#C25E38] px-3 py-1 text-xs font-semibold text-white">
                                Falta 1 passo para ativar o selo
                            </span>
                        @elseif (($subscriptionExpired || $subscriptionSuspended) && $instagramVerified)
                            <span class="inline-flex items-center rounded-full bg-[#F9EBE6] border border-[#C25E38]/30 px-3 py-1 text-xs font-semibold text-[#C25E38]">
                                Selo pausado • Assinatura {{ $subscriptionSuspended ? 'suspensa' : 'expirada' }}
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-[#FBF9F7] border border-[#EAE0DA] px-3 py-1 text-xs font-medium text-[#6E625F]">
                                Perfil não verificado
                            </span>
                        @endif
                    </div>

                    <p class="text-sm text-[#2C2523]">
                        @if ($subscriptionPastDue)
                            Não conseguimos aprovar a cobrança mensal do seu cartão. Seu selo <strong>Verificado</strong> e seu portfólio continuam visíveis até <strong class="tabular-nums">{{ $graceUntilDate?->format('d/m/Y') }}</strong> — regularize para evitar pausa na Vitrine.
                        @elseif ($isFullyVerified)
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
                        @elseif (($subscriptionExpired || $subscriptionSuspended) && $instagramVerified)
                            Sua conexão oficial ({{ $officialHandle ?? 'Instagram' }}) e as fotos importadas estão preservados. Assine novamente para reativar o selo e o portfólio na hora.
                        @else
                            Conclua os 2 passos abaixo (assinatura mensal no cartão + conexão com o Instagram) para exibir o selo <strong>Verificado</strong>, o <strong>@ oficial</strong> e a <strong>galeria exclusiva</strong> na Vitrine.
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
            {{-- Passo 1: Assinatura Mensal --}}
            <section class="lg:col-span-6 rounded-2xl border {{ $subscriptionPastDue ? 'border-[#C25E38]/40 bg-[#F9EBE6]/40' : 'border-[#EAE0DA] bg-[#FFFFFF]' }} p-6 shadow-sm flex flex-col justify-between space-y-4">
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                            Passo 1 • Assinatura Mensal
                        </span>

                        @if ($hasVerifiedExemption)
                            <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-3 py-1 text-xs font-semibold text-[#5A8F7B]">
                                Isento de cobrança pelo administrador
                            </span>
                        @elseif ($subscriptionPastDue)
                            <span class="inline-flex items-center rounded-full bg-[#C25E38] px-3 py-1 text-xs font-semibold text-white">
                                Pagamento pendente
                            </span>
                        @elseif ($subscriptionAutoActive)
                            <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-3 py-1 text-xs font-semibold text-[#5A8F7B]">
                                Ativa • Renovação automática
                            </span>
                        @elseif ($subscriptionCancelledWithinPeriod)
                            <span class="inline-flex items-center rounded-full bg-[#F9EBE6] border border-[#C25E38]/30 px-3 py-1 text-xs font-semibold text-[#C25E38]">
                                Cancelada • Ativa até {{ $vendorProfile->portfolio_expires_at?->format('d/m/Y') }}
                            </span>
                        @elseif ($subscriptionActive)
                            <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-3 py-1 text-xs font-semibold text-[#5A8F7B]">
                                Ativa até {{ $vendorProfile->portfolio_expires_at?->format('d/m/Y') }}
                            </span>
                        @elseif ($subscriptionSuspended)
                            <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-3 py-1 text-xs font-semibold text-[#C25E38]">
                                Suspensa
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

                    <div class="space-y-1.5">
                        <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                            @if ($hasVerifiedExemption)
                                Perfil Verificado • <span class="text-[#5A8F7B]">Isento</span>
                            @elseif ($subscriptionAutoActive || $subscriptionPastDue)
                                Perfil Verificado • <span class="tabular-nums">R$ {{ number_format((float) $activeSubscription->amount, 2, ',', '.') }} / mês</span>
                            @else
                                Perfil Verificado • <span class="tabular-nums">R$ {{ number_format((float) $settings->portfolio_monthly_price, 2, ',', '.') }} / mês</span>
                            @endif
                        </h2>

                        @if ($hasVerifiedExemption)
                            <p class="text-sm text-[#5A8F7B] font-medium tabular-nums">
                                Isento de cobrança pelo administrador ({{ $exemptionValidityLabel }}). Basta concluir o Passo 2 (conexão com o Instagram) para manter o selo Verificado e o portfólio ativos na Vitrine.
                            </p>
                            @if ($hasOwnPaidSubscription)
                                <p class="text-xs text-[#6E625F] tabular-nums">
                                    Você também possui um período pago válido até {{ $vendorProfile->portfolio_expires_at?->format('d/m/Y') }}.
                                </p>
                            @endif
                        @elseif ($subscriptionPastDue)
                            <div class="rounded-xl border border-[#C25E38]/30 bg-[#F9EBE6] p-3.5 text-sm text-[#2C2523] space-y-1">
                                <p class="font-semibold text-[#C25E38]">
                                    Prazo de 5 dias para regularizar
                                </p>
                                <p class="text-xs sm:text-sm text-[#2C2523]">
                                    Regularize até <strong class="tabular-nums">{{ $graceUntilDate?->format('d/m/Y') }}</strong> para manter seu selo Verificado e seu portfólio visíveis na Vitrine.
                                </p>
                            </div>
                        @elseif ($subscriptionAutoActive)
                            <p class="text-sm text-[#5A8F7B] font-medium">
                                Cobrança mensal automática ativa no cartão de crédito.
                            </p>
                            <div class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-3 text-xs text-[#6E625F] space-y-1 tabular-nums">
                                <p>
                                    Próxima cobrança:
                                    <strong class="text-[#2C2523]">
                                        {{ ($activeSubscription->next_billing_date ?? $vendorProfile->portfolio_expires_at)?->format('d/m/Y') ?? '—' }}
                                    </strong>
                                </p>
                                @if (filled($activeSubscription->card_last_four))
                                    <p>
                                        Cartão cadastrado:
                                        <strong class="text-[#2C2523]">
                                            {{ $cardBrandLabel ? $cardBrandLabel.' ' : '' }}•••• {{ $activeSubscription->card_last_four }}
                                        </strong>
                                    </p>
                                @endif
                            </div>
                        @elseif ($subscriptionCancelledWithinPeriod)
                            <p class="text-sm text-[#6E625F]">
                                A renovação automática está encerrada. Não haverá novas cobranças e seu selo continua ativo até <strong class="text-[#2C2523] tabular-nums">{{ $vendorProfile->portfolio_expires_at?->format('d/m/Y') }}</strong>.
                            </p>
                        @elseif ($subscriptionActive)
                            <p class="text-sm text-[#5A8F7B] font-medium">
                                Período pago ativo até <span class="tabular-nums">{{ $vendorProfile->portfolio_expires_at?->format('d/m/Y') }}</span>. Ative a assinatura mensal automática para manter seu selo sem interrupções.
                            </p>
                        @elseif ($subscriptionSuspended)
                            <p class="text-sm text-[#C25E38]">
                                Sua assinatura foi pausada e o selo está oculto da Vitrine. Suas fotos e a conexão com o Instagram continuam salvos.
                            </p>
                        @elseif ($subscriptionExpired)
                            <p class="text-sm text-[#C25E38]">
                                Sua assinatura expirou em <span class="tabular-nums">{{ $vendorProfile->portfolio_expires_at?->format('d/m/Y') }}</span>. Selo e galeria foram ocultados da Vitrine, mas suas fotos e a conexão com o Instagram permanecem salvos.
                            </p>
                        @else
                            <p class="text-sm text-[#6E625F]">
                                Cobrança mensal automática no cartão de crédito, com pagamento seguro pelo Asaas. Cancele a renovação automática quando quiser.
                            </p>
                        @endif
                    </div>

                    @error('subscription_action')
                        <div role="alert" class="rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-3 text-xs font-medium text-[#C25E38]">
                            {{ $message }}
                        </div>
                    @enderror
                </div>

                @if ($hasVerifiedExemption)
                    <div class="rounded-xl border border-[#5A8F7B]/30 bg-[#EBF3F0]/60 px-4 py-3 text-xs font-medium text-[#5A8F7B]">
                        Nenhuma cobrança mensal é necessária enquanto a isenção estiver ativa.
                    </div>
                @elseif ($subscriptionPastDue)
                    <div class="flex flex-col gap-2.5 pt-2">
                        @if (filled($activeSubscription->last_invoice_url))
                            <a href="{{ $activeSubscription->last_invoice_url }}"
                               target="_blank"
                               rel="noopener noreferrer"
                               class="w-full inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors">
                                Regularizar pagamento agora
                            </a>
                        @endif

                        @if ($isSimulatedBilling)
                            <button type="button"
                                    wire:click="simulatePastDueRegularization"
                                    wire:loading.attr="disabled"
                                    wire:target="simulatePastDueRegularization"
                                    class="w-full inline-flex items-center justify-center rounded-xl bg-[#5A8F7B] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#4b7a68] transition-colors cursor-pointer disabled:opacity-60">
                                Simular Regularização Paga
                            </button>
                        @endif

                        <button type="button"
                                wire:click="cancelAutomaticRenewal"
                                wire:confirm="Cancelar a renovação automática encerrará sua assinatura e pausará o selo na Vitrine. Deseja continuar?"
                                wire:loading.attr="disabled"
                                wire:target="cancelAutomaticRenewal"
                                class="w-full inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2.5 min-h-[44px] text-xs font-medium text-[#6E625F] hover:border-red-300 hover:text-red-700 transition-colors cursor-pointer">
                            Cancelar renovação automática
                        </button>
                    </div>
                @elseif ($subscriptionAutoActive)
                    <div class="flex flex-col gap-2.5 pt-2">
                        <div class="flex flex-col sm:flex-row gap-2.5">
                            <button type="button"
                                    @click="$dispatch('open-modal', { modal: 'vendor.verification-checkout', title: 'Trocar cartão da assinatura', params: { mode: 'replace_card' }, maxWidth: 'lg' })"
                                    class="flex-1 inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer">
                                Trocar cartão
                            </button>

                            <button type="button"
                                    wire:click="cancelAutomaticRenewal"
                                    wire:confirm="Não haverá novas cobranças no seu cartão e seu selo Verificado continuará ativo até {{ $vendorProfile->portfolio_expires_at?->format('d/m/Y') ?? 'o fim do período pago' }}. Deseja cancelar a renovação automática?"
                                    wire:loading.attr="disabled"
                                    wire:target="cancelAutomaticRenewal"
                                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2.5 min-h-[44px] text-xs font-medium text-[#6E625F] hover:border-red-300 hover:text-red-700 transition-colors cursor-pointer">
                                Cancelar renovação automática
                            </button>
                        </div>

                        @if ($isSimulatedBilling)
                            <div class="flex flex-wrap gap-2 pt-1">
                                <button type="button"
                                        wire:click="simulateMonthlyRenewal"
                                        wire:loading.attr="disabled"
                                        class="inline-flex items-center justify-center rounded-lg border border-[#5A8F7B]/30 bg-[#EBF3F0]/60 px-3 py-1.5 min-h-[36px] text-xs font-medium text-[#5A8F7B] hover:bg-[#EBF3F0] cursor-pointer">
                                    Testar renovação paga
                                </button>
                                <button type="button"
                                        wire:click="simulateMonthlyFailure"
                                        wire:loading.attr="disabled"
                                        class="inline-flex items-center justify-center rounded-lg border border-[#C25E38]/30 bg-[#F9EBE6]/60 px-3 py-1.5 min-h-[36px] text-xs font-medium text-[#C25E38] hover:bg-[#F9EBE6] cursor-pointer">
                                    Testar falha no cartão
                                </button>
                            </div>
                        @endif
                    </div>
                @else
                    <div class="flex flex-col sm:flex-row flex-wrap gap-2.5 pt-2">
                        <button type="button"
                                @click="$dispatch('open-modal', { modal: 'vendor.verification-checkout', title: 'Assinar Perfil Verificado', maxWidth: 'lg' })"
                                class="flex-1 inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                            @if ($subscriptionCancelledWithinPeriod)
                                Reativar assinatura mensal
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
                            Conclua o Passo 1 (assinatura mensal do Perfil Verificado) para liberar a conexão oficial com o Instagram.
                        </div>
                    @endif
                </div>
            </section>
        </div>

        {{-- Histórico de Mensalidades --}}
        <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
            <div class="space-y-1">
                <h2 class="font-serif text-lg font-semibold text-[#2C2523]">
                    Histórico de Mensalidades
                </h2>
                <p class="text-xs text-[#6E625F]">
                    Últimos 10 registros de cobrança do Perfil Verificado.
                </p>
            </div>

            @if ($recentOrders->isEmpty())
                <div class="rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-4 text-xs text-[#6E625F]">
                    Nenhuma mensalidade registrada ainda.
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
                                 class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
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
                                    Registro #{{ $order->id }} • {{ $order->created_at?->format('d/m/Y H:i') }}
                                    @if ($order->period_starts_at && $order->period_ends_at)
                                        • Vigência: {{ $order->period_starts_at->format('d/m/Y') }} até {{ $order->period_ends_at->format('d/m/Y') }}
                                    @endif
                                </p>
                            </div>

                            @if (filled($order->gateway_invoice_url))
                                <a href="{{ $order->gateway_invoice_url }}"
                                   target="_blank"
                                   rel="noopener noreferrer"
                                   class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors shrink-0">
                                    Ver recibo
                                </a>
                            @endif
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
