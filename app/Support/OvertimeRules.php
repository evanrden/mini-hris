<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\Holiday;
use App\Services\HolidayCalendar;

/**
 * The overtime pay rules of UU 27/2026 in one place (docs/research/15):
 *  - a working day: 1st hour 1.5x, each next hour 2x, at most 4 h (Pasal 116(1)c, 116(2));
 *  - a weekly rest day or public holiday (Pasal 125):
 *      5-day week: hours 1-8 2x, 9th 3x, 10th-12th 4x;
 *      6-day week: hours 1-7 2x, 8th 3x, 9th-11th 4x;
 *      6-day week, holiday on the shortest working day: hours 1-5 2x, 6th 3x, 7th-9th 4x;
 *  - hourly wage = (basic + fixed allowance) / 173 (Pasal 116(3), 125(5)).
 *
 * Part of an hour is paid by the minute inside its band (nothing in the law allows rounding
 * down); a company may round UP (HRIS_OVERTIME_ROUND_UP).
 */
final class OvertimeRules
{
    public const WORKDAY = 'workday';

    public const REST_5 = 'rest_5';

    public const REST_6 = 'rest_6';

    public const SHORT_6 = 'short_6';

    /** @var array<string, list<array{int, float}>> bands of [minutes, multiplier] */
    public const TABLES = [
        self::WORKDAY => [[60, 1.5], [180, 2.0]],
        self::REST_5 => [[480, 2.0], [60, 3.0], [180, 4.0]],
        self::REST_6 => [[420, 2.0], [60, 3.0], [180, 4.0]],
        self::SHORT_6 => [[300, 2.0], [60, 3.0], [180, 4.0]],
    ];

    public const DAY_CAP_MINUTES = 240;     // weekday overtime, Pasal 116(1)c

    public const WEEK_CAP_MINUTES = 1080;   // 18 h a week

    public const MEAL_FROM_MINUTES = 240;   // food and drink >= 1,400 kcal, PP 35/2021 Pasal 29

    public const HOURS_PER_MONTH = 173;

    public static function sixDayWeek(): bool
    {
        return count(WorkTime::workDays()) >= 6;
    }

    /** The shortest working day of a 6-day week (ISO weekday, usually 6 = Saturday), if set. */
    public static function shortDay(): ?int
    {
        $day = (int) config('hris.short_day');

        return $day >= 1 && $day <= 7 ? $day : null;
    }

    /**
     * What kind of day $date is for overtime, and which pay table applies.
     *
     * @return array{kind: 'workday'|'rest_day'|'holiday', table: string, label: string, cuti_bersama: bool}
     */
    public static function day(string $date): array
    {
        if (WorkTime::isWorkingDay($date)) {
            return ['kind' => 'workday', 'table' => self::WORKDAY, 'label' => 'Working day', 'cuti_bersama' => false];
        }

        $calendar = app(HolidayCalendar::class);
        $holiday = $calendar->isDayOff($date) ? $calendar->find($date) : null;
        $iso = (int) date('N', (int) strtotime($date.' 12:00'));

        if ($holiday === null) {
            return ['kind' => 'rest_day', 'table' => self::sixDayWeek() ? self::REST_6 : self::REST_5, 'label' => 'Weekly day off', 'cuti_bersama' => false];
        }

        $table = self::REST_5;
        if (self::sixDayWeek()) {
            $onShortDay = $iso === self::shortDay() && in_array($iso, WorkTime::workDays(), true);
            $table = $onShortDay ? self::SHORT_6 : self::REST_6;
        }

        return ['kind' => 'holiday', 'table' => $table,
            'label' => (Holiday::TYPES[$holiday['type']] ?? 'Holiday').': '.$holiday['name'],
            'cuti_bersama' => $holiday['type'] === Holiday::CUTI_BERSAMA];
    }

    /** The most overtime minutes the table pays for (4 h on a working day). */
    public static function maxMinutes(string $table): int
    {
        return (int) array_sum(array_column(self::TABLES[$table], 0));
    }

    /**
     * $minutes split over the table's bands, e.g. 150 weekday minutes = 60 at 1.5x + 90 at 2x.
     * Minutes past the end of the table aren't priced (the checks refuse them).
     *
     * @return list<array{multiplier: float, minutes: int}>
     */
    public static function bands(int $minutes, string $table): array
    {
        $out = [];
        foreach (self::TABLES[$table] as [$size, $multiplier]) {
            if ($minutes <= 0) {
                break;
            }
            $part = min($minutes, $size);
            $out[] = ['multiplier' => $multiplier, 'minutes' => $part];
            $minutes -= $part;
        }

        return $out;
    }

    /** Hours times multiplier, e.g. 150 weekday minutes = 1 x 1.5 + 1.5 x 2 = 4.5. */
    public static function units(int $minutes, string $table): float
    {
        $units = 0.0;
        foreach (self::bands($minutes, $table) as $band) {
            $units += $band['minutes'] / 60 * $band['multiplier'];
        }

        return $units;
    }

    /** HRIS_OVERTIME_ROUND_UP=30 rounds 20 minutes up to 30. 0 = by the minute. Never down. */
    public static function round(int $minutes): int
    {
        $step = max(0, (int) config('hris.overtime_round_up'));

        return $step > 1 && $minutes > 0 ? (int) (ceil($minutes / $step) * $step) : $minutes;
    }

    /**
     * Upah sejam: (basic + fixed allowance) / 173, never below HRIS_MIN_WAGE / 173 when a
     * minimum wage is set (PP 35/2021 Pasal 33(3) does this for piece-rate pay).
     */
    public static function hourlyWage(Employee $employee): float
    {
        $monthly = (int) $employee->base_salary + (int) $employee->fixed_allowance;

        return max($monthly, max(0, (int) config('hris.min_wage'))) / self::HOURS_PER_MONTH;
    }

    /** Whole rupiah, rounded only at the end (rounding the hourly wage first overpays a little). */
    public static function amount(float $units, float $hourly): int
    {
        return (int) round($units * $hourly);
    }
}
