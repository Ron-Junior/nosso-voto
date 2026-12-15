@props([
    'date' => null,
])

@php
    $parsedDate = $date instanceof \Carbon\CarbonInterface ? $date : ($date ? \Illuminate\Support\Carbon::parse($date) : null);
    $daysUntil = $parsedDate !== null ? (int) now()->startOfDay()->diffInDays($parsedDate->copy()->startOfDay(), false) : null;
    $label = match (true) {
        $daysUntil === null => 'Data a definir',
        $daysUntil > 1 => "Faltam {$daysUntil} dias",
        $daysUntil === 1 => 'Falta 1 dia',
        $daysUntil === 0 => 'É hoje!',
        default => 'Realizado há '.abs($daysUntil).' dias',
    };
@endphp

<span {{ $attributes->class(['inline-flex items-center rounded-lg bg-[#F9EBE6] px-2.5 py-1 text-xs font-semibold text-[#C25E38] tabular-nums']) }}>
    {{ $label }}
</span>

