@php
    $tabs = [
        [
            'route' => 'admin.settings',
            'match' => 'admin.settings',
            'label' => 'Configurações Globais',
        ],
        [
            'route' => 'admin.vendors.exemptions',
            'match' => 'admin.vendors.*',
            'label' => 'Fornecedores & Isenções',
        ],
    ];
@endphp

<nav aria-label="Navegação administrativa"
     class="flex flex-wrap gap-2 rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-2 shadow-sm">
    @foreach ($tabs as $tab)
        @php
            $isActive = request()->routeIs($tab['match']);
        @endphp
        <a href="{{ route($tab['route']) }}"
           wire:navigate
           class="flex-1 sm:flex-initial inline-flex items-center justify-center rounded-xl px-4 py-2.5 min-h-[44px] text-sm font-semibold transition-colors {{ $isActive ? 'bg-[#C25E38] text-white' : 'bg-[#FBF9F7] text-[#6E625F] hover:text-[#2C2523]' }}">
            {{ $tab['label'] }}
        </a>
    @endforeach
</nav>
