<div class="space-y-6"
     x-data="{
         publicUrl: @js($publicGiftsUrl),
         copyPublicLink() {
             if (navigator.clipboard && navigator.clipboard.writeText) {
                 navigator.clipboard.writeText(this.publicUrl);
             }
             $wire.notifyPublicLinkCopied();
         }
     }"
     @keydown.escape.window="if ($wire.showGiftModal) { $wire.closeGiftModal(); }">
    <x-toast :message="$statusMessage" />

    {{-- Header & Shareable Public Link --}}
    <header class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
            <div class="space-y-1.5">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                    Lista de Presentes &amp; Carteira Pix
                </p>
                <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-[#2C2523]">
                    {{ $wedding->coupleTitle() }}
                </h1>
                <p class="text-sm text-[#6E625F]">
                    Cadastre presentes ou cotas em dinheiro, compartilhe sua página com os convidados e resgate seus recebimentos direto via Chave Pix.
                </p>
            </div>

            <div class="flex flex-col sm:flex-row gap-2.5 shrink-0">
                <a href="{{ $publicGiftsUrl }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                    Ver Página dos Convidados
                </a>

                <button type="button"
                        wire:click="openNewGiftModal"
                        class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                    + Novo Presente
                </button>
            </div>
        </div>

        <div class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="min-w-0">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                    Link Público da Sua Lista de Presentes
                </p>
                <p class="mt-0.5 truncate font-mono text-xs sm:text-sm text-[#2C2523]">
                    {{ $publicGiftsUrl }}
                </p>
            </div>

            <button type="button"
                    @click="copyPublicLink()"
                    class="inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2 min-h-[44px] text-xs sm:text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer shrink-0">
                Copiar Link dos Convidados
            </button>
        </div>
    </header>

    {{-- Couple Transparency & Explicit Fee Acknowledgment Card --}}
    <section class="rounded-2xl border {{ $wedding->hasAcknowledgedGiftFee() ? 'border-[#EAE0DA] bg-[#FFFFFF]' : 'border-[#C25E38] bg-[#F9EBE6]/50' }} p-6 shadow-sm space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center rounded-lg bg-[#F9EBE6] px-2.5 py-1 text-xs font-semibold text-[#C25E38] tabular-nums">
                        Taxa da plataforma: {{ number_format($feePercent, 2, ',', '.') }}%
                    </span>
                    @if ($wedding->hasAcknowledgedGiftFee())
                        <span class="inline-flex items-center rounded-lg bg-[#EBF3F0] px-2.5 py-1 text-xs font-semibold text-[#5A8F7B]">
                            Ciência confirmada em {{ $wedding->gift_fee_acknowledged_at?->format('d/m/Y') }}
                        </span>
                    @else
                        <span class="inline-flex items-center rounded-lg bg-[#FFFFFF] border border-[#C25E38]/40 px-2.5 py-1 text-xs font-semibold text-[#C25E38]">
                            Confirmação necessária antes de criar presentes
                        </span>
                    @endif
                </div>

                <h2 class="font-serif text-lg font-semibold text-[#2C2523]">
                    Transparência sobre a Taxa Automática
                </h2>
                <p class="text-sm text-[#6E625F] leading-relaxed">
                    Os convidados visualizam e pagam <strong class="font-semibold text-[#2C2523]">exatamente o valor anunciado do presente</strong> — nenhuma taxa adicional é exibida ou cobrada deles no checkout.
                    A taxa de <strong class="font-semibold text-[#2C2523] tabular-nums">{{ number_format($feePercent, 2, ',', '.') }}%</strong> é descontada automaticamente ao confirmar cada presente, e o valor líquido cai direto na sua Carteira Pix.
                </p>
            </div>
        </div>

        @if (! $wedding->hasAcknowledgedGiftFee())
            <form wire:submit="acknowledgeGiftFee" class="rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 space-y-3">
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="checkbox"
                           wire:model="feeAcknowledgedCheckbox"
                           class="mt-1 h-5 w-5 rounded border-[#EAE0DA] text-[#C25E38] focus:ring-[#C25E38]">
                    <span class="text-sm text-[#2C2523] leading-relaxed">
                        Estou ciente de que a taxa de <strong class="tabular-nums">{{ number_format($feePercent, 2, ',', '.') }}%</strong> é descontada automaticamente de cada presente recebido e nunca é exibida nem cobrada do convidado.
                    </span>
                </label>
                @error('feeAcknowledgedCheckbox')
                    <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror

                <div class="flex justify-end">
                    <button type="submit"
                            wire:loading.attr="disabled"
                            wire:target="acknowledgeGiftFee"
                            class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60">
                        Confirmar Ciência e Liberar Cadastro
                    </button>
                </div>
            </form>
        @endif
    </section>

    {{-- Wallet KPIs --}}
    @island(name: 'wallet-kpis')
        @php($kpiWedding = $this->wedding)
        <section class="grid gap-4 sm:grid-cols-3">
            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1.5">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#5A8F7B]">
                    Saldo Disponível para Saque
                </p>
                <p class="text-2xl sm:text-3xl font-bold tabular-nums text-[#5A8F7B]">
                    R$ {{ number_format((float) $kpiWedding->wallet_balance_available, 2, ',', '.') }}
                </p>
                <p class="text-xs text-[#6E625F]">
                    Valor líquido já descontado da taxa e pronto para resgate via Pix.
                </p>
            </article>

            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1.5">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                    Total Líquido Recebido
                </p>
                <p class="text-2xl sm:text-3xl font-bold tabular-nums text-[#2C2523]">
                    R$ {{ number_format((float) $kpiWedding->wallet_total_received, 2, ',', '.') }}
                </p>
                <p class="text-xs text-[#6E625F] tabular-nums">
                    {{ $this->paidPurchasesCount }} {{ $this->paidPurchasesCount === 1 ? 'presente confirmado' : 'presentes confirmados' }}.
                </p>
            </article>

            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1.5">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                    Saques &amp; Resgates
                </p>
                <p class="text-2xl sm:text-3xl font-bold tabular-nums text-[#2C2523]">
                    R$ {{ number_format((float) $kpiWedding->wallet_total_withdrawn, 2, ',', '.') }}
                </p>
                <p class="text-xs text-[#6E625F] tabular-nums">
                    @if ($this->pendingWithdrawalsAmount > 0)
                        Em processamento: R$ {{ number_format($this->pendingWithdrawalsAmount, 2, ',', '.') }}
                    @else
                        Nenhum saque pendente de liquidação.
                    @endif
                </p>
            </article>
        </section>
    @endisland

    {{-- Gift Items Catalog CRUD --}}
    @island(name: 'gift-items')
        @php
            $islandFeePercent = $this->feePercent;
            $islandGiftItems = $this->giftItems;
            $islandCategoryLabels = \App\Models\GiftItem::categoryLabels();
        @endphp
        <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                        Presentes e Cotas Cadastradas
                    </h2>
                    <p class="text-sm text-[#6E625F]">
                        Cada item mostra o preço pago pelo convidado e o valor líquido que entra na sua carteira.
                    </p>
                </div>

                <button type="button"
                        wire:click="openNewGiftModal"
                        class="inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer shrink-0">
                    + Adicionar Presente
                </button>
            </div>

            @if ($islandGiftItems->isEmpty())
                <div class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-8 text-center space-y-3">
                    <p class="font-serif text-lg font-semibold text-[#2C2523]">
                        Sua lista de presentes ainda está vazia
                    </p>
                    <p class="text-sm text-[#6E625F] max-w-md mx-auto">
                        Crie cotas de lua de mel, jantares ou itens para a casa nova com simulação transparente do valor líquido.
                    </p>
                    <button type="button"
                            wire:click="openNewGiftModal"
                            class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                        Cadastrar Primeiro Presente
                    </button>
                </div>
            @else
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach ($islandGiftItems as $item)
                        @php
                            $itemBreakdown = app(\App\Services\GiftWalletService::class)->calculateBreakdown((float) $item->base_price, $islandFeePercent);
                            $soldOut = $item->isSoldOut();
                        @endphp
                        <article wire:key="gift-item-{{ $item->id }}"
                                 class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-5 flex flex-col justify-between gap-4">
                            <div class="space-y-3">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="space-y-1 min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="inline-flex items-center rounded-lg bg-[#FFFFFF] border border-[#EAE0DA] px-2.5 py-0.5 text-[11px] font-semibold text-[#6E625F]">
                                                {{ $islandCategoryLabels[$item->category] ?? 'Outros Presentes' }}
                                            </span>
                                            <span class="inline-flex items-center rounded-lg px-2.5 py-0.5 text-[11px] font-semibold {{ $item->is_active ? 'bg-[#EBF3F0] text-[#5A8F7B]' : 'bg-[#EAE0DA]/70 text-[#6E625F]' }}">
                                                {{ $item->is_active ? 'Ativo' : 'Pausado' }}
                                            </span>
                                            @if ($soldOut)
                                                <span class="inline-flex items-center rounded-lg bg-[#F9EBE6] px-2.5 py-0.5 text-[11px] font-semibold text-[#C25E38]">
                                                    Esgotado
                                                </span>
                                            @endif
                                        </div>

                                        <h3 class="font-serif text-lg font-semibold text-[#2C2523]">
                                            {{ $item->title }}
                                        </h3>
                                    </div>
                                </div>

                                @if (filled($item->description))
                                    <p class="text-xs sm:text-sm text-[#6E625F] leading-relaxed">
                                        {{ $item->description }}
                                    </p>
                                @endif

                                <div class="rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] p-3.5 grid grid-cols-2 gap-3">
                                    <div>
                                        <p class="text-[11px] font-medium text-[#6E625F]">Convidado paga</p>
                                        <p class="text-base font-bold tabular-nums text-[#2C2523]">
                                            R$ {{ number_format((float) $itemBreakdown['gross_amount'], 2, ',', '.') }}
                                        </p>
                                    </div>
                                    <div>
                                        <p class="text-[11px] font-medium text-[#5A8F7B]">Você recebe (líquido)</p>
                                        <p class="text-base font-bold tabular-nums text-[#5A8F7B]">
                                            R$ {{ number_format((float) $itemBreakdown['net_couple_amount'], 2, ',', '.') }}
                                        </p>
                                    </div>
                                </div>

                                <div class="space-y-1.5">
                                    <div class="flex items-center justify-between text-xs text-[#6E625F] tabular-nums">
                                        <span>Cotas recebidas: {{ $item->quota_sold }} de {{ $item->quota_total }}</span>
                                        <span>{{ $item->progressPercent() }}%</span>
                                    </div>
                                    <div class="h-2 w-full rounded-full bg-[#EAE0DA] overflow-hidden">
                                        <div class="h-full rounded-full bg-[#C25E38] transition-all"
                                             style="width: {{ $item->progressPercent() }}%"></div>
                                    </div>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-[#EAE0DA]">
                                <button type="button"
                                        wire:click="editGiftItem({{ $item->id }})"
                                        class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                    Editar
                                </button>

                                <button type="button"
                                        wire:click="toggleGiftItemActive({{ $item->id }})"
                                        class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                    {{ $item->is_active ? 'Pausar' : 'Ativar' }}
                                </button>

                                @if ((int) $item->quota_sold === 0)
                                    <button type="button"
                                            wire:click="deleteGiftItem({{ $item->id }})"
                                            class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#6E625F] hover:border-red-300 hover:text-red-600 transition-colors cursor-pointer">
                                        Excluir
                                    </button>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    @endisland

    {{-- Pix Settings & Withdrawals --}}
    <section class="grid gap-6 lg:grid-cols-2">
        {{-- Configure Pix Key --}}
        <form wire:submit="savePixSettings" class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
            <div class="space-y-1">
                <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                    Chave Pix para Resgate
                </h2>
                <p class="text-sm text-[#6E625F]">
                    Cadastre a chave Pix da conta onde o casal deseja receber os valores resgatados.
                </p>
            </div>

            <div class="space-y-4">
                <div>
                    <label for="pix_key_type" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                        Tipo de Chave Pix
                    </label>
                    <select id="pix_key_type"
                            wire:model="pix_key_type"
                            class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        @foreach ($pixKeyTypeLabels as $typeValue => $typeLabel)
                            <option value="{{ $typeValue }}">{{ $typeLabel }}</option>
                        @endforeach
                    </select>
                    @error('pix_key_type')
                        <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="pix_key" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                        Chave Pix
                    </label>
                    <input id="pix_key"
                           type="text"
                           wire:model="pix_key"
                           placeholder="Informe sua chave Pix"
                           class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                    @error('pix_key')
                        <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="flex justify-end pt-2">
                <button type="submit"
                        wire:loading.attr="disabled"
                        wire:target="savePixSettings"
                        class="w-full sm:w-auto inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer disabled:opacity-60">
                    Salvar Chave Pix
                </button>
            </div>
        </form>

        {{-- Request Withdrawal --}}
        <form wire:submit="requestWithdrawal" class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
            <div class="space-y-1">
                <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                    Solicitar Saque via Pix
                </h2>
                <p class="text-sm text-[#6E625F] tabular-nums">
                    Saldo disponível: <strong class="text-[#5A8F7B]">R$ {{ number_format((float) $wedding->wallet_balance_available, 2, ',', '.') }}</strong>
                </p>
            </div>

            @if ($wedding->hasPixKeyConfigured())
                <div class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 text-xs text-[#6E625F]">
                    Destino configurado:
                    <strong class="text-[#2C2523]">
                        {{ $pixKeyTypeLabels[$wedding->pix_key_type] ?? $wedding->pix_key_type }} — {{ $wedding->pix_key }}
                    </strong>
                </div>
            @else
                <div class="rounded-xl border border-[#EAE0DA] bg-[#F9EBE6]/60 px-4 py-3 text-xs text-[#C25E38]">
                    Cadastre sua Chave Pix ao lado antes de solicitar um saque.
                </div>
            @endif

            <div>
                <div class="flex items-center justify-between gap-2 mb-1.5">
                    <label for="withdrawal_amount" class="block text-sm font-medium text-[#2C2523]">
                        Valor do Saque (R$)
                    </label>
                    @if ((float) $wedding->wallet_balance_available > 0)
                        <button type="button"
                                wire:click="fillMaxWithdrawal"
                                class="text-xs font-semibold text-[#C25E38] hover:text-[#A84D2B] cursor-pointer">
                            Usar saldo total
                        </button>
                    @endif
                </div>
                <input id="withdrawal_amount"
                       type="number"
                       step="0.01"
                       min="0.01"
                       wire:model="withdrawal_amount"
                       placeholder="0.00"
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                @error('withdrawal_amount')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex justify-end pt-2">
                <button type="submit"
                        wire:loading.attr="disabled"
                        wire:target="requestWithdrawal"
                        class="w-full sm:w-auto inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60">
                    Solicitar Saque Pix
                </button>
            </div>
        </form>
    </section>

    {{-- Withdrawals History --}}
    @island(name: 'wallet-withdrawals')
        @php($islandWithdrawals = $this->withdrawals)
        @if ($islandWithdrawals->isNotEmpty())
            <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
                <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                    Histórico de Saques
                </h2>

                <div class="space-y-3">
                    @foreach ($islandWithdrawals as $withdrawal)
                        <article wire:key="withdrawal-{{ $withdrawal->id }}"
                                 class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="inline-flex items-center rounded-lg px-2.5 py-0.5 text-xs font-semibold {{ $withdrawal->isApprovedPaid() ? 'bg-[#EBF3F0] text-[#5A8F7B]' : 'bg-[#F9EBE6] text-[#C25E38]' }}">
                                        {{ $withdrawal->statusLabel() }}
                                    </span>
                                    <span class="text-xs text-[#6E625F]">
                                        Solicitado em {{ $withdrawal->requested_at?->format('d/m/Y H:i') }}
                                    </span>
                                </div>
                                <p class="text-xs text-[#6E625F]">
                                    {{ $withdrawal->pixKeyTypeLabel() }}: <span class="font-medium text-[#2C2523]">{{ $withdrawal->pix_key }}</span>
                                </p>
                            </div>

                            <p class="text-lg font-bold tabular-nums text-[#2C2523]">
                                R$ {{ number_format((float) $withdrawal->amount, 2, ',', '.') }}
                            </p>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
    @endisland

    {{-- Guest Messages Wall & Couple Financial Statement --}}
    @island(name: 'paid-purchases')
        @php($islandPaidPurchases = $this->paidPurchases)
        <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
            <div class="space-y-1">
                <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                    Mural de Recados &amp; Presentes Recebidos
                </h2>
                <p class="text-sm text-[#6E625F]">
                    Mensagens enviadas pelos convidados e valor recebido na sua carteira.
                </p>
            </div>

            @if ($islandPaidPurchases->isEmpty())
                <div class="rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-6 text-center text-sm text-[#6E625F]">
                    Quando os convidados presentearem vocês pelo link público, os recados e valores creditados aparecerão aqui.
                </div>
            @else
                <div class="space-y-3">
                    @foreach ($islandPaidPurchases as $purchase)
                        <article wire:key="purchase-{{ $purchase->id }}"
                                 class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-5 space-y-3">
                            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2">
                                <div class="space-y-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-serif text-base font-semibold text-[#2C2523]">
                                            {{ $purchase->guest_name }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-[#6E625F]">
                                        Presente: <strong class="text-[#2C2523]">{{ $purchase->giftItem?->title ?? 'Presente' }}</strong>
                                        @if ($purchase->paid_at !== null)
                                            • {{ $purchase->paid_at->format('d/m/Y H:i') }}
                                        @endif
                                    </p>
                                </div>

                                <span class="text-base font-bold tabular-nums text-[#5A8F7B]">
                                    + R$ {{ number_format((float) $purchase->net_couple_amount, 2, ',', '.') }} líquido
                                </span>
                            </div>

                            @if (filled($purchase->guest_message))
                                <blockquote class="rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] p-3.5 text-sm italic text-[#2C2523] leading-relaxed">
                                    “{{ $purchase->guest_message }}”
                                </blockquote>
                            @endif

                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-[#6E625F] tabular-nums">
                                <span>Valor do presente: <strong class="text-[#2C2523]">R$ {{ number_format((float) $purchase->gross_amount, 2, ',', '.') }}</strong></span>
                                <span>Taxa automática ({{ number_format((float) $purchase->fee_percent_snapshot, 2, ',', '.') }}%): <strong class="text-[#C25E38]">- R$ {{ number_format((float) $purchase->platform_fee_amount, 2, ',', '.') }}</strong></span>
                                <span>Valor recebido na carteira: <strong class="text-[#5A8F7B]">R$ {{ number_format((float) $purchase->net_couple_amount, 2, ',', '.') }}</strong></span>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    @endisland

    {{-- Gift Item Create / Edit Modal --}}
    @if ($showGiftModal)
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-[#2C2523]/50 p-0 sm:p-4"
             role="dialog"
             aria-modal="true">
            <div class="w-full sm:max-w-lg max-h-[90vh] overflow-y-auto rounded-t-3xl sm:rounded-3xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-xl space-y-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                        {{ $editingGiftId !== null ? 'Editar Presente' : 'Novo Presente' }}
                    </h2>
                    <button type="button"
                            wire:click="closeGiftModal"
                            class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl text-[#6E625F] hover:bg-[#FBF9F7] hover:text-[#2C2523] cursor-pointer">
                        ✕
                    </button>
                </div>

                <form wire:submit="saveGiftItem" class="space-y-4">
                    <div>
                        <label for="gift_title" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Título do Presente
                        </label>
                        <input id="gift_title"
                               type="text"
                               wire:model="title"
                               placeholder="Ex.: Jantar Romântico em Paris"
                               class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        @error('title')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="gift_category" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Categoria
                            </label>
                            <select id="gift_category"
                                    wire:model="category"
                                    class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                @foreach ($categoryLabels as $catKey => $catLabel)
                                    <option value="{{ $catKey }}">{{ $catLabel }}</option>
                                @endforeach
                            </select>
                            @error('category')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="gift_quota_total" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Quantidade de Cotas
                            </label>
                            <input id="gift_quota_total"
                                   type="number"
                                   min="1"
                                   max="500"
                                   wire:model="quota_total"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('quota_total')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    @php($previewBreakdown = $this->previewBreakdown)
                    <div class="space-y-4"
                         x-data="{
                             price: $wire.entangle('base_price'),
                             feePercent: @js($feePercent),
                             numericPrice() {
                                 const parsed = parseFloat(String(this.price || '0').replace(',', '.'));
                                 return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
                             },
                             feeAmount() {
                                 return Math.round(this.numericPrice() * (this.feePercent / 100) * 100) / 100;
                             },
                             netAmount() {
                                 return Math.max(0, Math.round((this.numericPrice() - this.feeAmount()) * 100) / 100);
                             },
                             formatBrl(value) {
                                 return value.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                             }
                         }">
                        <div>
                            <label for="gift_base_price" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Valor Exibido ao Convidado (R$)
                            </label>
                            <input id="gift_base_price"
                                   type="number"
                                   step="0.01"
                                   min="10"
                                   wire:model="base_price"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm font-semibold tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('base_price')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Live Fee Absorption Simulation for Couple --}}
                        <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-2">
                            <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                                Simulação por Cota (Desconto Automático)
                            </p>
                            <div class="flex items-center justify-between text-sm tabular-nums">
                                <span class="text-[#6E625F]">Convidado vê e paga</span>
                                <span class="font-semibold text-[#2C2523]"
                                      x-text="'R$ ' + formatBrl(numericPrice())">R$ {{ number_format((float) $previewBreakdown['gross_amount'], 2, ',', '.') }}</span>
                            </div>
                            <div class="flex items-center justify-between text-sm tabular-nums">
                                <span class="text-[#6E625F]">Taxa automática ({{ number_format((float) $previewBreakdown['fee_percent'], 2, ',', '.') }}%)</span>
                                <span class="font-semibold text-[#C25E38]"
                                      x-text="'- R$ ' + formatBrl(feeAmount())">- R$ {{ number_format((float) $previewBreakdown['platform_fee_amount'], 2, ',', '.') }}</span>
                            </div>
                            <div class="pt-2 border-t border-[#EAE0DA] flex items-center justify-between text-sm tabular-nums">
                                <span class="font-semibold text-[#2C2523]">Você recebe na Carteira Pix</span>
                                <span class="text-base font-bold text-[#5A8F7B]"
                                      x-text="'R$ ' + formatBrl(netAmount())">R$ {{ number_format((float) $previewBreakdown['net_couple_amount'], 2, ',', '.') }}</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="gift_description" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Descrição Carinhosa (opcional)
                        </label>
                        <textarea id="gift_description"
                                  rows="3"
                                  wire:model="description"
                                  placeholder="Conte aos convidados como esse presente vai tornar o momento especial..."
                                  class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none"></textarea>
                        @error('description')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="gift_image_url" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            URL da Foto (opcional)
                        </label>
                        <input id="gift_image_url"
                               type="url"
                               wire:model="image_url"
                               placeholder="https://..."
                               
                               class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                        @error('image_url')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    @if (! $wedding->hasAcknowledgedGiftFee())
                        <div class="rounded-xl border border-[#C25E38]/40 bg-[#F9EBE6]/50 p-3.5 space-y-2">
                            <label class="flex items-start gap-2.5 cursor-pointer">
                                <input type="checkbox"
                                       wire:model="feeAcknowledgedCheckbox"
                                       class="mt-1 h-4 w-4 rounded border-[#EAE0DA] text-[#C25E38] focus:ring-[#C25E38]">
                                <span class="text-xs text-[#2C2523] leading-relaxed">
                                    Estou ciente de que a taxa de <strong class="tabular-nums">{{ number_format($feePercent, 2, ',', '.') }}%</strong> é descontada automaticamente e não é exibida nem cobrada do convidado.
                                </span>
                            </label>
                            @error('feeAcknowledgedCheckbox')
                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox"
                               wire:model="is_active"
                               class="h-4 w-4 rounded border-[#EAE0DA] text-[#C25E38] focus:ring-[#C25E38]">
                        <span class="text-sm text-[#2C2523]">Exibir presente na página pública</span>
                    </label>

                    <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-2">
                        <button type="button"
                                wire:click="closeGiftModal"
                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-5 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] cursor-pointer">
                            Cancelar
                        </button>
                        <button type="submit"
                                wire:loading.attr="disabled"
                                wire:target="saveGiftItem"
                                class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-6 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60">
                            {{ $editingGiftId !== null ? 'Salvar Alterações' : 'Cadastrar Presente' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
