<?php

namespace App\Support;

use App\Models\Holiday;
use App\Services\HolidayCalendar;
use Carbon\CarbonInterface;
use InvalidArgumentException;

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
    /** @var array<string, list<int>> parsed HRIS_WORK_DAYS, per raw value (the export asks per row) */
    private static array $workDays = [];

    /**
     * ISO weekday numbers that are working days (1 = Monday ... 7 = Sunday). HRIS_WORK_DAYS is a
     * list like "1,2,3,4,5" or a range like "1-6"; anything else in it is ignored.
     *
     * @return list<int>
     */
    public static function workDays(): array
    {
        $raw = (string) config('hris.work_days', '1,2,3,4,5');

        return self::$workDays[$raw] ??= self::parseWorkDays($raw);
    }

    /** @return list<int> */
    private static function parseWorkDays(string $raw): array
    {
        $days = [];
        foreach (explode(',', $raw) as $part) {
            if (preg_match('/^\s*([1-7])\s*-\s*([1-7])\s*$/', $part, $m)) {
                $days = [...$days, ...range((int) $m[1], (int) $m[2])];
            } elseif (preg_match('/^\s*([1-7])\s*$/', $part, $m)) {
                $days[] = (int) $m[1];
            }
        }
        $days = array_values(array_unique($days));
        sort($days);

        return $days ?: [1, 2, 3, 4, 5];
    }

    /**
     * A working day: in the weekly pattern (HRIS_WORK_DAYS) and not a holiday (national holiday,
     * cuti bersama unless HRIS_CUTI_BERSAMA_OFF=false, or a company holiday). Nobody is absent
     * or late on any other day.
     */
    public static function isWorkingDay(CarbonInterface|string $day): bool
    {
        $timestamp = $day instanceof CarbonInterface ? $day->getTimestamp() : (int) strtotime((string) $day);

        return in_array((int) date('N', $timestamp), self::workDays(), true)
            && ! app(HolidayCalendar::class)->isDayOff(date('Y-m-d', $timestamp));
    }

    /** Why nobody is expected to work, e.g. "National holiday: Proklamasi Kemerdekaan"; null on a working day. */
    public static function dayOffReason(CarbonInterface|string $day): ?string
    {
        $timestamp = $day instanceof CarbonInterface ? $day->getTimestamp() : (int) strtotime((string) $day);
        $date = date('Y-m-d', $timestamp);
        $calendar = app(HolidayCalendar::class);

        $holiday = $calendar->find($date);
        if ($holiday !== null && $calendar->isDayOff($date)) {
            return (Holiday::TYPES[$holiday['type']] ?? 'Holiday').': '.$holiday['name'];
        }

        return in_array((int) date('N', $timestamp), self::workDays(), true) ? null : 'Weekly day off';
    }

    /**
     * The office start time from HRIS_WORK_START as "HH:MM". A value that isn't a time stops
     * with a clear message: silently treating it as "nobody is ever late" would be worse.
     */
    public static function startTime(): string
    {
        $raw = trim((string) config('hris.work_start'));
        if (! preg_match('/^(\d{1,2})[:.](\d{2})(?:[:.]\d{2})?$/', $raw, $m) || (int) $m[1] > 23 || (int) $m[2] > 59) {
            throw new InvalidArgumentException("HRIS_WORK_START must be a time like 08:00, not \"{$raw}\".");
        }

        return sprintf('%02d:%02d', $m[1], $m[2]);
    }

    /**
     * Minutes late, counted from the start time (not from the tolerance). 0 when on time, and
     * always 0 on a day off (overtime on a Sunday is not "late").
     * Compared per minute, so 08:00:30 still counts as 08:00: fingerprint machines and
     * payroll work in whole minutes.
     *
     * @param  string  $date  Y-m-d work date
     * @param  string  $clockIn  Y-m-d H:i:s
     */
    public static function lateMinutes(string $date, string $clockIn): int
    {
        if (! self::isWorkingDay($date)) {
            return 0;
        }

        $start = strtotime($date.' '.self::startTime());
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
