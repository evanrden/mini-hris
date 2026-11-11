<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * The working-time rules in one place: which days are working days, who is late and by how
 * much, and hours worked. Used by the attendance model, the stats, the export and (later) the
 * monthly recap, so they can never disagree.
 *
 * Plain integer timestamps instead of Carbon objects: the export runs these rules for tens of
 * thousands of rows, and Carbon's diff functions are slow at that scale.
 */
final class WorkTime
{
    /**
     * ISO weekday numbers that are working days (1 = Monday ... 7 = Sunday).
     *
     * @return list<int>
     */
    public static function workDays(): array
    {
        $days = array_map('intval', array_filter(explode(',', (string) config('hris.work_days', '1,2,3,4,5'))));

        return array_values(array_intersect($days, [1, 2, 3, 4, 5, 6, 7])) ?: [1, 2, 3, 4, 5];
    }

    /** Working day by the weekly pattern. Public holidays come with the holiday calendar. */
    public static function isWorkingDay(CarbonInterface|string $day): bool
    {
        $timestamp = $day instanceof CarbonInterface ? $day->getTimestamp() : (int) strtotime((string) $day);

        return in_array((int) date('N', $timestamp), self::workDays(), true);
    }

    /**
     * Minutes late, counted from the start time (not from the tolerance). 0 when on time.
     * Compared per minute, so 08:00:30 still counts as 08:00: fingerprint machines and
     * payroll work in whole minutes.
     *
     * @param  string  $date  Y-m-d work date
     * @param  string  $clockIn  Y-m-d H:i:s
     */
    public static function lateMinutes(string $date, string $clockIn): int
    {
        $start = strtotime($date.' '.config('hris.work_start'));
        $in = strtotime(substr($clockIn, 0, 16));   // drop the seconds
        if ($start === false || $in === false) {
            return 0;
        }

        $minutes = intdiv($in - $start, 60);

        return $minutes > (int) config('hris.late_tolerance_minutes') ? $minutes : 0;
    }

    /** Hours between clock in and clock out, 1 decimal. Null without a clock out. */
    public static function hoursWorked(string $clockIn, ?string $clockOut): ?float
    {
        if ($clockOut === null || $clockOut === '') {
            return null;
        }

        $in = strtotime(substr($clockIn, 0, 16));
        $out = strtotime(substr($clockOut, 0, 16));

        return $in === false || $out === false ? null : round(intdiv($out - $in, 60) / 60, 1);
    }

    /** "2026-11-09 07:45:12" for a Carbon value, unchanged for a string. */
    public static function stamp(CarbonInterface|string $value): string
    {
        return $value instanceof CarbonInterface ? $value->format('Y-m-d H:i:s') : $value;
    }
}
