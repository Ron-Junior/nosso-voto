<div class="space-y-5">
    @if ($vendorProfile === null)
        <div class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 text-sm text-[#6E625F]">
            Configure seu perfil profissional antes de assinar o Perfil Verificado.
        </div>
    @elseif ($verifiedPortfolioExemption !== null)
        <div class="rounded-2xl border border-[#5A8F7B]/35 bg-[#EBF3F0]/60 p-5 space-y-2">
            <p class="text-xs font-semibold uppercase tracking-wider text-[#5A8F7B]">
                Isenção Ativa
            </p>
            <p class="font-serif text-lg font-semibold text-[#2C2523]">
                Isento de cobrança pelo administrador
            </p>
            <p class="text-sm text-[#2C2523] tabular-nums">
                Este perfil possui isenção ativa do Perfil Verificado
                ({{ $verifiedPortfolioExemption->isPermanent() ? 'Permanente' : 'válida até '.$verifiedPortfolioExemption->expires_at->format('d/m/Y') }}).
                Não é necessário cadastrar cartão de crédito.
            </p>
            <p class="text-xs text-[#6E625F]">
                Lembre-se de fazer a conexão oficial com o Instagram na aba <strong>Verificado &amp; Portfólio</strong> para exibir o selo Verificado e a galeria na Vitrine.
            </p>
        </div>
        @error('subscription')
            <div role="alert" class="rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-3 text-xs font-medium text-[#C25E38]">
                {{ $message }}
            </div>
        @enderror
    @else
        {{-- Plan Summary --}}
        <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="space-y-0.5">
                    <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                        {{ $isCardReplacement ? 'Troca de Cartão da Assinatura' : 'Perfil Verificado • Assinatura Mensal' }}
                    </p>
                    <p class="font-serif text-lg font-semibold text-[#2C2523]">
                        {{ $vendorProfile->business_name }}
                    </p>
                </div>
                <div class="text-right">
                    <p class="text-xl font-bold tabular-nums text-[#2C2523]">
                        R$ {{ number_format($monthlyPrice, 2, ',', '.') }}
                    </p>
                    <p class="text-[11px] text-[#6E625F]">por mês no cartão</p>
                </div>
            </div>

            <p class="text-xs text-[#6E625F] leading-relaxed">
                @if ($isCardReplacement)
                    Você será direcionado à página segura do <strong class="text-[#2C2523]">Asaas</strong> para cadastrar o novo cartão de crédito.
                    @if ($nextBillingDatePreview !== null)
                        Não haverá cobrança hoje: a próxima mensalidade continua prevista para <strong class="text-[#2C2523] tabular-nums">{{ $nextBillingDatePreview }}</strong>.
                    @endif
                @else
                    Cobrança mensal automática no <strong class="text-[#2C2523]">cartão de crédito</strong>, processada com segurança pelo <strong class="text-[#2C2523]">Asaas</strong>. Inclui selo <strong class="text-[#5A8F7B]">Verificado</strong>, <strong class="text-[#2C2523]">@ oficial</strong> e <strong class="text-[#2C2523]">galeria exclusiva</strong> (requer conexão com o Instagram).
                    @if ($nextBillingDatePreview !== null)
                        Seu período atual já está pago até <strong class="text-[#2C2523] tabular-nums">{{ $nextBillingDatePreview }}</strong> — a próxima cobrança ocorrerá apenas após essa data.
                    @endif
                @endif
            </p>
        </div>

        @error('subscription')
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700">
                {{ $message }}
            </div>
        @enderror

        @if ($failureMessage !== '')
            <div role="alert" class="rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-3 text-xs font-medium text-[#C25E38]">
                {{ $failureMessage }}
            </div>
        @endif

        @if ($isSimulatedGateway && $pendingSubscription !== null && $pendingSubscription->isPending())
            <div class="rounded-2xl border border-[#5A8F7B]/35 bg-[#EBF3F0]/60 p-5 space-y-3">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#5A8F7B]">
                    Ambiente de Teste
                </p>
                <p class="text-sm text-[#2C2523]">
                    Escolha o resultado desejado para concluir o teste desta assinatura mensal de
                    <strong class="tabular-nums">R$ {{ number_format((float) $pendingSubscription->amount, 2, ',', '.') }}</strong>.
                </p>

                <div class="flex flex-col gap-2.5 pt-1">
                    <button type="button"
                            wire:click="simulateApprovedSubscription"
                            wire:loading.attr="disabled"
                            wire:target="simulateApprovedSubscription"
                            class="w-full inline-flex items-center justify-center rounded-xl bg-[#5A8F7B] px-5 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-[#4b7a68] transition-colors cursor-pointer disabled:opacity-60">
                        <span wire:loading.remove wire:target="simulateApprovedSubscription">Simular Assinatura Aprovada</span>
                        <span wire:loading wire:target="simulateApprovedSubscription">Confirmando...</span>
                    </button>

                    <button type="button"
                            wire:click="simulateFailedCard"
                            wire:loading.attr="disabled"
                            wire:target="simulateFailedCard"
                            class="w-full inline-flex items-center justify-center rounded-xl border border-[#C25E38]/40 bg-[#FFFFFF] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:bg-[#F9EBE6] transition-colors cursor-pointer disabled:opacity-60">
                        <span wire:loading.remove wire:target="simulateFailedCard">Simular Falha no Cartão</span>
                        <span wire:loading wire:target="simulateFailedCard">Processando...</span>
                    </button>
                </div>
            </div>
        @else
            <form wire:submit="startCheckout" class="space-y-4">
                <div>
                    <label for="sub_payer_name" class="block text-xs font-medium text-[#2C2523] mb-1">
                        Nome completo ou razão social
                    </label>
                    <input id="sub_payer_name"
                           type="text"
                           wire:model="payerName"
                           autocomplete="name"
                           placeholder="Seu nome ou nome da empresa"
                           class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                    @error('payerName')
                        <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="sub_payer_email" class="block text-xs font-medium text-[#2C2523] mb-1">
                            E-mail para recibos e avisos
                        </label>
                        <input id="sub_payer_email"
                               type="email"
                               wire:model="payerEmail"
                               autocomplete="email"
                               placeholder="seu@email.com"
                               class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        @error('payerEmail')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="sub_payer_document" class="block text-xs font-medium text-[#2C2523] mb-1">
                            CPF ou CNPJ
                        </label>
                        <input id="sub_payer_document"
                               type="text"
                               inputmode="numeric"
                               wire:model="payerDocument"
                               placeholder="000.000.000-00"
                               class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        @error('payerDocument')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 text-xs text-[#6E625F] space-y-1">
                    <p>
                        O preenchimento do cartão de crédito acontece exclusivamente na <strong class="text-[#2C2523]">página segura de pagamento do Asaas</strong>. O Nosso Voto nunca armazena o número, a validade ou o código de segurança do seu cartão.
                    </p>
                    <p>
                        Você pode <strong class="text-[#2C2523]">cancelar a renovação automática quando quiser</strong> pelo painel, mantendo seu selo ativo até o fim do período já pago.
                    </p>
                </div>

                <button type="submit"
                        wire:loading.attr="disabled"
                        wire:target="startCheckout"
                        class="w-full inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60">
                    <span wire:loading.remove wire:target="startCheckout">
                        @if ($isCardReplacement)
                            Continuar para trocar cartão
                        @elseif ($monthlyPrice <= 0)
                            Ativar Perfil Verificado (30 dias)
                        @else
                            Continuar para página segura de pagamento
                        @endif
                    </span>
                    <span wire:loading wire:target="startCheckout">Abrindo página segura...</span>
                </button>
            </form>
        @endif
    @endif
</div>
