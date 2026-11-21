<?php

namespace App\Services;

use App\Models\Employee;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Monthly attendance recap per employee (rekap absensi), the summary payroll reads.
 *
 * Daily codes, as in Indonesian recap sheets (docs/research/05 §5):
 *   H = present, T = present but late (terlambat), A = absent (alpa),
 *   C = leave (cuti), S = sick (sakit), I = permission (izin), all from approved leave requests,
 *   L = worked on a day off or holiday, - = day off, blank = not employed then / not yet counted.
 * The attendance rate leaves approved leave out: days present / (working days - leave days).
 *
 * Rules are the same as everywhere else (WorkTime): holidays and days off are never absent or
 * late, and nobody is counted before their join date or after their last working day.
 * In the running month the recap counts up to yesterday: today isn't over yet.
 *
 * Plain rows and integer maths, no models per attendance: a month for 1,000 people is 20,000+
 * rows.
 *
 * Half a day of leave counts 0.5: worked the other half = 0.5 present (½C), didn't come =
 * 0.5 absent (½A). So present + absent + leave always adds up to the working days.
 *
 * @phpstan-type RecapRow array{employee: Employee, codes: array<int, string>, work_days: int, present: int|float,
 *     late_count: int, late_minutes: int, absent: int|float, leave: int|float, sick: int|float, permit: int|float, worked_off: int,
 *     no_clock_out: int, hours: float, overtime: float, rate: ?int}
 */
class MonthlyRecap
{
    /**
     * @return array{month: CarbonImmutable, until: ?CarbonImmutable, days: list<array{day: int, date: string, working: bool, counted: bool}>,
     *     rows: list<RecapRow>, totals: array{work_days: int|float, present: int|float, late_count: int|float, late_minutes: int|float, absent: int|float, leave: int|float, sick: int|float, permit: int|float, overtime: float, rate: ?int}}
     */
    public function forMonth(CarbonImmutable $month, ?int $departmentId = null, string $search = ''): array
    {
        $start = $month->startOfMonth();
        $end = $month->endOfMonth()->startOfDay();
        $yesterday = today()->toImmutable()->subDay();
        $until = $end->min($yesterday);
        $until = $until->lt($start) ? null : $until;   // the 1st of the running month: nothing counted yet

        $days = [];
        for ($d = $start; $d->lte($end); $d = $d->addDay()) {
            $days[] = [
                'day' => $d->day,
                'date' => $d->toDateString(),
                'working' => WorkTime::isWorkingDay($d),
                'counted' => $until !== null && $d->lte($until),
            ];
        }

        $employees = Employee::query()
            ->with('department:id,name')
            ->whereDate('join_date', '<=', $end->toDateString())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $start->toDateString()))
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->search(mb_substr($search, 0, 100))
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'employee_number', 'name', 'department_id', 'join_date', 'end_date']);

        /** @var array<int, array<string, object{clock_in: string, clock_out: string|null}>> $attendance employee id => date => row */
        $attendance = [];
        DB::table('attendances')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('employee_id', $employees->pluck('id'))
            ->orderBy('id')
            ->get(['employee_id', 'date', 'clock_in', 'clock_out'])
            ->each(function (object $r) use (&$attendance) {
                $attendance[(int) $r->employee_id][substr((string) $r->date, 0, 10)] = $r;
            });

        $leave = app(LeaveCalendar::class)->days($employees->pluck('id')->all(), $start->toDateString(), $end->toDateString());
        // Approved overtime, paid as clocked (OvertimeCalculator), up to the last counted day.
        $overtime = $until ? app(OvertimeReport::class)->paidMinutes($employees->pluck('id')->map(fn ($id) => (int) $id)->values()->all(), $start->toDateString(), $until->toDateString()) : [];

        // The day's rules (working day, start time, tolerance) once per date, not per row.
        $rules = [];
        foreach ($days as $day) {
            $rules[$day['date']] = WorkTime::dayRules($day['date']);
        }

        $rows = [];
        foreach ($employees as $e) {
            // Read model attributes once: Eloquent's magic getters are slow inside a 30-day x
            // 1,000-person loop.
            $mine = $attendance[$e->id] ?? [];
            $myLeave = $leave[$e->id] ?? [];
            $joined = $e->join_date->toDateString();
            $last = $e->end_date?->toDateString();
            $row = ['employee' => $e, 'codes' => [], 'work_days' => 0, 'present' => 0, 'late_count' => 0, 'late_minutes' => 0,
                'absent' => 0, 'leave' => 0, 'sick' => 0, 'permit' => 0, 'worked_off' => 0, 'no_clock_out' => 0, 'hours' => 0.0, 'rate' => null];

            foreach ($days as $day) {
                $date = $day['date'];
                $employed = $date >= $joined && ($last === null || $date <= $last);
                $a = $mine[$date] ?? null;

                if (! $employed || ! $day['counted']) {
                    $row['codes'][$day['day']] = $employed && ! $day['working'] ? '-' : '';

                    continue;
                }

                if ($day['working']) {
                    $row['work_days']++;
                }

                $lv = $myLeave[$date] ?? null;
                if ($a) {
                    // Half a day of leave in the morning: coming in at noon isn't late.
                    $late = $lv && $lv['half'] ? 0 : WorkTime::lateFromRules($rules[$date], (string) $a->clock_in);
                    $row['hours'] += WorkTime::hoursWorked((string) $a->clock_in, $a->clock_out === null ? null : (string) $a->clock_out) ?? 0;
                    $row['no_clock_out'] += $a->clock_out === null ? 1 : 0;
                    if ($day['working'] && $lv && $lv['half']) {
                        // Half a day of leave, worked the other half: half present, half leave,
                        // matching the 0.5 day taken from the balance.
                        $row['present'] += 0.5;
                        $row[match ($lv['code']) {
                            'S' => 'sick', 'I' => 'permit', default => 'leave'
                        }] += 0.5;
                        $row['codes'][$day['day']] = '½'.$lv['code'];
                    } elseif ($day['working']) {
                        $row['present']++;
                        $row['late_count'] += $late > 0 ? 1 : 0;
                        $row['late_minutes'] += $late;
                        $row['codes'][$day['day']] = $late > 0 ? 'T' : 'H';
                    } else {
                        $row['worked_off']++;
                        $row['codes'][$day['day']] = 'L';
                    }
                } elseif ($day['working'] && $lv) {
                    $kind = match ($lv['code']) {
                        'S' => 'sick', 'I' => 'permit', default => 'leave'
                    };
                    if ($lv['half']) {
                        // Half a day of leave and nobody came for the other half.
                        $row[$kind] += 0.5;
                        $row['absent'] += 0.5;
                        $row['codes'][$day['day']] = '½A';
                    } else {
                        $row[$kind]++;
                        $row['codes'][$day['day']] = $lv['code'];
                    }
                } elseif ($day['working']) {
                    $row['absent']++;
                    $row['codes'][$day['day']] = 'A';
                } else {
                    $row['codes'][$day['day']] = '-';
                }
            }

            $row['hours'] = round($row['hours'], 1);
            $row['overtime'] = round(($overtime[$e->id] ?? 0) / 60, 1);
            foreach (['present', 'absent', 'leave', 'sick', 'permit'] as $key) {
                $row[$key] = self::whole((float) $row[$key]);   // half days of leave make .5
            }
            $expected = $row['work_days'] - $row['leave'] - $row['sick'] - $row['permit'];
            $row['rate'] = $expected > 0 ? (int) round(min($row['present'], $expected) / $expected * 100) : null;
            $rows[] = $row;
        }

        $sum = fn (string $key) => self::whole((float) array_sum(array_column($rows, $key)));
        $workDays = $sum('work_days');
        $expected = $workDays - $sum('leave') - $sum('sick') - $sum('permit');

        return [
            'month' => $start,
            'until' => $until,
            'days' => $days,
            'rows' => $rows,
            'totals' => [
                'work_days' => $workDays,
                'present' => $sum('present'),
                'late_count' => $sum('late_count'),
                'late_minutes' => $sum('late_minutes'),
                'absent' => $sum('absent'),
                'leave' => $sum('leave'),
                'sick' => $sum('sick'),
                'permit' => $sum('permit'),
                'overtime' => round((float) array_sum(array_column($rows, 'overtime')), 1),
                'rate' => $expected > 0 ? (int) round(min($sum('present'), $expected) / $expected * 100) : null,
            ],
        ];
    }

    /** 3.0 -> 3, 2.5 -> 2.5: half days show as .5 and whole days stay whole numbers. */
    private static function whole(float $n): int|float
    {
        $n = round($n, 1);

        return $n == floor($n) ? (int) $n : $n;
    }

    /** Working days in the whole month, from the calendar (for the header). */
    public static function calendarWorkDays(CarbonImmutable $month): int
    {
        $n = 0;
        for ($d = $month->startOfMonth(); $d->lte($month->endOfMonth()); $d = $d->addDay()) {
            $n += WorkTime::isWorkingDay($d) ? 1 : 0;
        }

        return $n;
    }
}
