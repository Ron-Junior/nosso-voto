@php
    $resolvedEntityName = $entityName ?? config('legal.entity_name', 'Nosso Voto');
    $resolvedCompanyLabel = collect([
        $companyTradeName ?? config('legal.company_trade_name'),
        $companyLegalName ?? config('legal.company_legal_name'),
    ])->filter()->implode(' — ');
@endphp
<!DOCTYPE html>
<html lang="pt-BR" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>@yield('title', $resolvedEntityName)</title>
    <meta name="description" content="@yield('meta_description', 'Documentos institucionais e privacidade do Nosso Voto.')">
@include('partials.pwa-head')
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=lora:400,500,600,700|plus-jakarta-sans:400,500,600,700&display=swap" rel="stylesheet">

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body class="min-h-screen flex flex-col bg-[#FBF9F7] text-[#2C2523] font-sans antialiased selection:bg-[#F9EBE6] selection:text-[#C25E38]">
    <header class="sticky top-0 z-30 border-b border-[#EAE0DA] bg-[#FFFFFF]/95 backdrop-blur">
        <div class="mx-auto flex h-16 max-w-4xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
            <a href="{{ route('home') }}"
               onclick="if (window.__nossoVotoStandalone) { window.location.href = '{{ route('pwa.entry') }}'; return false; }"
               class="flex items-center gap-2.5 shrink-0 min-h-[44px]">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#C25E38] text-white shadow-sm">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z" />
                    </svg>
                </span>
                <span class="font-serif text-lg font-semibold tracking-tight text-[#2C2523]">{{ $resolvedEntityName }}</span>
            </a>

            <a href="{{ route('home') }}"
               class="pwa-hide inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 sm:px-4 py-2 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors shrink-0">
                Página inicial
            </a>
            <a href="{{ route('pwa.entry') }}"
               class="pwa-only items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 sm:px-4 py-2 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors shrink-0">
                Voltar ao aplicativo
            </a>
        </div>

        <div class="border-t border-[#EAE0DA] bg-[#FBF9F7]">
            <nav class="mx-auto flex max-w-4xl items-center gap-2 overflow-x-auto px-4 py-2 sm:px-6 lg:px-8" aria-label="Documentos institucionais">
                <a href="{{ route('legal.privacy') }}"
                   class="whitespace-nowrap inline-flex items-center justify-center rounded-xl px-3.5 py-2 min-h-[44px] text-sm font-medium transition-colors {{ request()->routeIs('legal.privacy') ? 'bg-[#F9EBE6] text-[#C25E38] font-semibold' : 'text-[#6E625F] hover:text-[#C25E38]' }}">
                    Privacidade
                </a>
                <a href="{{ route('legal.terms') }}"
                   class="whitespace-nowrap inline-flex items-center justify-center rounded-xl px-3.5 py-2 min-h-[44px] text-sm font-medium transition-colors {{ request()->routeIs('legal.terms') ? 'bg-[#F9EBE6] text-[#C25E38] font-semibold' : 'text-[#6E625F] hover:text-[#C25E38]' }}">
                    Termos de Uso
                </a>
                <a href="{{ route('legal.data-deletion') }}"
                   class="whitespace-nowrap inline-flex items-center justify-center rounded-xl px-3.5 py-2 min-h-[44px] text-sm font-medium transition-colors {{ request()->routeIs('legal.data-deletion') ? 'bg-[#F9EBE6] text-[#C25E38] font-semibold' : 'text-[#6E625F] hover:text-[#C25E38]' }}">
                    Exclusão de Dados
                </a>
            </nav>
        </div>
    </header>

    <main class="flex-1 w-full max-w-3xl mx-auto px-4 py-8 sm:px-6 sm:py-12">
        <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 sm:p-10 shadow-sm space-y-8">
            @yield('content')
        </article>
    </main>

    <footer class="border-t border-[#EAE0DA] bg-[#FFFFFF]">
        <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8 py-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-[#6E625F]">
            <div class="flex flex-col items-center sm:items-start gap-1">
                <div class="flex items-center gap-2">
                    <span class="font-serif text-sm font-semibold text-[#2C2523]">{{ $resolvedEntityName }}</span>
                    <span>•</span>
                    <span>Documentos e Privacidade</span>
                </div>
                @if ($resolvedCompanyLabel !== '')
                    <span class="text-xs text-[#6E625F]">Operado por {{ $resolvedCompanyLabel }}</span>
                @endif
            </div>

            <div class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2">
                <a href="{{ route('legal.privacy') }}" class="inline-flex items-center min-h-[44px] hover:text-[#C25E38] transition-colors">Privacidade</a>
                <a href="{{ route('legal.terms') }}" class="inline-flex items-center min-h-[44px] hover:text-[#C25E38] transition-colors">Termos de Uso</a>
                <a href="{{ route('legal.data-deletion') }}" class="inline-flex items-center min-h-[44px] hover:text-[#C25E38] transition-colors">Exclusão de Dados</a>
                <a href="{{ route('home') }}" class="pwa-hide inline-flex items-center min-h-[44px] font-medium text-[#C25E38] hover:text-[#A84D2B] transition-colors">Página inicial</a>
                <a href="{{ route('pwa.entry') }}" class="pwa-only items-center min-h-[44px] font-medium text-[#C25E38] hover:text-[#A84D2B] transition-colors">Voltar ao aplicativo</a>
            </div>
        </div>
    </footer>
</body>
</html>
