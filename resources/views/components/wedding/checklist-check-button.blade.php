@props([
    'done' => false,
    'label' => '',
])

<button type="button"
        aria-label="{{ $label }}"
        {{ $attributes->class([
            'inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-xl border transition-colors cursor-pointer',
            $done
                ? 'border-[#5A8F7B] bg-[#5A8F7B] text-white'
                : 'border-[#EAE0DA] bg-[#FBF9F7] text-[#6E625F] hover:border-[#C25E38] hover:text-[#C25E38]',
        ]) }}>
    @if ($done)
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
        </svg>
    @else
        <span class="h-4 w-4 rounded-md border-2 border-current"></span>
    @endif
</button>

