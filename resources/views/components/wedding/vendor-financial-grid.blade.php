@props([
    'vendor',
    'highlightOverEstimate' => false,
])

<div {{ $attributes->merge(['class' => 'grid grid-cols-2 sm:grid-cols-4 gap-3 rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-3.5']) }}>
    <div>
        <span class="block text-[11px] font-medium uppercase tracking-wider text-[#6E625F]">Teto Previsto</span>
        <span class="mt-0.5 block text-sm font-semibold tabular-nums text-[#2C2523]">
            R$ {{ number_format((float) $vendor->estimated_amount, 2, ',', '.') }}
        </span>
    </div>

    <div>
        <span class="block text-[11px] font-medium uppercase tracking-wider text-[#6E625F]">Valor Fechado</span>
        <span class="mt-0.5 block text-sm font-semibold tabular-nums {{ $highlightOverEstimate && $vendor->isOverEstimate() ? 'text-[#C25E38]' : 'text-[#2C2523]' }}">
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

