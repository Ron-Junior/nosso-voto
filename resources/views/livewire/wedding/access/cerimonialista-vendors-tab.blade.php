<div class="space-y-5"
     @keydown.escape.window="if ($wire.showVendorModal) { $wire.closeVendorModal(); }">
    <x-toast :message="$statusMessage" />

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
                    wire:click="openNewVendorModal"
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
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-3.5">
                                <div>
                                    <span class="block text-[11px] font-medium uppercase tracking-wider text-[#6E625F]">Teto Previsto</span>
                                    <span class="mt-0.5 block text-sm font-semibold tabular-nums text-[#2C2523]">
                                        R$ {{ number_format((float) $vendor->estimated_amount, 2, ',', '.') }}
                                    </span>
                                </div>

                                <div>
                                    <span class="block text-[11px] font-medium uppercase tracking-wider text-[#6E625F]">Valor Fechado</span>
                                    <span class="mt-0.5 block text-sm font-semibold tabular-nums text-[#2C2523]">
                                        R$ {{ number_format((float) $vendor->contracted_amount, 2, ',', '.') }}
                                    </span>
                                </div>

                                <div>
                                    <span class="block text-[11px] font-medium uppercase tracking-wider text-[#6E625F]">Valor Pago</span>
                                    <span class="mt-0.5 block text-sm font-semibold tabular-nums text-[#5A8F7B]">
                                        R$ {{ number_format((float) $vendor->paid_amount, 2, ',', '.') }}
                                    </span>
                                </div>

                                <div>
                                    <span class="block text-[11px] font-medium uppercase tracking-wider text-[#6E625F]">Falta Pagar</span>
                                    <span class="mt-0.5 block text-sm font-semibold tabular-nums text-[#2C2523]">
                                        R$ {{ number_format($vendor->remainingAmount(), 2, ',', '.') }}
                                    </span>
                                </div>
                            </div>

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
                                        wire:click="editVendor({{ $vendor->id }})"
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

    {{-- Collaborative Create/Edit Vendor Modal --}}
    @if ($showVendorModal)
        <div wire:click.self="closeVendorModal"
             class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-[#2C2523]/50 p-0 sm:p-4"
             role="dialog"
             aria-modal="true"
             aria-labelledby="cerimonial-vendor-modal-title">
            <div class="w-full sm:max-w-2xl max-h-[90vh] overflow-y-auto rounded-t-3xl sm:rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-xl space-y-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="cerimonial-vendor-modal-title"
                        class="font-serif text-xl font-semibold text-[#2C2523]">
                        {{ $editingVendorId !== null ? 'Editar Fornecedor do Casal' : 'Adicionar Fornecedor para o Casal' }}
                    </h2>
                    <button type="button"
                            wire:click="closeVendorModal"
                            aria-label="Fechar modal"
                            class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-[#EAE0DA] text-[#6E625F] hover:text-[#2C2523] cursor-pointer">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form wire:submit="saveVendor" class="space-y-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="collab_vendor_name" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Nome do Fornecedor ou Empresa
                            </label>
                            <input id="collab_vendor_name"
                                   type="text"
                                   wire:model="vendor_name"
                                   placeholder="Ex.: Som & Luz Eventos"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('vendor_name')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="collab_vendor_category" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Categoria
                            </label>
                            <select id="collab_vendor_category"
                                    wire:model="category"
                                    class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                @foreach ($categoryLabels as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('category')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="collab_vendor_status" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Status do Contrato
                            </label>
                            <select id="collab_vendor_status"
                                    wire:model="status"
                                    class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                @foreach ($statusLabels as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('status')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="collab_vendor_estimated_amount" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Teto Previsto (R$)
                            </label>
                            <input id="collab_vendor_estimated_amount"
                                   type="number"
                                   step="0.01"
                                   min="0"
                                   wire:model="estimated_amount"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('estimated_amount')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="collab_vendor_contracted_amount" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Valor Fechado (R$)
                            </label>
                            <input id="collab_vendor_contracted_amount"
                                   type="number"
                                   step="0.01"
                                   min="0"
                                   wire:model="contracted_amount"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('contracted_amount')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="collab_vendor_paid_amount" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Valor Já Pago (R$)
                            </label>
                            <input id="collab_vendor_paid_amount"
                                   type="number"
                                   step="0.01"
                                   min="0"
                                   wire:model="paid_amount"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('paid_amount')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="collab_vendor_contact_name" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Responsável / Contato (opcional)
                            </label>
                            <input id="collab_vendor_contact_name"
                                   type="text"
                                   wire:model="contact_name"
                                   placeholder="Ex.: Mariana"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('contact_name')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="collab_vendor_contact_phone" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Telefone / WhatsApp (opcional)
                            </label>
                            <input id="collab_vendor_contact_phone"
                                   type="text"
                                   wire:model="contact_phone"
                                   placeholder="(11) 99999-9999"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('contact_phone')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="collab_vendor_contact_email" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                E-mail (opcional)
                            </label>
                            <input id="collab_vendor_contact_email"
                                   type="email"
                                   wire:model="contact_email"
                                   placeholder="contato@fornecedor.com.br"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('contact_email')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div>
                        <label for="collab_vendor_notes" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                            Observações e Alinhamentos (opcional)
                        </label>
                        <textarea id="collab_vendor_notes"
                                  rows="3"
                                  wire:model="notes"
                                  placeholder="Horário de montagem, requisitos técnicos, briefing..."
                                  class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none"></textarea>
                        @error('notes')
                            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="pt-3 border-t border-[#EAE0DA] flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
                        <button type="button"
                                wire:click="closeVendorModal"
                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-5 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] cursor-pointer">
                            Cancelar
                        </button>
                        <button type="submit"
                                wire:loading.attr="disabled"
                                wire:target="saveVendor"
                                class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-6 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                            <span wire:loading.remove wire:target="saveVendor">
                                {{ $editingVendorId !== null ? 'Salvar Alterações' : 'Adicionar Fornecedor' }}
                            </span>
                            <span wire:loading wire:target="saveVendor">Salvando...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>

