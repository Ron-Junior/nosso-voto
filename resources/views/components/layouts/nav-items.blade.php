@props([
    'user',
    'variant' => 'sidebar',
])

@php
    $isMobile = $variant === 'mobile';
    $items = [];

    if ($user->isAdmin()) {
        $items = $isMobile
            ? [
                ['route' => 'admin.settings', 'match' => 'admin.settings', 'label' => 'Configurações', 'icon' => 'settings', 'navigate' => true],
                ['route' => 'admin.vendors.exemptions', 'match' => 'admin.vendors.*', 'label' => 'Fornecedores', 'icon' => 'shield-check', 'navigate' => true],
                ['route' => 'showcase.index', 'match' => 'showcase.*', 'label' => 'Vitrine', 'icon' => 'showcase', 'navigate' => true],
            ]
            : [
                ['route' => 'admin.settings', 'match' => 'admin.settings', 'label' => 'Configurações Globais', 'icon' => 'settings', 'navigate' => true],
                ['route' => 'admin.vendors.exemptions', 'match' => 'admin.vendors.*', 'label' => 'Fornecedores & Isenções', 'icon' => 'shield-check', 'navigate' => true],
                ['route' => 'showcase.index', 'match' => 'showcase.*', 'label' => 'Vitrine Regional', 'icon' => 'showcase', 'navigate' => true],
            ];
    } elseif ($isMobile && $user->isCouple()) {
        $items = [
            ['route' => 'checklist.index', 'match' => 'checklist.*', 'label' => 'Checklist', 'icon' => 'checklist', 'navigate' => true],
            ['route' => 'calendar.index', 'match' => 'calendar.*', 'label' => 'Calendário', 'icon' => 'calendar', 'navigate' => true],
            ['route' => 'dashboard', 'match' => 'dashboard', 'label' => 'Painel', 'icon' => 'dashboard', 'navigate' => true],
            ['route' => 'gifts.index', 'match' => 'gifts.*', 'label' => 'Presentes', 'icon' => 'gifts', 'navigate' => true],
            ['route' => 'inspirations.index', 'match' => 'inspirations.*', 'label' => 'Inspirações', 'icon' => 'sparkles', 'navigate' => true],
            ['route' => 'showcase.index', 'match' => 'showcase.*', 'label' => 'Vitrine', 'icon' => 'showcase', 'navigate' => true],
        ];
    } elseif ($isMobile) {
        $items[] = ['route' => 'home', 'match' => 'home', 'label' => 'Início', 'icon' => 'home', 'navigate' => false];
        $items[] = ['route' => 'showcase.index', 'match' => 'showcase.*', 'label' => 'Vitrine', 'icon' => 'showcase', 'navigate' => true];

        if ($user->isVendor()) {
            $items[] = ['route' => 'vendor.dashboard', 'match' => 'vendor.dashboard', 'label' => 'Fornecedor', 'icon' => 'briefcase', 'navigate' => true];
            $items[] = ['route' => 'vendor.schedule', 'match' => 'vendor.schedule', 'label' => 'Agenda', 'icon' => 'calendar', 'navigate' => true];
        }
    } else {
        $items[] = ['route' => 'home', 'match' => 'home', 'label' => 'Início', 'icon' => 'home', 'navigate' => false];
        $items[] = ['route' => 'showcase.index', 'match' => 'showcase.*', 'label' => 'Vitrine Regional', 'icon' => 'showcase', 'navigate' => true];

        if ($user->isCouple()) {
            $items[] = ['route' => 'dashboard', 'match' => 'dashboard', 'label' => 'Painel dos Noivos', 'icon' => 'dashboard', 'navigate' => true];
            $items[] = ['route' => 'checklist.index', 'match' => 'checklist.*', 'label' => 'Checklist do Grande Dia', 'icon' => 'checklist', 'navigate' => true];
            $items[] = ['route' => 'calendar.index', 'match' => 'calendar.*', 'label' => 'Calendário', 'icon' => 'calendar', 'navigate' => true];
            $items[] = ['route' => 'gifts.index', 'match' => 'gifts.*', 'label' => 'Lista de Presentes & Pix', 'icon' => 'gifts', 'navigate' => true];
            $items[] = ['route' => 'inspirations.index', 'match' => 'inspirations.*', 'label' => 'Inspirações Pinterest', 'icon' => 'sparkles', 'navigate' => true];
        }

        if ($user->isVendor()) {
            $items[] = ['route' => 'vendor.dashboard', 'match' => 'vendor.dashboard', 'label' => 'Área do Fornecedor', 'icon' => 'briefcase', 'navigate' => true];
            $items[] = ['route' => 'vendor.schedule', 'match' => 'vendor.schedule', 'label' => 'Agenda de Noivos', 'icon' => 'calendar', 'navigate' => true];
        }
    }

    $mobileCoupleItemExtra = $user->isCouple() ? 'flex-1 min-w-[56px] text-[10px]' : 'text-[11px]';
@endphp

@foreach ($items as $item)
    @php
        $isActive = request()->routeIs($item['match']);
        $linkClasses = $isMobile
            ? 'flex flex-col items-center justify-center gap-0.5 rounded-xl min-h-[48px] px-2 py-1 font-medium '
                .($user->isCouple() ? $mobileCoupleItemExtra : 'text-[11px]')
                .' '.($isActive ? 'bg-[#F9EBE6] text-[#C25E38] font-semibold' : 'text-[#6E625F]')
            : 'flex items-center gap-3 rounded-xl px-3.5 py-2.5 min-h-[44px] text-sm font-medium transition-colors '
                .($isActive ? 'bg-[#F9EBE6] text-[#C25E38] font-semibold' : 'text-[#6E625F] hover:bg-[#FBF9F7] hover:text-[#2C2523]');
    @endphp

    <a href="{{ route($item['route']) }}"
       @if ($item['navigate']) wire:navigate @endif
       class="{{ $linkClasses }}">
        @switch($item['icon'])
            @case('home')
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
                </svg>
                @break
            @case('showcase')
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 21v-7.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 0 0 3.75-.615A2.993 2.993 0 0 0 9.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 0 0 2.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 0 0 3.75.614" />
                </svg>
                @break
            @case('dashboard')
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6Z" />
                </svg>
                @break
            @case('checklist')
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
                @break
            @case('calendar')
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                </svg>
                @break
            @case('gifts')
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 11.25v8.25a1.5 1.5 0 0 1-1.5 1.5H5.25a1.5 1.5 0 0 1-1.5-1.5v-8.25M12 4.875A2.625 2.625 0 1 0 9.375 7.5H12m0-2.625V7.5m0-2.625A2.625 2.625 0 1 1 14.625 7.5H12m0 0V21" />
                </svg>
                @break
            @case('sparkles')
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.09Z" />
                </svg>
                @break
            @case('briefcase')
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 14.15v4.25c0 1.094-.787 2.036-1.872 2.18-2.087.277-4.216.42-6.378.42s-4.291-.143-6.378-.42c-1.085-.144-1.872-1.086-1.872-2.18v-4.25m16.5 0V8.706c0-1.081-.768-2.015-1.837-2.175a48.114 48.114 0 0 0-3.413-.387" />
                </svg>
                @break
            @case('settings')
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75" />
                </svg>
                @break
            @case('shield-check')
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z" />
                </svg>
                @break
        @endswitch
        <span>{{ $item['label'] }}</span>
    </a>
@endforeach

