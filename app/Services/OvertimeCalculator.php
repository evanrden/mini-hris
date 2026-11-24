<?php

namespace App\Services;

use App\Models\OvertimeRequest;
use App\Support\OvertimeRules;
use App\Support\WorkTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What an overtime request pays: the smaller of the approved time and the overtime actually
 * clocked (docs/research/15 §4), minus the break, priced with the table for that day.
 *
 * Actual overtime on a working day = time clocked after the office end (for an evening
 * request) or before the office start (for a morning request); on a day off, all clocked time.
 * No attendance or no clock out = nothing paid yet. Unapproved time is never paid.
 *
 * Works on a batch of requests with one attendance query, so a month's report stays light.
 */
class OvertimeCalculator
{
    /**
     * @param  Collection<int, OvertimeRequest>  $requests  with the employee loaded
     * @return array<int, array{day: array{kind: string, table: string, label: string, cuti_bersama: bool}, planned: int,
     *     actual: ?int, paid: int, bands: list<array{multiplier: float, minutes: int}>, units: float, hourly: float,
     *     amount: int, notes: list<string>}>
     */
    public function forRequests(Collection $requests): array
    {
        if ($requests->isEmpty()) {
            return [];
        }

        $attendance = DB::table('attendances')
            ->whereIn('employee_id', $requests->pluck('employee_id')->unique()->all())
            ->whereIn('date', $requests->map(fn (OvertimeRequest $r) => $r->date->toDateString())->unique()->all())
            ->get(['employee_id', 'date', 'clock_in', 'clock_out'])
            ->keyBy(fn (object $a) => $a->employee_id.'|'.substr((string) $a->date, 0, 10));

        $days = [];
        $out = [];
        foreach ($requests as $r) {
            $date = $r->date->toDateString();
            $day = $days[$date] ??= OvertimeRules::day($date);
            $a = $attendance[$r->employee_id.'|'.$date] ?? null;
            $notes = [];

            $actual = null;
            if ($a === null) {
                $notes[] = 'No attendance that day';
            } elseif ($a->clock_out === null) {
                $notes[] = 'No clock out';
            } else {
                $actual = max(0, $this->clocked($day['kind'], $date, $r->start_time, (string) $a->clock_in, (string) $a->clock_out) - $r->break_minutes);
            }

            $paid = $r->isApproved() && $actual !== null ? min($r->planned_minutes, $actual) : 0;
            // Rounding up never pays more than was approved, nor more than the day's table allows.
            $paid = min(OvertimeRules::round($paid), $r->planned_minutes, OvertimeRules::maxMinutes($day['table']));
            $units = OvertimeRules::units($paid, $day['table']);
            $hourly = OvertimeRules::hourlyWage($r->employee);

            $out[$r->id] = [
                'day' => $day,
                'planned' => $r->planned_minutes,
                'actual' => $actual,
                'paid' => $paid,
                'bands' => OvertimeRules::bands($paid, $day['table']),
                'units' => $units,
                'hourly' => $hourly,
                'amount' => OvertimeRules::amount($units, $hourly),
                'notes' => $notes,
            ];
        }

        return $out;
    }

    /**
     * Overtime minutes clocked: on a working day only the part outside office hours on the side
     * of the request (an evening request counts from the office end); on a day off, all of it.
     */
    private function clocked(string $kind, string $date, string $requestStart, string $clockIn, string $clockOut): int
    {
        $in = (int) strtotime(substr($clockIn, 0, 16));
        $out = (int) strtotime(substr($clockOut, 0, 16));

        if ($kind === 'workday') {
            $officeStart = (int) strtotime($date.' '.WorkTime::startTime());
            $officeEnd = (int) strtotime($date.' '.WorkTime::endTime());
            if ($requestStart >= WorkTime::endTime()) {
                $in = max($in, $officeEnd);
            } else {
                $out = min($out, $officeStart);
            }
        }

        return max(0, intdiv($out - $in, 60));
    }
}
