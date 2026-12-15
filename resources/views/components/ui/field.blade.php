@props([
    'id' => null,
    'label' => null,
    'error' => null,
    'hint' => null,
    'required' => false,
])

<div {{ $attributes->only('class') }}>
    @if (filled($label))
        <label{!! filled($id) ? ' for="'.e($id).'"' : '' !!} class="block text-sm font-medium text-[#2C2523] mb-1.5">
            {{ $label }}@if ($required)<span class="text-[#C25E38]"> *</span>@endif
        </label>
    @endif

    {{ $slot }}

    @if (filled($hint))
        <p class="mt-1 text-xs text-[#6E625F]">{{ $hint }}</p>
    @endif

    @if (filled($error))
        @error($error)
            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
        @enderror
    @endif
</div>

