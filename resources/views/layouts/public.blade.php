@php
    $pageTitle = $title ?? 'Lista de Presentes — Nosso Voto';
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>{{ $pageTitle }}</title>
@include('partials.pwa-head')
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=lora:400,500,600,700|plus-jakarta-sans:400,500,600,700&display=swap" rel="stylesheet">

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
    @livewireStyles
</head>
<body class="min-h-screen flex flex-col bg-[#FBF9F7] text-[#2C2523] font-sans antialiased selection:bg-[#F9EBE6] selection:text-[#C25E38]">
    <header class="border-b border-[#EAE0DA] bg-[#FFFFFF]/95 backdrop-blur sticky top-0 z-30">
        <div class="mx-auto flex h-16 max-w-5xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#C25E38] text-white shadow-sm">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z" />
                    </svg>
                </span>
                <div>
                    <span class="block font-serif text-lg font-semibold tracking-tight text-[#2C2523]">Nosso Voto</span>
                </div>
            </a>

            <div class="flex items-center gap-2 sm:gap-3">
                @auth
                    <a href="{{ auth()->user()->homeRoute() }}"
                       class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                        Meu Painel
                    </a>
                @else
                    <a href="{{ route('home') }}"
                       class="inline-flex items-center justify-center rounded-xl px-3 py-2 min-h-[44px] text-sm font-medium text-[#6E625F] hover:text-[#C25E38] transition-colors">
                        Conheça o Nosso Voto
                    </a>
                @endauth
            </div>
        </div>
    </header>

    <main class="flex-1 w-full max-w-5xl mx-auto px-4 py-8 sm:px-6 lg:px-8">
        <x-toast :message="session('status')" :listen="true" />

        {{ $slot }}
    </main>

    <footer class="border-t border-[#EAE0DA] bg-[#FFFFFF]/80 py-6">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-[#6E625F]">
            <span>Nosso Voto — Lista de presentes acolhedora e segura</span>
            <a href="{{ route('home') }}" class="font-medium text-[#C25E38] hover:text-[#A84D2B]">
                Criar lista de casamento
            </a>
        </div>
    </footer>

    @livewireScripts
</body>
</html>
