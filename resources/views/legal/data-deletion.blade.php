@extends('layouts.legal')

@section('title', 'Exclusão de Dados — '.$entityName)
@section('meta_description', 'Instruções simples para desconectar o Instagram e solicitar a exclusão da sua conta e dos seus dados no '.$entityName.'.')

@section('content')
    <header class="border-b border-[#EAE0DA] pb-6 space-y-2">
        <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">Controle sobre Seus Dados</p>
        <h1 class="font-serif text-2xl sm:text-3xl font-semibold tracking-tight text-[#2C2523]">
            Exclusão de Dados do Usuário
        </h1>
        <p class="text-sm text-[#6E625F]">
            {{ $entityName }} • Última atualização: {{ $lastUpdated }}
        </p>
    </header>

    <div class="space-y-8 text-sm sm:text-[15px] leading-relaxed text-[#6E625F]">
        <p>
            No <strong class="font-semibold text-[#2C2523]">{{ $entityName }}</strong>, você tem controle total sobre as suas informações. Escolha abaixo a forma mais prática para remover a conexão com o Instagram ou excluir permanentemente a sua conta e os seus dados.
        </p>

        <section class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-5 sm:p-6 space-y-4">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">Opção 1 — Excluir diretamente pela sua conta (imediato)</h2>
            <p>
                A forma mais rápida de gerenciar seus dados é entrando na sua conta do <strong class="font-semibold text-[#2C2523]">{{ $entityName }}</strong>:
            </p>
            <ul class="space-y-2 list-disc pl-5 marker:text-[#C25E38]">
                <li>
                    <strong class="font-semibold text-[#2C2523]">Fornecedores:</strong> podem escolher entre remover apenas a conexão oficial e as fotos importadas do Instagram (mantendo a conta e eventual assinatura no {{ $entityName }}) ou excluir permanentemente a conta inteira.
                </li>
                <li>
                    <strong class="font-semibold text-[#2C2523]">Noivos:</strong> podem excluir permanentemente a conta e todos os dados de planejamento do casamento, desde que não haja saldo disponível ou saque Pix pendente na carteira de presentes.
                </li>
            </ul>

            <div class="pt-1">
                @if (\Illuminate\Support\Facades\Route::has('account.data-deletion'))
                    <a href="{{ route('account.data-deletion') }}"
                       class="w-full sm:w-auto inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-6 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors">
                        Acessar exclusão de dados na minha conta
                    </a>
                @else
                    <a href="{{ route('login') }}"
                       class="w-full sm:w-auto inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#FFFFFF] px-6 py-3 min-h-[48px] text-sm font-semibold text-[#C25E38] hover:bg-[#F9EBE6] transition-colors">
                        Entrar na minha conta
                    </a>
                    <p class="mt-2 text-xs text-[#6E625F]">
                        Se preferir um pedido imediato de exclusão enquanto não consegue usar a tela da sua conta, utilize as opções 2 e 3 abaixo.
                    </p>
                @endif
            </div>
        </section>

        <section class="space-y-3">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">Opção 2 — Remover acesso pelo Instagram ou Facebook</h2>
            <p>
                Se você é fornecedor e conectou sua conta profissional do Instagram, também pode encerrar a permissão de leitura diretamente pela sua conta da Meta:
            </p>
            <ol class="space-y-2 list-decimal pl-5 marker:font-semibold marker:text-[#C25E38]">
                <li>Abra as configurações da sua conta no <strong class="font-semibold text-[#2C2523]">Instagram</strong> ou no <strong class="font-semibold text-[#2C2523]">Facebook</strong>.</li>
                <li>Acesse a seção <strong class="font-semibold text-[#2C2523]">Aplicativos e sites</strong>.</li>
                <li>Localize o <strong class="font-semibold text-[#2C2523]">{{ $entityName }}</strong> na lista de aplicativos ativos.</li>
                <li>Toque em <strong class="font-semibold text-[#2C2523]">Remover</strong> e confirme.</li>
            </ol>
            <p>
                Ao confirmar, o acesso de leitura à sua conta do Instagram é encerrado imediatamente.
            </p>
        </section>

        <section class="space-y-3">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">Opção 3 — Se você não consegue acessar sua conta (alternativa por e-mail)</h2>
            <p>
                Caso tenha perdido o acesso à sua conta ou prefira falar com nossa equipe, envie um e-mail para
                <a href="mailto:{{ $contactEmail }}" class="font-semibold text-[#C25E38] underline decoration-[#EAE0DA] underline-offset-4 hover:text-[#A84D2B]">{{ $contactEmail }}</a>
                informando:
            </p>
            <ul class="space-y-2 list-disc pl-5 marker:text-[#C25E38]">
                <li>o e-mail cadastrado na sua conta do {{ $entityName }};</li>
                <li>se for fornecedor, o nome de usuário (<span class="font-medium text-[#2C2523]">@</span>) do Instagram conectado (opcional, ajuda a localizar mais rápido).</li>
            </ul>
            <p class="rounded-xl border border-[#EAE0DA] bg-[#EBF3F0] px-4 py-3 text-sm font-medium text-[#2C2523]">
                Prazo de atendimento: responderemos e concluiremos a exclusão em até <strong class="font-semibold text-[#5A8F7B]">15 dias corridos</strong>, conforme a LGPD.
            </p>
        </section>

        <section class="space-y-3 border-t border-[#EAE0DA] pt-6">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">O que é removido e o que pode ser mantido por lei</h2>
            <ul class="space-y-3 list-disc pl-5 marker:text-[#C25E38]">
                <li>
                    <strong class="font-semibold text-[#2C2523]">Dados removidos:</strong> dados cadastrais, conexão oficial com o Instagram, fotos importadas do portfólio, agenda de atendimentos, orçamento, lista de preparativos, compromissos e inspirações salvas.
                </li>
                <li>
                    <strong class="font-semibold text-[#2C2523]">Dados que podem ser mantidos apenas pelo prazo legal:</strong> registros financeiros e fiscais relacionados a pagamentos ou resgates já realizados, exigidos pela legislação brasileira.
                </li>
            </ul>
        </section>
    </div>
@endsection
