@props([
    'value' => '',
    'label' => 'Copiar',
    'copiedLabel' => 'Copiado!',
    'toastMessage' => 'Copiado para a área de transferência.',
    'variant' => 'secondary',
])

@php
    $variantClasses = match ($variant) {
        'primary' => 'bg-[#C25E38] text-white hover:bg-[#A84D2B]',
        'outline-terracotta' => 'border border-[#C25E38] bg-[#F9EBE6] text-[#C25E38] hover:bg-[#C25E38] hover:text-white',
        default => 'border border-[#EAE0DA] bg-[#FBF9F7] text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38]',
    };
@endphp

<button type="button"
        x-data="{
            copied: false,
            textToCopy: @js($value),
            toastMsg: @js($toastMessage),
            async copy() {
                let ok = false;
                if (typeof window.copyToClipboard === 'function') {
                    ok = await window.copyToClipboard(this.textToCopy, this.toastMsg);
                } else if (navigator.clipboard && window.isSecureContext) {
                    try {
                        await navigator.clipboard.writeText(this.textToCopy);
                        ok = true;
                        window.dispatchEvent(new CustomEvent('client-toast', { detail: { message: this.toastMsg } }));
                    } catch (e) {
                        ok = false;
                    }
                }
                if (ok) {
                    this.copied = true;
                    setTimeout(() => { this.copied = false; }, 2000);
                }
            }
        }"
        @click="copy()"
        {{ $attributes->class(['inline-flex items-center justify-center rounded-xl px-4 py-2.5 min-h-[44px] text-xs font-semibold transition-colors cursor-pointer shrink-0', $variantClasses]) }}>
    <span x-show="!copied">{{ $label }}</span>
    <span x-show="copied" x-cloak>{{ $copiedLabel }}</span>
</button>

