@php
    $summary = $this->summary;
    $blockingReason = $this->blockingReason;
@endphp

<div class="space-y-6">
    {{-- Page Header --}}
    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="space-y-1.5">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                    Privacidade &amp; Controle da Conta
                </p>
                <h1 class="font-serif text-2xl sm:text-3xl font-semibold tracking-tight text-[#2C2523]">
                    Excluir meus dados
                </h1>
                <p class="text-sm text-[#6E625F]">
                    Gerencie ou solicite a exclusão definitiva dos dados vinculados à conta
                    <strong class="font-medium text-[#2C2523]">{{ $userEmail }}</strong>.
                </p>
            </div>

            <a href="{{ $homeRoute }}"
               wire:navigate
               class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors shrink-0">
                Voltar ao painel
            </a>
        </div>
    </section>

    {{-- Bloco 1: Remover apenas dados do Instagram (Fornecedores) --}}
    @if ($isVendor && $summary['has_instagram_data'])
        <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-4">
            <div class="space-y-1.5">
                <div class="inline-flex items-center rounded-full bg-[#F9EBE6] px-3 py-1 text-xs font-semibold text-[#C25E38]">
                    Exclusão parcial
                </div>
                <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                    Remover apenas dados do Instagram
                </h2>
                <p class="text-sm text-[#6E625F] leading-relaxed">
                    Encerra a conexão oficial com o Instagram
                    @if (filled($summary['instagram_handle']))
                        (<strong class="font-medium text-[#2C2523]">{{ $summary['instagram_handle'] }}</strong>)
                    @endif
                    e apaga todas as fotos e vídeos importados para o seu portfólio
                    (<strong class="font-medium text-[#2C2523] tabular-nums">{{ $summary['portfolio_items_count'] }}</strong>
                    {{ $summary['portfolio_items_count'] === 1 ? 'item' : 'itens' }}).
                </p>
                <p class="text-xs text-[#6E625F]">
                    Sua conta, seu perfil na Vitrine e eventual assinatura ou isenção do Perfil Verificado continuarão ativos.
                </p>
            </div>

            <div class="pt-1">
                <button type="button"
                        wire:click="removeInstagramData"
                        wire:confirm="Tem certeza que deseja remover sua conexão com o Instagram e apagar todas as fotos importadas? Sua conta e eventual assinatura no Nosso Voto serão mantidas."
                        wire:loading.attr="disabled"
                        wire:target="removeInstagramData"
                        class="w-full sm:w-auto inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-5 py-3 min-h-[48px] text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                    <span wire:loading.remove wire:target="removeInstagramData">Remover dados do Instagram</span>
                    <span wire:loading wire:target="removeInstagramData">Removendo dados...</span>
                </button>
            </div>
        </section>
    @endif

    {{-- Bloco 2: Excluir conta e todos os dados permanentemente --}}
    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5">
        <div class="space-y-1.5">
            <div class="inline-flex items-center rounded-full bg-red-50 border border-red-200 px-3 py-1 text-xs font-semibold text-red-700">
                Ação irreversível
            </div>
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                Excluir conta e todos os dados permanentemente
            </h2>
            <p class="text-sm text-[#6E625F] leading-relaxed">
                Ao confirmar, sua conta será encerrada imediatamente e os registros abaixo serão apagados de forma definitiva.
            </p>
        </div>

        {{-- Summary of data to be deleted --}}
        <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 sm:p-5 space-y-3">
            <p class="text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                O que será removido
            </p>

            @if ($isVendor)
                <ul class="space-y-2 text-sm text-[#2C2523]">
                    <li class="flex items-start gap-2.5">
                        <span class="mt-1.5 h-2 w-2 rounded-full bg-[#C25E38] shrink-0"></span>
                        <span>
                            Sua conta de acesso e
                            <strong class="tabular-nums">{{ $summary['profiles_count'] }}</strong>
                            {{ $summary['profiles_count'] === 1 ? 'perfil profissional na Vitrine' : 'perfis profissionais na Vitrine' }}@if (filled($summary['business_name'])) ({{ $summary['business_name'] }})@endif.
                        </span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="mt-1.5 h-2 w-2 rounded-full bg-[#C25E38] shrink-0"></span>
                        <span>
                            Conexão com o Instagram e
                            <strong class="tabular-nums">{{ $summary['portfolio_items_count'] }}</strong>
                            {{ $summary['portfolio_items_count'] === 1 ? 'item importado do portfólio' : 'itens importados do portfólio' }}.
                        </span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="mt-1.5 h-2 w-2 rounded-full bg-[#C25E38] shrink-0"></span>
                        <span>
                            Suas regiões de atendimento,
                            <strong class="tabular-nums">{{ $summary['blocked_dates_count'] }}</strong>
                            {{ $summary['blocked_dates_count'] === 1 ? 'data bloqueada' : 'datas bloqueadas' }},
                            cadastros manuais da agenda e histórico de verificação.
                        </span>
                    </li>
                </ul>
                <p class="pt-1 text-xs text-[#6E625F] border-t border-[#EAE0DA]">
                    Casais que já adicionaram seu serviço ao próprio planejamento manterão os registros de orçamento e contrato do casamento deles intactos, apenas sem o vínculo com seu perfil público.
                </p>
            @else
                <ul class="space-y-2 text-sm text-[#2C2523]">
                    <li class="flex items-start gap-2.5">
                        <span class="mt-1.5 h-2 w-2 rounded-full bg-[#C25E38] shrink-0"></span>
                        <span>
                            Sua conta de acesso
                            @if ($summary['has_wedding'] && filled($summary['couple_title']))
                                e o casamento <strong>{{ $summary['couple_title'] }}</strong>.
                            @else
                                e todas as preferências do casal.
                            @endif
                        </span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="mt-1.5 h-2 w-2 rounded-full bg-[#C25E38] shrink-0"></span>
                        <span>
                            <strong class="tabular-nums">{{ $summary['vendors_count'] }}</strong>
                            {{ $summary['vendors_count'] === 1 ? 'fornecedor registrado no orçamento' : 'fornecedores registrados no orçamento' }}.
                        </span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="mt-1.5 h-2 w-2 rounded-full bg-[#C25E38] shrink-0"></span>
                        <span>
                            <strong class="tabular-nums">{{ $summary['inspirations_count'] }}</strong>
                            {{ $summary['inspirations_count'] === 1 ? 'inspiração salva' : 'inspirações salvas' }},
                            <strong class="tabular-nums">{{ $summary['checklist_items_count'] }}</strong>
                            {{ $summary['checklist_items_count'] === 1 ? 'item da lista de preparativos' : 'itens da lista de preparativos' }}
                            e
                            <strong class="tabular-nums">{{ $summary['events_count'] }}</strong>
                            {{ $summary['events_count'] === 1 ? 'compromisso do calendário' : 'compromissos do calendário' }}.
                        </span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="mt-1.5 h-2 w-2 rounded-full bg-[#C25E38] shrink-0"></span>
                        <span>
                            <strong class="tabular-nums">{{ $summary['gift_items_count'] }}</strong>
                            {{ $summary['gift_items_count'] === 1 ? 'presente cadastrado' : 'presentes cadastrados' }}
                            e histórico da sua lista de presentes.
                        </span>
                    </li>
                </ul>
            @endif
        </div>

        {{-- Financial blocking alert for couples --}}
        @if ($blockingReason !== null)
            <div role="alert"
                 class="rounded-2xl border border-[#C25E38]/40 bg-[#F9EBE6] p-4 sm:p-5 space-y-3">
                <div class="space-y-1">
                    <p class="text-sm font-semibold text-[#2C2523]">
                        Não é possível excluir a conta agora
                    </p>
                    <p class="text-sm text-[#6E625F] leading-relaxed">
                        {{ $blockingReason }}
                    </p>
                </div>

                @if (! $isVendor)
                    <a href="{{ route('gifts.index') }}"
                       wire:navigate
                       class="w-full sm:w-auto inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors">
                        Ir para minha Carteira de Presentes
                    </a>
                @endif
            </div>
        @endif

        @error('deletion')
            <div role="alert"
                 class="rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-3 text-sm font-medium text-[#C25E38]">
                {{ $message }}
            </div>
        @enderror

        {{-- Deletion Confirmation Form --}}
        <form wire:submit="deleteAccount" class="space-y-4">
            <div>
                <label class="flex items-start gap-3 rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] cursor-pointer {{ $blockingReason !== null ? 'opacity-60 cursor-not-allowed' : '' }}">
                    <input type="checkbox"
                           wire:model="confirmDeletion"
                           @disabled($blockingReason !== null)
                           class="mt-0.5 h-5 w-5 rounded border-[#EAE0DA] text-[#C25E38] focus:ring-[#C25E38]">
                    <span class="text-sm text-[#2C2523] leading-snug">
                        Entendo que a exclusão da minha conta é permanente e não pode ser desfeita.
                    </span>
                </label>

                @error('confirmDeletion')
                    <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <x-ui.input id="current-password"
                        type="password"
                        wire:model="password"
                        label="Senha atual"
                        placeholder="Digite sua senha para confirmar"
                        autocomplete="current-password"
                        :disabled="$blockingReason !== null" />

            <div class="pt-1 flex flex-col sm:flex-row sm:items-center gap-3">
                <button type="submit"
                        @disabled($blockingReason !== null)
                        wire:loading.attr="disabled"
                        wire:target="deleteAccount"
                        class="w-full sm:w-auto inline-flex items-center justify-center rounded-xl border border-red-200 bg-red-600 px-6 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-red-700 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                    <span wire:loading.remove wire:target="deleteAccount">Excluir minha conta permanentemente</span>
                    <span wire:loading wire:target="deleteAccount">Excluindo conta...</span>
                </button>
            </div>
        </form>
    </section>

    <p class="text-xs text-[#6E625F] text-center sm:text-left">
        Dúvidas sobre seus dados? Consulte nossa
        <a href="{{ route('legal.privacy') }}" class="font-medium text-[#C25E38] underline decoration-[#EAE0DA] underline-offset-4 hover:text-[#A84D2B]">Política de Privacidade</a>
        ou as instruções em
        <a href="{{ route('legal.data-deletion') }}" class="font-medium text-[#C25E38] underline decoration-[#EAE0DA] underline-offset-4 hover:text-[#A84D2B]">Exclusão de Dados</a>.
    </p>
</div>
