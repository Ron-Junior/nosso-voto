@extends('layouts.legal')

@section('title', 'Política de Privacidade — '.$entityName)
@section('meta_description', 'Saiba como o '.$entityName.' coleta, utiliza e protege os dados de noivos, fornecedores, cerimonialistas e convidados.')

@section('content')
    <header class="border-b border-[#EAE0DA] pb-6 space-y-2">
        <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">Transparência e Proteção de Dados</p>
        <h1 class="font-serif text-2xl sm:text-3xl font-semibold tracking-tight text-[#2C2523]">
            Política de Privacidade
        </h1>
        <p class="text-sm text-[#6E625F]">
            {{ $entityName }} • Última atualização: {{ $lastUpdated }}
        </p>
    </header>

    <div class="space-y-8 text-sm sm:text-[15px] leading-relaxed text-[#6E625F]">
        <section class="space-y-3">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">1. Quem somos e alcance desta política</h2>
            @php
                $privacyCompanyLabel = collect([$companyTradeName ?? null, $companyLegalName ?? null])->filter()->implode(' — ');
            @endphp
            <p>
                Esta Política de Privacidade explica de forma simples como o <strong class="font-semibold text-[#2C2523]">{{ $entityName }}</strong>@if ($privacyCompanyLabel !== ''), operado por <strong class="font-semibold text-[#2C2523]">{{ $privacyCompanyLabel }}</strong>,@endif coleta, utiliza, armazena e protege as informações pessoais de quem usa a nossa plataforma de planejamento de casamentos.
            </p>
            <p>
                Nosso compromisso é respeitar a sua privacidade e seguir a Lei Geral de Proteção de Dados (LGPD), coletando apenas o que é necessário para oferecer cada funcionalidade com segurança e transparência.
            </p>
        </section>

        <section class="space-y-3">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">2. Quais dados coletamos por perfil</h2>
            <ul class="space-y-3 list-disc pl-5 marker:text-[#C25E38]">
                <li>
                    <strong class="font-semibold text-[#2C2523]">Noivos:</strong> nome, e-mail, cidade e estado, data e informações de planejamento do casamento (orçamento, fornecedores cadastrados, lista de preparativos, compromissos e referências salvas do Pinterest), além dos itens da lista de presentes e da chave Pix informada para resgate.
                </li>
                <li>
                    <strong class="font-semibold text-[#2C2523]">Fornecedores:</strong> nome comercial, e-mail, cidade e estado, regiões e áreas de atuação, canais de contato escolhidos (WhatsApp e Instagram), agenda de atendimentos, datas bloqueadas e, quando autorizada a conexão com o Instagram, as fotos e vídeos importados para o portfólio.
                </li>
                <li>
                    <strong class="font-semibold text-[#2C2523]">Cerimonialistas e profissionais convidados:</strong> acesso colaborativo realizado pelo link exclusivo enviado pelos noivos, limitado às informações de organização e referências liberadas pelo casal. Profissionais convidados nunca acessam os dados financeiros da carteira de presentes Pix dos noivos.
                </li>
                <li>
                    <strong class="font-semibold text-[#2C2523]">Convidados:</strong> nome, e-mail, informações exigidas pelo meio de pagamento escolhido e a mensagem carinhosa enviada aos noivos ao escolher um presente.
                </li>
            </ul>
        </section>

        <section class="space-y-3">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">3. Conexão oficial com o Instagram</h2>
            <p>
                Quando um fornecedor escolhe conectar sua conta profissional do Instagram ao <strong class="font-semibold text-[#2C2523]">{{ $entityName }}</strong>, usamos essa permissão apenas para:
            </p>
            <ul class="space-y-2 list-disc pl-5 marker:text-[#C25E38]">
                <li>confirmar a autenticidade do perfil exibindo o nome de usuário oficial (<span class="font-medium text-[#2C2523]">@</span>);</li>
                <li>ler e exibir as fotos e vídeos publicados pelo próprio fornecedor na galeria do portfólio na Vitrine.</li>
            </ul>
            <p>
                O <strong class="font-semibold text-[#2C2523]">{{ $entityName }}</strong> nunca publica conteúdos em seu nome, nunca altera dados da sua conta e nunca acessa mensagens privadas no Instagram.
            </p>
        </section>

        <section class="space-y-3">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">4. Pagamentos e segurança</h2>
            <p>
                Os pagamentos realizados na <strong class="font-semibold text-[#2C2523]">lista de presentes</strong> (por Pix ou cartão de crédito) são processados diretamente pelo <strong class="font-semibold text-[#2C2523]">Mercado Pago</strong>.
            </p>
            <p>
                Os pagamentos da <strong class="font-semibold text-[#2C2523]">assinatura mensal do Perfil Verificado</strong> (cobrança mensal automática no cartão de crédito para fornecedores) são processados diretamente pelo <strong class="font-semibold text-[#2C2523]">Asaas</strong>.
            </p>
            <p>
                O <strong class="font-semibold text-[#2C2523]">{{ $entityName }}</strong> nunca armazena o número completo, a data de validade ou o código de segurança do seu cartão de crédito.
            </p>
        </section>

        <section class="space-y-3">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">5. Compartilhamento, segurança e armazenamento</h2>
            <p>
                Nós não vendemos nem alugamos seus dados pessoais a terceiros. As informações são compartilhadas apenas quando necessário para que o serviço funcione — como o envio de dados de pagamento ao Mercado Pago e ao Asaas e a exibição pública voluntária do perfil do fornecedor na Vitrine ou da lista de presentes dos noivos.
            </p>
            <p>
                Adotamos medidas de proteção de acesso e mantemos os dados armazenados apenas pelo tempo necessário para oferecer a plataforma, cumprir obrigações legais ou atender a solicitações de exclusão.
            </p>
        </section>

        <section class="space-y-3">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">6. Seus direitos (LGPD) e como excluir seus dados</h2>
            <p>
                Você pode, a qualquer momento, solicitar acesso às suas informações, pedir a correção de dados incompletos ou desatualizados, desconectar sua conta do Instagram e pedir a exclusão da sua conta e dos seus dados.
            </p>
            <p>
                Você pode excluir sua conta e seus dados diretamente dentro do aplicativo
                @if (\Illuminate\Support\Facades\Route::has('account.data-deletion'))
                    na área de <a href="{{ route('account.data-deletion') }}" class="font-semibold text-[#C25E38] underline decoration-[#EAE0DA] underline-offset-4 hover:text-[#A84D2B]">exclusão de dados da minha conta</a>,
                @endif
                seguindo o passo a passo completo em <a href="{{ route('legal.data-deletion') }}" class="font-semibold text-[#C25E38] underline decoration-[#EAE0DA] underline-offset-4 hover:text-[#A84D2B]">Exclusão de Dados</a>, ou entrando em contato pelo e-mail
                <a href="mailto:{{ $contactEmail }}" class="font-semibold text-[#C25E38] underline decoration-[#EAE0DA] underline-offset-4 hover:text-[#A84D2B]">{{ $contactEmail }}</a>.
            </p>
        </section>
    </div>
@endsection
