@extends('layouts.legal')

@section('title', 'Termos de Uso — '.$entityName)
@section('meta_description', 'Conheça as regras de uso do '.$entityName.' para noivos, fornecedores, cerimonialistas e convidados.')

@section('content')
    <header class="border-b border-[#EAE0DA] pb-6 space-y-2">
        <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">Regras da Plataforma</p>
        <h1 class="font-serif text-2xl sm:text-3xl font-semibold tracking-tight text-[#2C2523]">
            Termos de Uso
        </h1>
        <p class="text-sm text-[#6E625F]">
            {{ $entityName }} • Última atualização: {{ $lastUpdated }}
        </p>
    </header>

    <div class="space-y-8 text-sm sm:text-[15px] leading-relaxed text-[#6E625F]">
        <section class="space-y-3">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">1. Cadastro e responsabilidade pela conta</h2>
            @php
                $termsCompanyLabel = collect([$companyTradeName ?? null, $companyLegalName ?? null])->filter()->implode(' — ');
            @endphp
            <p>
                Ao criar uma conta ou utilizar o <strong class="font-semibold text-[#2C2523]">{{ $entityName }}</strong>@if ($termsCompanyLabel !== ''), operado por <strong class="font-semibold text-[#2C2523]">{{ $termsCompanyLabel }}</strong>,@endif você concorda com estes Termos de Uso e confirma que tem idade legal para celebrar contratos e fornecer informações verdadeiras, completas e atualizadas.
            </p>
            <p>
                A guarda do seu e-mail e da sua senha de acesso é de sua responsabilidade. Caso suspeite de uso indevido da sua conta, altere sua senha e avise nossa equipe pelo e-mail
                <a href="mailto:{{ $contactEmail }}" class="font-semibold text-[#C25E38] underline decoration-[#EAE0DA] underline-offset-4 hover:text-[#A84D2B]">{{ $contactEmail }}</a>.
            </p>
        </section>

        <section class="space-y-3">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">2. Regras de uso para Noivos</h2>
            <p>
                As ferramentas de planejamento do casamento — incluindo controle de orçamento, registro de fornecedores, lista de preparativos, calendário, pasta de inspirações e lista de presentes — são oferecidas sem mensalidade para o casal.
            </p>
            <p>
                Os noivos podem convidar cerimonialistas e outros profissionais por meio de links exclusivos e encerrar ou revogar esse acesso quando desejarem.
            </p>
        </section>

        <section class="space-y-3">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">3. Regras de uso para Fornecedores</h2>
            <p>
                Profissionais e empresas de casamento podem criar seu perfil gratuito na Vitrine regional e utilizar a agenda para organizar atendimentos e datas indisponíveis.
            </p>
            <p>
                De forma opcional, o fornecedor pode contratar a assinatura mensal do <strong class="font-semibold text-[#2C2523]">Perfil Verificado</strong>, que inclui o selo oficial com conexão do Instagram e a galeria exclusiva de portfólio na Vitrine. A cobrança é feita automaticamente todo mês no cartão de crédito por meio do <strong class="font-semibold text-[#2C2523]">Asaas</strong>.
            </p>
            <p>
                Em caso de falha na cobrança mensal, o fornecedor tem <strong class="font-semibold text-[#2C2523]">5 dias</strong> para regularizar o pagamento antes que o selo e a galeria de portfólio fiquem pausados na Vitrine. A renovação automática pode ser cancelada a qualquer momento pelo painel, mantendo o selo ativo até o fim do período já pago.
            </p>
        </section>

        <section class="space-y-3">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">4. Responsabilidade pelo conteúdo publicado</h2>
            <p>
                Cada usuário é responsável pelos dados cadastrais, descrições de serviços, fotos importadas do Instagram, referências adicionadas e mensagens enviadas na lista de presentes.
            </p>
            <p>
                Não é permitido publicar conteúdo ilegal, ofensivo, enganoso ou que viole direitos autorais, de imagem ou de privacidade de terceiros.
            </p>
        </section>

        <section class="space-y-3">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">5. Lista de presentes, taxas e resgates via Pix</h2>
            <p>
                Os presentes escolhidos pelos convidados são pagos via Pix ou cartão de crédito por meio do Mercado Pago. O convidado paga o valor exibido no presente (no cartão parcelado, eventuais juros de parcelamento são exibidos claramente antes da confirmação do pagamento).
            </p>
            <p>
                A taxa de serviço da plataforma é descontada automaticamente do valor recebido antes da liberação do saldo líquido na carteira dos noivos, que pode ser resgatado para a chave Pix cadastrada pelo casal.
            </p>
        </section>

        <section class="space-y-3">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">6. Suspensão, cancelamento e atualizações</h2>
            <p>
                Você pode solicitar o cancelamento da sua conta e a exclusão dos seus dados a qualquer momento, seguindo as instruções da página de <a href="{{ route('legal.data-deletion') }}" class="font-semibold text-[#C25E38] underline decoration-[#EAE0DA] underline-offset-4 hover:text-[#A84D2B]">Exclusão de Dados</a>.
            </p>
            <p>
                O <strong class="font-semibold text-[#2C2523]">{{ $entityName }}</strong> pode suspender ou encerrar contas que descumpram estes Termos de Uso ou coloquem em risco a segurança de outros usuários, bem como ocultar temporariamente perfis da listagem pública da Vitrine para moderação, segurança ou contas de teste. Sempre que houver alterações relevantes nestes termos, atualizaremos a data no topo desta página.
            </p>
            <p>
                Em caso de dúvidas, fale com a gente pelo e-mail
                <a href="mailto:{{ $contactEmail }}" class="font-semibold text-[#C25E38] underline decoration-[#EAE0DA] underline-offset-4 hover:text-[#A84D2B]">{{ $contactEmail }}</a>.
            </p>
        </section>
    </div>
@endsection
