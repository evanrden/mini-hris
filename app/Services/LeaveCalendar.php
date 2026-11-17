<?php

namespace App\Services;

use App\Models\LeaveRequest;
use App\Support\WorkTime;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Approved leave by day, for attendance: someone on approved leave is never "absent".
 * One place, so the attendance page, the dashboard and the monthly recap always agree.
 */
class LeaveCalendar
{
    /**
     * Approved leave per employee and date between $from and $to (Y-m-d, inclusive).
     * Working-day leave only covers working days; calendar-day leave (maternity, long rest)
     * covers every day.
     *
     * @param  array<array-key, mixed>|null  $employeeIds  null = everyone
     * @return array<int, array<string, array{code: string, half: bool}>>
     */
    public function days(?array $employeeIds, string $from, string $to): array
    {
        $rows = DB::table('leave_requests')
            ->join('leave_types', 'leave_types.id', '=', 'leave_requests.leave_type_id')
            ->where('leave_requests.status', LeaveRequest::APPROVED)
            ->where('leave_requests.start_date', '<=', $to)
            ->where('leave_requests.end_date', '>=', $from)
            ->when($employeeIds !== null, fn ($q) => $q->whereIn('leave_requests.employee_id', $employeeIds ?? []))
            ->get(['leave_requests.employee_id', 'leave_requests.start_date', 'leave_requests.end_date',
                'leave_requests.half_day', 'leave_types.recap_code', 'leave_types.unit']);

        $out = [];
        foreach ($rows as $r) {
            $first = max(substr((string) $r->start_date, 0, 10), $from);
            $last = min(substr((string) $r->end_date, 0, 10), $to);
            $lastDay = (int) strtotime($last.' 12:00');
            for ($t = (int) strtotime($first.' 12:00'); $t <= $lastDay; $t += 86400) {   // noon: no DST edge
                $date = date('Y-m-d', $t);
                if ($r->unit === 'calendar' || WorkTime::isWorkingDay($date)) {
                    $out[(int) $r->employee_id][$date] = ['code' => (string) $r->recap_code, 'half' => (bool) $r->half_day];
                }
            }
        }

        return $out;
    }

    /**
     * Employee ids with approved full-day leave on $date, as a subquery. Someone on half a day of
     * leave is still expected for the other half, so they aren't in it.
     */
    public function employeeIdsOn(string $date): Builder
    {
        return DB::table('leave_requests')
            ->where('status', LeaveRequest::APPROVED)
            ->where('half_day', false)
            ->where('start_date', '<=', $date)
            ->where('end_date', '>=', $date)
            ->select('employee_id');
    }

    /**
     * Days someone has attendance AND approved full-day leave: they came in on a day off they
     * were given. The leave is still charged, so HR has to cancel or shorten it (or fix the
     * attendance). Shown on the attendance page and after an import.
     *
     * @param  array<array-key, mixed>|null  $employeeIds  null = everyone
     * @return list<array{employee_id: int, name: string, date: string}>
     */
    public function worked(?array $employeeIds, string $from, string $to): array
    {
        $leave = $this->days($employeeIds, $from, $to);
        if (! $leave) {
            return [];
        }

        $rows = DB::table('attendances')->join('employees', 'employees.id', '=', 'attendances.employee_id')
            ->whereIn('attendances.employee_id', array_keys($leave))
            ->whereBetween('attendances.date', [$from, $to])
            ->orderBy('attendances.date')->orderBy('employees.name')
            ->get(['attendances.employee_id', 'attendances.date', 'employees.name']);

        $out = [];
        foreach ($rows as $r) {
            $date = substr((string) $r->date, 0, 10);
            $day = $leave[(int) $r->employee_id][$date] ?? null;
            if ($day && ! $day['half']) {
                $out[] = ['employee_id' => (int) $r->employee_id, 'name' => (string) $r->name, 'date' => $date];
            }
        }

        return $out;
    }
}
