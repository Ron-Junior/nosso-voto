@props([
    'id' => null,
    'label' => null,
    'options' => [],
    'placeholder' => null,
    'error' => null,
    'hint' => null,
    'required' => false,
    'bg' => 'bg-[#FBF9F7]',
])

@php
    $wireModel = $attributes->wire('model')->value();
    $errorKey = $error ?? $wireModel ?? $id;
    $selectId = $id ?? $wireModel;
@endphp

<div>
    @if (filled($label))
        <label{!! filled($selectId) ? ' for="'.e($selectId).'"' : '' !!} class="block text-sm font-medium text-[#2C2523] mb-1.5">
            {{ $label }}@if ($required)<span class="text-[#C25E38]"> *</span>@endif
        </label>
    @endif

    <select{!! filled($selectId) ? ' id="'.e($selectId).'"' : '' !!}
            {{ $attributes->class([
                'w-full rounded-xl border border-[#EAE0DA] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none',
                $bg,
            ]) }}>
        @if (filled($placeholder))
            <option value="">{{ $placeholder }}</option>
        @endif

        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}">{{ $optionLabel }}</option>
        @endforeach

        {{ $slot }}
    </select>

    @if (filled($hint))
        <p class="mt-1 text-xs text-[#6E625F]">{{ $hint }}</p>
    @endif

    @if (filled($errorKey))
        @error($errorKey)
            <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
        @enderror
    @endif
</div>

