<div class="space-y-6">
    <x-admin.nav-tabs />

    <header class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-1.5">
        <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
            Painel Administrativo
        </p>
        <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-[#2C2523]">
            Configurações Globais da Plataforma
        </h1>
        <p class="text-sm text-[#6E625F]">
            Gerencie recursos opcionais, taxa da lista de presentes, valores dos planos e ciclos do Banner Principal.
        </p>
    </header>

    {{-- Feature Flag: Beta Banner Principal & Destaque Regional --}}
    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-serif text-lg font-semibold text-[#2C2523]">
                        Banner Principal &amp; Destaque Regional da Vitrine
                    </h2>
                    @if ($beta_showcase_highlights_enabled)
                        <span class="inline-flex items-center rounded-full bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B]">
                            Ativo na Vitrine
                        </span>
                    @else
                        <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-2.5 py-0.5 text-[11px] font-semibold text-[#C25E38]">
                            Em preparação • Oculto no site
                        </span>
                    @endif
                </div>
                <p class="text-sm text-[#6E625F]">
                    Controla globalmente a exibição do Banner Principal por ciclo e do Destaque Regional por praça na Vitrine, nos detalhes do fornecedor, no Painel do Fornecedor e na página inicial.
                </p>
            </div>

            <button type="button"
                    wire:click="toggleBetaShowcaseHighlights"
                    wire:loading.attr="disabled"
                    wire:target="toggleBetaShowcaseHighlights"
                    class="inline-flex items-center justify-center rounded-xl px-5 py-2.5 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer shrink-0 disabled:opacity-60 disabled:cursor-wait {{ $beta_showcase_highlights_enabled ? 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38]' : 'bg-[#C25E38] text-white hover:bg-[#A84D2B]' }}">
                <span wire:loading.remove wire:target="toggleBetaShowcaseHighlights">
                    {{ $beta_showcase_highlights_enabled ? 'Ocultar da Vitrine' : 'Liberar na Vitrine' }}
                </span>
                <span wire:loading wire:target="toggleBetaShowcaseHighlights">Atualizando...</span>
            </button>
        </div>
    </section>

    {{-- Feature Flag: Paywall Pinterest --}}
    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="space-y-1">
                <h2 class="font-serif text-lg font-semibold text-[#2C2523]">
                    Cobrança nas Inspirações do Pinterest
                </h2>
                <p class="text-sm text-[#6E625F]">
                    Define se profissionais convidados (Decoração, Maquiagem, Penteado, Fotografia, Espaço e Cerimonialista) precisam pagar para desbloquear as inspirações salvas pelo casal.
                </p>
            </div>

            <button type="button"
                    wire:click="togglePinterestPaywall"
                    wire:loading.attr="disabled"
                    wire:target="togglePinterestPaywall"
                    class="inline-flex items-center justify-center rounded-xl px-5 py-2.5 min-h-[44px] text-sm font-semibold transition-colors cursor-pointer shrink-0 disabled:opacity-60 disabled:cursor-wait {{ $paywall_pinterest_inspirations_enabled ? 'bg-[#C25E38] text-white hover:bg-[#A84D2B]' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38]' }}">
                <span wire:loading.remove wire:target="togglePinterestPaywall">
                    {{ $paywall_pinterest_inspirations_enabled ? 'Desativar Cobrança' : 'Ativar Cobrança' }}
                </span>
                <span wire:loading wire:target="togglePinterestPaywall">Atualizando...</span>
            </button>
        </div>
    </section>

    {{-- Numeric Settings Form --}}
    <form wire:submit="save" class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-6">
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="platform_gift_fee_percent" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                    Taxa da Lista de Presentes (%)
                </label>
                <input id="platform_gift_fee_percent"
                       type="number"
                       step="0.01"
                       min="0"
                       max="100"
                       wire:model="platform_gift_fee_percent"
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                @error('platform_gift_fee_percent')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="gift_card_max_installments" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                    Máximo de Parcelas no Cartão (1x a 12x)
                </label>
                <input id="gift_card_max_installments"
                       type="number"
                       min="1"
                       max="12"
                       wire:model="gift_card_max_installments"
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                @error('gift_card_max_installments')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="gift_card_min_installment_amount" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                    Valor Mínimo da Parcela (R$)
                </label>
                <input id="gift_card_min_installment_amount"
                       type="number"
                       step="0.01"
                       min="1"
                       max="10000"
                       wire:model="gift_card_min_installment_amount"
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                @error('gift_card_min_installment_amount')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="gift_card_simulated_monthly_interest_percent" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                    Juros Mensal Estimado no Cartão (% a partir de 2x)
                </label>
                <input id="gift_card_simulated_monthly_interest_percent"
                       type="number"
                       step="0.01"
                       min="0"
                       max="25"
                       wire:model="gift_card_simulated_monthly_interest_percent"
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                @error('gift_card_simulated_monthly_interest_percent')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="regional_highlight_monthly_price" class="flex flex-wrap items-center gap-2 text-sm font-medium text-[#2C2523] mb-1.5">
                    <span>Destaque Regional Mensal (R$)</span>
                    @if (! $beta_showcase_highlights_enabled)
                        <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-2 py-0.5 text-[10px] font-semibold text-[#C25E38]">
                            Em preparação (Oculto)
                        </span>
                    @endif
                </label>
                <input id="regional_highlight_monthly_price"
                       type="number"
                       step="0.01"
                       min="0"
                       wire:model="regional_highlight_monthly_price"
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                @error('regional_highlight_monthly_price')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="portfolio_monthly_price" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                    Perfil Verificado &amp; Portfólio Mensal (R$)
                </label>
                <input id="portfolio_monthly_price"
                       type="number"
                       step="0.01"
                       min="0"
                       wire:model="portfolio_monthly_price"
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                <p class="mt-1 text-xs text-[#6E625F]">
                    Valor usado em novas assinaturas mensais automáticas no cartão de crédito (assinaturas já ativas preservam o valor contratado).
                </p>
                @error('portfolio_monthly_price')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="banner_cycle_price" class="flex flex-wrap items-center gap-2 text-sm font-medium text-[#2C2523] mb-1.5">
                    <span>Valor do Ciclo do Banner (R$)</span>
                    @if (! $beta_showcase_highlights_enabled)
                        <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-2 py-0.5 text-[10px] font-semibold text-[#C25E38]">
                            Em preparação (Oculto)
                        </span>
                    @endif
                </label>
                <input id="banner_cycle_price"
                       type="number"
                       step="0.01"
                       min="0"
                       wire:model="banner_cycle_price"
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                @error('banner_cycle_price')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="banner_cycle_months" class="flex flex-wrap items-center gap-2 text-sm font-medium text-[#2C2523] mb-1.5">
                    <span>Duração do Ciclo do Banner (meses)</span>
                    @if (! $beta_showcase_highlights_enabled)
                        <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-2 py-0.5 text-[10px] font-semibold text-[#C25E38]">
                            Em preparação (Oculto)
                        </span>
                    @endif
                </label>
                <input id="banner_cycle_months"
                       type="number"
                       min="1"
                       max="24"
                       wire:model="banner_cycle_months"
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                @error('banner_cycle_months')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="banner_max_slots" class="flex flex-wrap items-center gap-2 text-sm font-medium text-[#2C2523] mb-1.5">
                    <span>Máximo de Vagas no Banner (limite 5)</span>
                    @if (! $beta_showcase_highlights_enabled)
                        <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-2 py-0.5 text-[10px] font-semibold text-[#C25E38]">
                            Em preparação (Oculto)
                        </span>
                    @endif
                </label>
                <input id="banner_max_slots"
                       type="number"
                       min="1"
                       max="5"
                       wire:model="banner_max_slots"
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                @error('banner_max_slots')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="pt-2 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-t border-[#EAE0DA]">
            <label class="inline-flex items-center gap-2.5 text-sm text-[#2C2523] cursor-pointer">
                <input type="checkbox"
                       wire:model="paywall_pinterest_inspirations_enabled"
                       class="h-4 w-4 rounded border-[#EAE0DA] text-[#C25E38] focus:ring-[#C25E38]">
                <span>Exigir pagamento nas inspirações do Pinterest</span>
            </label>

            <button type="submit"
                    wire:loading.attr="disabled"
                    wire:target="save"
                    class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-6 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                <span wire:loading.remove wire:target="save">Salvar Configurações</span>
                <span wire:loading wire:target="save">Salvando...</span>
            </button>
        </div>
    </form>

    {{-- Banner Cycles & Submissions Management --}}
    <livewire:admin.banner-cycles-manager key="admin-banner-cycles-manager" />

    {{-- Pix Wallet Withdrawals Queue --}}
    <livewire:admin.withdrawals-queue key="admin-withdrawals-queue" />
</div>
