<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Attendance numbers in one place, so the dashboard and the attendance page always agree.
 */
class AttendanceStats
{
    /**
     * @return array{employed:int, present:int, late:int, working:int, absent:int}
     */
    public function forDay(CarbonInterface $day): array
    {
        $date = $day->toDateString();
        $rows = Attendance::where('date', $date)->get(['id', 'employee_id', 'date', 'clock_in', 'clock_out']);

        // Absent = on the payroll that day and no attendance row. New hires who hadn't started
        // and people who had already left are not absent.
        $employedIds = Employee::employedOn($date)->pluck('id');
        $presentIds = $rows->pluck('employee_id');

        return [
            'employed' => $employedIds->count(),
            'present' => $rows->count(),
            'late' => $rows->filter->isLate()->count(),
            'working' => $rows->whereNull('clock_out')->count(),
            'absent' => $employedIds->diff($presentIds)->count(),
        ];
    }

    /**
     * Current employees who were late most often in the last $days days (today included).
     * Ranked by number of late days, then by total late minutes.
     *
     * Only three small columns are loaded (no models), so this stays light with hundreds of
     * employees. Late minutes are worked out in PHP because time functions differ between
     * SQLite, MySQL and PostgreSQL.
     *
     * @return Collection<int, array{employee: Employee, times: int, minutes: int}>
     */
    public function mostLate(int $days = 30, int $limit = 5): Collection
    {
        $from = today()->subDays($days - 1)->toDateString();
        $to = today()->toDateString();
        $tolerance = (int) config('hris.late_tolerance_minutes');
        $start = (string) config('hris.work_start');

        $rows = Attendance::query()
            ->whereBetween('date', [$from, $to])
            ->whereIn('employee_id', Employee::current()->select('id'))
            ->toBase()
            ->get(['employee_id', 'date', 'clock_in']);

        /** @var array<int, array{times: int, minutes: int}> $totals employee id => late days and minutes */
        $totals = [];
        foreach ($rows as $r) {
            $workStart = CarbonImmutable::parse($r->date)->setTimeFromTimeString($start);
            $in = CarbonImmutable::parse($r->clock_in)->startOfMinute();
            $minutes = $in->gt($workStart) ? (int) $workStart->diffInMinutes($in) : 0;

            if ($minutes > $tolerance) {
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
