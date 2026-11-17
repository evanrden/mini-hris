<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use App\Support\WorkTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Attendance numbers in one place, so the dashboard and the attendance page always agree.
 */
class AttendanceStats
{
    public function __construct(private LeaveCalendar $leave) {}

    /**
     * Absent = on the payroll that day, a working day, no attendance row and no approved full-day
     * leave (half a day of leave still leaves the other half to work).
     * New hires who hadn't started, people who had already left, and days off (weekends,
     * holidays) are never absent. Someone on a half-day leave who comes in later isn't late.
     *
     * @return array{employed:int, present:int, late:int, working:int, absent:int, on_leave:int, is_working_day:bool}
     */
    public function forDay(CarbonInterface $day): array
    {
        $date = $day->toDateString();
        $rows = Attendance::where('date', $date)->toBase()->get(['employee_id', 'clock_in', 'clock_out']);

        $employedIds = Employee::employedOn($date)->pluck('id');
        $workingDay = WorkTime::isWorkingDay($day);
        $leave = $this->leave->days($employedIds->all(), $date, $date);
        // Half a day of leave: still expected for the other half, so absent if they don't come.
        $halfDay = collect($leave)->filter(fn (array $d) => $d[$date]['half'])->keys();
        $onLeave = collect(array_keys($leave))->diff($halfDay);

        return [
            'employed' => $employedIds->count(),
            'present' => $rows->count(),
            'late' => $rows->reject(fn (object $r) => $halfDay->contains((int) $r->employee_id))
                ->filter(fn (object $r) => WorkTime::lateMinutes($date, (string) $r->clock_in) > 0)->count(),
            'working' => $rows->whereNull('clock_out')->count(),
            'absent' => $workingDay ? $employedIds->diff($rows->pluck('employee_id'))->diff($onLeave)->count() : 0,
            'on_leave' => $workingDay ? $onLeave->diff($rows->pluck('employee_id'))->count() : 0,
            'is_working_day' => $workingDay,
        ];
    }

    /**
     * Who is absent on a day: on the payroll, a working day, and no attendance row (no clock in
     * and no scan). The same rule as forDay()['absent'], so the list and the number always agree.
     * Null on a day off: nobody is expected then.
     *
     * @return Builder<Employee>|null
     */
    public function absentQuery(CarbonInterface $day): ?Builder
    {
        if (! WorkTime::isWorkingDay($day)) {
            return null;
        }
        $date = $day->toDateString();

        return Employee::employedOn($date)
            ->whereNotIn('id', Attendance::where('date', $date)->select('employee_id'))
            ->whereNotIn('id', $this->leave->employeeIdsOn($date));
    }

    /**
     * Current employees absent (no attendance, no approved leave) on several working days in a
     * row, counted back from yesterday. Five or more working days without written proof, after
     * two written summons, ends the employment as a resignation (UU 27/2026 Pasal 231(j), 243),
     * so HR needs to know early.
     *
     * @return list<array{employee: Employee, days: int, since: string}>
     */
    public function absentStreaks(int $atLeast = 3, int $lookBack = 10): array
    {
        $dates = [];
        for ($d = today()->subDay(), $i = 0; count($dates) < $lookBack && $i < 40; $d = $d->subDay(), $i++) {
            if (WorkTime::isWorkingDay($d)) {
                $dates[] = $d->toDateString();   // newest first
            }
        }
        if (count($dates) < $atLeast) {
            return [];
        }

        $employees = Employee::current()->whereDate('join_date', '<=', $dates[0])
            ->get(['id', 'name', 'employee_number', 'join_date', 'end_date'])->keyBy('id');
        $present = Attendance::whereIn('date', $dates)->whereIn('employee_id', $employees->keys())->toBase()
            ->get(['employee_id', 'date'])
            ->mapWithKeys(fn (object $r) => [$r->employee_id.'|'.substr((string) $r->date, 0, 10) => true]);
        $leave = $this->leave->days($employees->keys()->all(), $dates[count($dates) - 1], $dates[0]);

        $out = [];
        foreach ($employees as $id => $e) {
            $days = 0;
            $since = null;
            $joined = $e->join_date->toDateString();
            foreach ($dates as $date) {
                // Half a day of leave doesn't explain a day nobody came in.
                if ($date < $joined || isset($present[$id.'|'.$date]) || (isset($leave[$id][$date]) && ! $leave[$id][$date]['half'])) {
                    break;
                }
                $days++;
                $since = $date;
            }
            if ($days >= $atLeast) {
                $out[] = ['employee' => $e, 'days' => $days, 'since' => (string) $since];
            }
        }
        usort($out, fn (array $a, array $b) => [$b['days'], $a['employee']->name] <=> [$a['days'], $b['employee']->name]);

        return $out;
    }

    /**
     * Current employees who were late most often in the last $days days (today included).
     * Ranked by number of late days, then by total late minutes. Only three small columns are
     * loaded (no models), so this stays light with hundreds of employees.
     *
     * @return Collection<int, array{employee: Employee, times: int, minutes: int}>
     */
    public function mostLate(int $days = 30, int $limit = 5): Collection
    {
        $from = today()->subDays($days - 1)->toDateString();
        $to = today()->toDateString();

        $rows = Attendance::query()
            ->whereBetween('date', [$from, $to])
            ->whereIn('employee_id', Employee::current()->select('id'))
            ->toBase()
            ->get(['employee_id', 'date', 'clock_in']);

        /** @var array<int, array{times: int, minutes: int}> $totals employee id => late days and minutes */
        $totals = [];
        foreach ($rows as $r) {
            $minutes = WorkTime::lateMinutes(substr((string) $r->date, 0, 10), (string) $r->clock_in);

            if ($minutes > 0) {
                $id = (int) $r->employee_id;
                $totals[$id] = [
                    'times' => ($totals[$id]['times'] ?? 0) + 1,
                    'minutes' => ($totals[$id]['minutes'] ?? 0) + $minutes,
                ];
            }
        }

        uasort($totals, fn (array $a, array $b) => [$b['times'], $b['minutes']] <=> [$a['times'], $a['minutes']]);
        $totals = array_slice($totals, 0, $limit, true);

        $employees = Employee::whereIn('id', array_keys($totals))->get()->keyBy('id');

        $result = [];
        foreach ($totals as $id => $t) {
            $employee = $employees->get($id);
            if ($employee) {
                $result[] = ['employee' => $employee, 'times' => $t['times'], 'minutes' => $t['minutes']];
            }
        }

        return collect($result);
    }
}
