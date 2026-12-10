<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class CalendarMonthBuilder
{
    public const WEEKDAY_SHORT_LABELS = [
        'Dom',
        'Seg',
        'Ter',
        'Qua',
        'Qui',
        'Sex',
        'Sáb',
    ];

    public const MONTH_NAMES = [
        1 => 'Janeiro',
        2 => 'Fevereiro',
        3 => 'Março',
        4 => 'Abril',
        5 => 'Maio',
        6 => 'Junho',
        7 => 'Julho',
        8 => 'Agosto',
        9 => 'Setembro',
        10 => 'Outubro',
        11 => 'Novembro',
        12 => 'Dezembro',
    ];

    /**
     * Build a stateless Brazilian Sunday-to-Saturday monthly calendar grid.
     *
     * @return array{
     *     year: int,
     *     month: int,
     *     monthKey: string,
     *     monthName: string,
     *     monthLabel: string,
     *     prevMonthKey: string,
     *     prevYear: int,
     *     prevMonth: int,
     *     nextMonthKey: string,
     *     nextYear: int,
     *     nextMonth: int,
     *     rangeStart: string,
     *     rangeEnd: string,
     *     monthStart: string,
     *     monthEnd: string,
     *     weekdays: list<string>,
     *     days: list<array{
     *         date: string,
     *         day: int,
     *         formatted: string,
     *         isCurrentMonth: bool,
     *         isToday: bool,
     *         isSelected: bool,
     *         isWeekend: bool,
     *     }>,
     *     weeks: list<list<array{
     *         date: string,
     *         day: int,
     *         formatted: string,
     *         isCurrentMonth: bool,
     *         isToday: bool,
     *         isSelected: bool,
     *         isWeekend: bool,
     *     }>>,
     * }
     */
    public static function build(
        int $year,
        int $month,
        ?string $selectedDate = null,
        ?CarbonImmutable $today = null,
    ): array {
        $safeYear = max(1970, min(2100, $year));
        $safeMonth = max(1, min(12, $month));
        $referenceToday = ($today ?? CarbonImmutable::now())->startOfDay();
        $todayString = $referenceToday->toDateString();

        $monthStart = CarbonImmutable::create($safeYear, $safeMonth, 1)->startOfDay();
        $monthEnd = $monthStart->endOfMonth()->startOfDay();

        $gridStart = $monthStart->startOfWeek(CarbonImmutable::SUNDAY);
        $gridEnd = $monthEnd->endOfWeek(CarbonImmutable::SATURDAY)->startOfDay();

        $prevMonth = $monthStart->subMonth();
        $nextMonth = $monthStart->addMonth();

        $days = [];
        $cursor = $gridStart;

        while ($cursor->lessThanOrEqualTo($gridEnd)) {
            $dateString = $cursor->toDateString();

            $days[] = [
                'date' => $dateString,
                'day' => (int) $cursor->day,
                'formatted' => $cursor->format('d/m/Y'),
                'isCurrentMonth' => (int) $cursor->month === $safeMonth && (int) $cursor->year === $safeYear,
                'isToday' => $dateString === $todayString,
                'isSelected' => $selectedDate !== null && $dateString === $selectedDate,
                'isWeekend' => $cursor->isWeekend(),
            ];

            $cursor = $cursor->addDay();
        }

        $monthName = self::MONTH_NAMES[$safeMonth] ?? $monthStart->format('m');

        return [
            'year' => $safeYear,
            'month' => $safeMonth,
            'monthKey' => $monthStart->format('Y-m'),
            'monthName' => $monthName,
            'monthLabel' => "{$monthName} de {$safeYear}",
            'prevMonthKey' => $prevMonth->format('Y-m'),
            'prevYear' => (int) $prevMonth->year,
            'prevMonth' => (int) $prevMonth->month,
            'nextMonthKey' => $nextMonth->format('Y-m'),
            'nextYear' => (int) $nextMonth->year,
            'nextMonth' => (int) $nextMonth->month,
            'rangeStart' => $gridStart->toDateString(),
            'rangeEnd' => $gridEnd->toDateString(),
            'monthStart' => $monthStart->toDateString(),
            'monthEnd' => $monthEnd->toDateString(),
            'weekdays' => self::WEEKDAY_SHORT_LABELS,
            'days' => $days,
            'weeks' => array_chunk($days, 7),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function monthOptions(): array
    {
        return self::MONTH_NAMES;
    }

    /**
     * @return list<int>
     */
    public static function yearOptions(int $centerYear, int $spanBefore = 3, int $spanAfter = 5): array
    {
        $start = max(1970, $centerYear - max(0, $spanBefore));
        $end = min(2100, $centerYear + max(0, $spanAfter));

        return range($start, $end);
    }

    public static function formatBrazilianDate(?string $date): ?string
    {
        if (blank($date)) {
            return null;
        }

        return CarbonImmutable::parse($date)->format('d/m/Y');
    }
}
