@props([
    'item',
    'decrement' => 'decrementQuantity',
    'increment' => 'incrementQuantity',
])

<div class="inline-flex items-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-0.5">
    <button type="button"
            wire:click="{{ $decrement }}({{ $item->id }})"
            aria-label="Diminuir quantidade de {{ $item->title }}"
            class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg text-sm font-bold text-[#2C2523] hover:bg-[#FFFFFF] cursor-pointer">
        -
    </button>
    <span class="px-2.5 text-xs font-semibold tabular-nums text-[#2C2523]">
        {{ $item->quantity_acquired }} / {{ $item->quantity_needed }}
    </span>
    <button type="button"
            wire:click="{{ $increment }}({{ $item->id }})"
            aria-label="Aumentar quantidade de {{ $item->title }}"
            class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg text-sm font-bold text-[#2C2523] hover:bg-[#FFFFFF] cursor-pointer">
        +
    </button>
</div>

