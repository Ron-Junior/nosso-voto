@props([
    'vendor',
])

@php
    $statusBadgeClasses = match ($vendor->status) {
        \App\Models\WeddingVendor::STATUS_PAID => 'bg-[#EBF3F0] text-[#5A8F7B]',
        \App\Models\WeddingVendor::STATUS_CONTRACTED => 'bg-[#F9EBE6] text-[#C25E38]',
        default => 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#6E625F]',
    };
@endphp

<article {{ $attributes->merge(['class' => 'rounded-2xl border '.($vendor->isOverEstimate() ? 'border-[#C25E38]/70 bg-[#FFFFFF]' : 'border-[#EAE0DA] bg-[#FFFFFF]').' p-5 space-y-4']) }}>
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div class="space-y-1.5">
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center rounded-lg bg-[#FBF9F7] border border-[#EAE0DA] px-2.5 py-1 text-xs font-medium text-[#2C2523]">
                    {{ $vendor->categoryLabel() }}
                </span>
                <span class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-semibold {{ $statusBadgeClasses }}">
                    {{ $vendor->statusLabel() }}
                </span>
                @if ($vendor->isCerimonialista())
                    <span class="inline-flex items-center rounded-lg bg-[#F9EBE6] px-2.5 py-1 text-xs font-semibold text-[#C25E38]">
                        Visão consolidada
                    </span>
                @endif
                @if ($vendor->vendor_profile_id === null)
                    <span class="inline-flex items-center rounded-lg bg-[#FBF9F7] px-2.5 py-1 text-xs text-[#6E625F]">
                        Cadastro manual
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

        @if ($vendor->isOverEstimate())
            <div data-vendor-over-estimate="{{ $vendor->id }}"
                 class="inline-flex items-center gap-1.5 rounded-xl border border-[#C25E38]/30 bg-[#F9EBE6] px-3 py-2 text-xs font-semibold text-[#C25E38] tabular-nums shrink-0">
                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9.303 3.376-.866 1.5c-.866 1.5-1.948 1.5-3.898 1.5H7.461c-1.95 0-3.032 0-3.898-1.5l-.866-1.5c-.866-1.5.217-3.374 1.948-3.374h14.71c1.73 0 2.813 1.874 1.948 3.374Z" />
                </svg>
                <span>Acima do teto previsto (+R$ {{ number_format($vendor->overEstimateAmount(), 2, ',', '.') }})</span>
            </div>
        @endif
    </div>

    <x-wedding.vendor-financial-grid :vendor="$vendor" :highlight-over-estimate="true" />

    @if (filled($vendor->notes))
        <p class="text-sm text-[#6E625F] leading-relaxed">
            {{ $vendor->notes }}
        </p>
    @endif

    {{-- Invite Link & Actions --}}
    <div class="pt-3 border-t border-[#EAE0DA] flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
        <div class="flex flex-col sm:flex-row sm:items-center gap-2 min-w-0 flex-1">
            <span class="text-xs font-medium text-[#6E625F] shrink-0">Link de convite:</span>
            <code class="rounded-lg border border-[#EAE0DA] bg-[#FBF9F7] px-2.5 py-1.5 text-xs font-mono text-[#2C2523] truncate select-all">
                {{ $vendor->inviteUrl() }}
            </code>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <x-ui.copy-button
                :value="$vendor->inviteUrl()"
                label="Copiar Link de Acesso"
                :toast-message="'Link de acesso de '.$vendor->vendor_name.' copiado para a área de transferência.'"
                variant="outline-terracotta" />

            <button type="button"
                    wire:click="regenerateVendorInviteToken({{ $vendor->id }})"
                    wire:loading.attr="disabled"
                    wire:target="regenerateVendorInviteToken({{ $vendor->id }})"
                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-medium text-[#6E625F] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                Novo Link
            </button>

            <button type="button"
                    @click="$dispatch('open-modal', { modal: 'wedding.vendor-form', title: 'Editar Fornecedor', maxWidth: '2xl', params: { vendorId: {{ $vendor->id }} } })"
                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                Editar
            </button>

            <button type="button"
                    wire:click="deleteVendor({{ $vendor->id }})"
                    wire:confirm="Tem certeza que deseja remover este fornecedor do orçamento?"
                    wire:loading.attr="disabled"
                    wire:target="deleteVendor({{ $vendor->id }})"
                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-medium text-red-700 hover:bg-red-50 hover:border-red-300 transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                Excluir
            </button>
        </div>
    </div>
</article>

