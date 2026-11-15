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
    /**
     * Absent = on the payroll that day, a working day, and no attendance row. New hires who
     * hadn't started, people who had already left, and days off (weekends) are never absent.
     *
     * @return array{employed:int, present:int, late:int, working:int, absent:int, is_working_day:bool}
     */
    public function forDay(CarbonInterface $day): array
    {
        $date = $day->toDateString();
        $rows = Attendance::where('date', $date)->toBase()->get(['employee_id', 'clock_in', 'clock_out']);

        $employedIds = Employee::employedOn($date)->pluck('id');
        $workingDay = WorkTime::isWorkingDay($day);

        return [
            'employed' => $employedIds->count(),
            'present' => $rows->count(),
            'late' => $rows->filter(fn (object $r) => WorkTime::lateMinutes($date, (string) $r->clock_in) > 0)->count(),
            'working' => $rows->whereNull('clock_out')->count(),
            'absent' => $workingDay ? $employedIds->diff($rows->pluck('employee_id'))->count() : 0,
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
            ->whereNotIn('id', Attendance::where('date', $date)->select('employee_id'));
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
