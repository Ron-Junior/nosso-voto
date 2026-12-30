@php
    $user = auth()->user();
    $pageTitle = $title ?? 'Nosso Voto — Planejamento de Casamentos';
    $brandHref = $user ? $user->homeRoute() : route('home');
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<x-layouts.head :title="$pageTitle" />
<body class="min-h-screen bg-[#FBF9F7] text-[#2C2523] font-sans antialiased selection:bg-[#F9EBE6] selection:text-[#C25E38]">
    <div class="min-h-screen flex flex-col lg:flex-row">
        @if ($user)
            <aside class="hidden lg:flex lg:w-72 lg:flex-col lg:fixed lg:inset-y-0 bg-[#FFFFFF] border-r border-[#EAE0DA] z-30">
                <div class="flex flex-col h-full px-6 py-6">
                    <a href="{{ $brandHref }}" class="flex items-center gap-3 mb-8 group">
                        <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-[#C25E38] text-white shadow-sm group-hover:bg-[#A84D2B] transition-colors">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z" />
                            </svg>
                        </span>
                        <div>
                            <span class="block font-serif text-xl font-semibold tracking-tight text-[#2C2523]">Nosso Voto</span>
                            <span class="block text-xs text-[#6E625F]">Gestão de Casamentos</span>
                        </div>
                    </a>

                    <div class="mb-6 rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4">
                        <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                            {{ $user->roleLabel() }}
                        </p>
                        <p class="mt-1.5 truncate text-sm font-semibold text-[#2C2523]">{{ $user->name }}</p>
                        <p class="truncate text-xs text-[#6E625F]">{{ $user->email }}</p>
                    </div>

                    <nav class="flex-1 space-y-1.5" aria-label="Menu principal">
                        <x-layouts.nav-items :user="$user" variant="sidebar" />
                    </nav>

                    <div class="pt-4 border-t border-[#EAE0DA] space-y-2">
                        @if (! $user->isAdmin())
                            <a href="{{ route('account.data-deletion') }}"
                               wire:navigate
                               class="w-full flex items-center justify-center gap-2 rounded-xl px-4 py-2 min-h-[44px] text-xs font-medium transition-colors {{ request()->routeIs('account.data-deletion') ? 'bg-[#F9EBE6] text-[#C25E38] font-semibold' : 'text-[#6E625F] hover:bg-[#FBF9F7] hover:text-[#2C2523]' }}">
                                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                </svg>
                                <span>Excluir meus dados</span>
                            </a>
                        @endif

                        <form method="POST" action="{{ route('logout') }}" x-data="{ standalone: Boolean(window.__nossoVotoStandalone) }">
                            @csrf
                            <input type="hidden" name="pwa_standalone" :value="standalone ? '1' : '0'" value="0">
                            <button type="submit"
                                    class="w-full flex items-center justify-center gap-2 rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 9V5.25A2.25 2.25 0 0 1 10.5 3h6a2.25 2.25 0 0 1 2.25 2.25v13.5A2.25 2.25 0 0 1 16.5 21h-6a2.25 2.25 0 0 1-2.25-2.25V15m-3 0-3-3m0 0 3-3m-3 3H15" />
                                </svg>
                                <span>Sair da Conta</span>
                            </button>
                        </form>
                    </div>
                </div>
            </aside>
        @endif

        {{-- Content Shell --}}
        <div class="flex-1 flex flex-col min-w-0 {{ $user ? 'lg:pl-72' : '' }}">
            {{-- Top Header --}}
            <header class="sticky top-0 z-30 bg-[#FFFFFF]/95 backdrop-blur border-b border-[#EAE0DA]">
                <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
                    <div class="flex items-center gap-3 min-w-0">
                        <a href="{{ $brandHref }}" class="flex items-center gap-2.5 lg:hidden">
                            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#C25E38] text-white">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z" />
                                </svg>
                            </span>
                            <span class="font-serif text-lg font-semibold text-[#2C2523]">Nosso Voto</span>
                        </a>

                        @if ($user)
                            <div class="hidden lg:flex items-center gap-3 min-w-0">
                                <span class="text-sm font-medium text-[#6E625F]">Conectado como</span>
                                <span class="text-sm font-semibold text-[#2C2523] truncate">{{ $user->name }}</span>
                                <span class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                                    {{ $user->roleLabel() }}
                                </span>
                            </div>
                        @else
                            <div class="hidden lg:flex items-center gap-2 text-sm text-[#6E625F]">
                                <span>Nosso Voto — Gestão de Casamentos</span>
                            </div>
                        @endif
                    </div>

                    <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                        @if ($user)
                            <div class="flex lg:hidden items-center gap-2">
                                <span class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                                    {{ $user->roleLabel() }}
                                </span>
                                @if (! $user->isAdmin())
                                    <a href="{{ route('account.data-deletion') }}"
                                       wire:navigate
                                       aria-label="Excluir meus dados"
                                       class="inline-flex items-center justify-center rounded-xl px-2.5 py-1.5 min-h-[44px] text-xs font-medium transition-colors {{ request()->routeIs('account.data-deletion') ? 'bg-[#F9EBE6] text-[#C25E38] font-semibold' : 'text-[#6E625F] hover:text-[#C25E38]' }}">
                                        Excluir dados
                                    </a>
                                @endif
                                <form method="POST" action="{{ route('logout') }}" x-data="{ standalone: Boolean(window.__nossoVotoStandalone) }">
                                    @csrf
                                    <input type="hidden" name="pwa_standalone" :value="standalone ? '1' : '0'" value="0">
                                    <button type="submit"
                                            class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] px-3 py-1.5 min-h-[38px] text-xs font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] cursor-pointer">
                                        Sair
                                    </button>
                                </form>
                            </div>
                            <span class="hidden lg:inline-block text-xs text-[#6E625F]">{{ $user->email }}</span>
                        @else
                            <a href="{{ route('login') }}"
                               class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                                Entrar
                            </a>
                            <a href="{{ route('register') }}"
                               class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-4 py-2 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors">
                                Criar Conta
                            </a>
                        @endif
                    </div>
                </div>
            </header>

            {{-- Main Content --}}
            <main class="flex-1 w-full max-w-6xl mx-auto px-4 py-6 sm:px-6 lg:px-8 pb-24 lg:pb-10">
                <x-toast :message="session('status')" :listen="true" />

                {{ $slot }}
            </main>
        </div>
    </div>

    {{-- Mobile-first Fixed Bottom Navigation --}}
    @if ($user)
        <nav class="fixed bottom-0 inset-x-0 z-40 lg:hidden bg-[#FFFFFF] border-t border-[#EAE0DA] shadow-[0_-4px_20px_rgba(44,37,35,0.06)]" aria-label="Navegação móvel">
            @php
                $mobileNavContainerClass = match (true) {
                    $user->isCouple() => 'flex items-center overflow-x-auto gap-0.5 px-1.5 py-1.5',
                    $user->isAdmin() => 'grid grid-cols-3 gap-1 px-2 py-1.5',
                    default => 'grid grid-cols-4 gap-1 px-2 py-1.5',
                };
            @endphp
            <div class="{{ $mobileNavContainerClass }}">
                <x-layouts.nav-items :user="$user" variant="mobile" />
            </div>
        </nav>
    @endif

    <livewire:ui.modal-host />
    @livewireScripts
</body>
</html>

