<div class="space-y-5">

    @php
        $accessVendor = $this->accessVendor;
        $vendors = $this->vendors;
    @endphp

    {{-- Consolidated Vendor List & Collaborative Actions --}}
    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                    Fornecedores do Casamento
                </h2>
                <p class="text-sm text-[#6E625F]">
                    Acompanhe contatos, status e alinhamentos operacionais de toda a equipe contratada pelo casal.
                </p>
            </div>

            <button type="button"
                    @click="$dispatch('open-modal', { modal: 'wedding.vendor-form', title: 'Adicionar Fornecedor para o Casal', maxWidth: '2xl', params: { inviteToken: @js($token) } })"
                    class="inline-flex items-center justify-center rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer shrink-0">
                + Adicionar Fornecedor para o Casal
            </button>
        </div>

        {{-- Search & Filters --}}
        <div class="grid gap-3 sm:grid-cols-3">
            <div>
                <label for="cerimonial_vendor_search" class="sr-only">Buscar fornecedor</label>
                <input id="cerimonial_vendor_search"
                       type="search"
                       wire:model.live.debounce.350ms="search"
                       placeholder="Buscar por nome, contato ou nota..."
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
            </div>

            <div>
                <label for="cerimonial_category_filter" class="sr-only">Filtrar por categoria</label>
                <select id="cerimonial_category_filter"
                        wire:model.live="categoryFilter"
                        class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                    <option value="all">Todas as categorias</option>
                    @foreach ($categoryLabels as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="cerimonial_status_filter" class="sr-only">Filtrar por status</label>
                <select id="cerimonial_status_filter"
                        wire:model.live="statusFilter"
                        class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                    <option value="all">Todos os status</option>
                    @foreach ($statusLabels as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div wire:loading.class="opacity-60 transition-opacity" wire:target="search,categoryFilter,statusFilter">
            @if ($vendors->isEmpty())
                <div class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-8 text-center space-y-3">
                    <p class="font-serif text-lg font-semibold text-[#2C2523]">
                        Nenhum fornecedor encontrado para este filtro
                    </p>
                    <p class="text-sm text-[#6E625F] max-w-md mx-auto">
                        Limpe a busca, escolha outro status/categoria ou cadastre um novo fornecedor para ajudar os noivos.
                    </p>
                </div>
            @else
                <div class="space-y-4">
                    @foreach ($vendors as $vendor)
                        @php
                            $statusBadgeClasses = match ($vendor->status) {
                                \App\Models\WeddingVendor::STATUS_PAID => 'bg-[#EBF3F0] text-[#5A8F7B]',
                                \App\Models\WeddingVendor::STATUS_CONTRACTED => 'bg-[#F9EBE6] text-[#C25E38]',
                                default => 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#6E625F]',
                            };
                            $whatsappUrl = $vendor->whatsappUrl();
                            $phoneHref = $vendor->phoneHref();
                        @endphp

                        <article wire:key="cerimonial-vendor-{{ $vendor->id }}"
                                 class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 space-y-4">
                            <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-3">
                                <div class="space-y-1.5">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="inline-flex items-center rounded-lg bg-[#FBF9F7] border border-[#EAE0DA] px-2.5 py-1 text-xs font-medium text-[#2C2523]">
                                            {{ $vendor->categoryLabel() }}
                                        </span>
                                        <span class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-semibold {{ $statusBadgeClasses }}">
                                            {{ $vendor->statusLabel() }}
                                        </span>
                                        @if ($vendor->id === $accessVendor->id)
                                            <span class="inline-flex items-center rounded-lg bg-[#F9EBE6] px-2.5 py-1 text-xs font-semibold text-[#C25E38]">
                                                Você
                                            </span>
                                        @endif
                                    </div>

                                    <h3 class="font-serif text-lg font-semibold text-[#2C2523]">
                                        {{ $vendor->vendor_name }}
                                    </h3>

                                    @if (filled($vendor->contact_name) || filled($vendor->contact_phone) || filled($vendor->contact_email))
                                        <p class="text-xs text-[#6E625F] flex flex-wrap items-center gap-x-3 gap-y-1">
                                            @if (filled($vendor->contact_name))
                                                <span>Contato: <strong class="font-medium text-[#2C2523]">{{ $vendor->contact_name }}</strong></span>
                                            @endif
                                            @if (filled($vendor->contact_phone))
                                                <span>{{ $vendor->contact_phone }}</span>
                                            @endif
                                            @if (filled($vendor->contact_email))
                                                <span>{{ $vendor->contact_email }}</span>
                                            @endif
                                        </p>
                                    @endif
                                </div>

                                @if ($whatsappUrl !== null || $phoneHref !== null)
                                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                                        @if ($whatsappUrl !== null)
                                            <a href="{{ $whatsappUrl }}"
                                               target="_blank"
                                               rel="noopener noreferrer"
                                               class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#EBF3F0] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#5A8F7B] hover:bg-[#5A8F7B] hover:text-white transition-colors">
                                                WhatsApp
                                            </a>
                                        @endif

                                        @if ($phoneHref !== null)
                                            <a href="{{ $phoneHref }}"
                                               class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                                                Ligar
                                            </a>
                                        @endif
                                    </div>
                                @endif
                            </div>

                            {{-- Contract Values --}}
                            <x-wedding.vendor-financial-grid :vendor="$vendor" />

                            @if (filled($vendor->notes))
                                <p class="text-sm text-[#6E625F] leading-relaxed">
                                    {{ $vendor->notes }}
                                </p>
                            @endif

                            {{-- Quick Status Actions & Edit --}}
                            <div class="pt-3 border-t border-[#EAE0DA] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-xs font-medium text-[#6E625F] mr-1">Atualizar status:</span>
                                    @foreach ($statusLabels as $statusKey => $statusLabel)
                                        <button type="button"
                                                wire:click="updateVendorStatus({{ $vendor->id }}, '{{ $statusKey }}')"
                                                wire:loading.attr="disabled"
                                                wire:target="updateVendorStatus"
                                                class="inline-flex items-center justify-center rounded-xl px-3 py-2 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait {{ $vendor->status === $statusKey ? 'bg-[#C25E38] text-white' : 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F] hover:border-[#C25E38] hover:text-[#C25E38]' }}">
                                            {{ $statusLabel }}
                                        </button>
                                    @endforeach
                                </div>

                                <button type="button"
                                        @click="$dispatch('open-modal', { modal: 'wedding.vendor-form', title: 'Editar Fornecedor do Casal', maxWidth: '2xl', params: { vendorId: {{ $vendor->id }}, inviteToken: @js($token) } })"
                                        class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer shrink-0">
                                    Editar Fornecedor
                                </button>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
</div>

