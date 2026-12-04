<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\LeaveBalances;
use App\Services\LeaveService;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;

/**
 * Demo leave, so every state is visible: leave already taken and coming up, requests
 * waiting, a sick day without a doctor's letter, maternity leave, a rejected request, and one
 * person absent 5 working days in a row (the Pasal 243 warning on the dashboard).
 * Runs after AttendanceSeeder and removes attendance on the leave days.
 */
class LeaveSeeder extends Seeder
{
    private User $hr;

    private CarbonImmutable $today;

    /** @var list<int> employees already used, so each case gets its own person */
    private array $used = [];

    public function run(LeaveBalances $balances, LeaveService $service): void
    {
        // A second run filed the same requests again, one of them on a day that already had
        // attendance (review 8, data L1).
        if (LeaveRequest::query()->exists()) {
            $this->command?->warn('LeaveSeeder: leave requests already exist, nothing seeded.');

            return;
        }

        $this->hr = User::where('email', 'admin@mini-hris.test')->firstOr(fn () => User::factory()->admin()->create());
        $this->today = today()->toImmutable();

        foreach (Employee::orderBy('id')->get() as $employee) {
            $balances->grantDue($employee, $this->today);
        }

        $thisMonday = $this->today->startOfWeek();
        $lastWeek = $thisMonday->subWeek();
        $nextWeek = $thisMonday->addWeek();
        $withLeave = fn (Employee $e) => $balances->available($e->id, LeaveType::byCode('annual')->id, $this->today->toDateString()) >= 5;

        // Annual leave taken last week, and coming up next week.
        $this->leave($service, 'annual', $lastWeek, $lastWeek->addDays(2), approve: true, filter: $withLeave, reason: 'Family visit to Medan');
        $this->leave($service, 'annual', $nextWeek, $nextWeek->addDays(4), approve: true, filter: $withLeave);
        // Waiting for approval.
        $this->leave($service, 'annual', $nextWeek->addWeek(), $nextWeek->addWeek()->addDay(), filter: $withLeave, reason: 'Pulang kampung');
        $this->leave($service, 'sick', $this->today, $this->today, reason: 'Demam, surat dokter menyusul');
        $this->leave($service, 'paternity', $nextWeek->addDays(2), $nextWeek->addDays(3), gender: 'M', reason: 'Istri melahirkan');
        // Approved sick leave without the doctor's letter yet: shows "unpaid until added".
        $lastWorkday = $this->previousWorkingDay($this->today);
        $this->leave($service, 'sick', $lastWorkday, $lastWorkday, approve: true);
        // Maternity: 3 months from three weeks ago.
        $start = $this->today->subWeeks(3);
        $this->leave($service, 'maternity', $start, $start->addMonthsNoOverflow(3)->subDay(), approve: true, gender: 'F');
        // A rejected request.
        $rejected = $this->leave($service, 'unpaid', $nextWeek, $nextWeek, reason: 'Urusan pribadi');
        if ($rejected) {
            $service->reject($rejected, $this->hr, 'Year-end stock count that day');
        }

        $this->absentStreak();
    }

    /** File (and maybe approve) a request for the next suitable employee; clear their attendance on those days. */
    private function leave(LeaveService $service, string $code, CarbonImmutable $from, CarbonImmutable $to, bool $approve = false,
        ?string $gender = null, ?callable $filter = null, ?string $reason = null): ?LeaveRequest
    {
        $type = LeaveType::byCode($code);
        $candidates = Employee::employedOn($from->max($this->today))->whereDate('join_date', '<=', $from->toDateString())
            ->whereNotIn('id', $this->used)->when($gender, fn ($q) => $q->where('gender', $gender))
            ->orderBy('employee_number')->get();

        foreach ($candidates as $employee) {
            if ($filter && ! $filter($employee)) {
                continue;
            }
            try {
                $request = $service->file(['employee_id' => $employee->id, 'leave_type_id' => $type->id,
                    'start_date' => $from->toDateString(), 'end_date' => $to->toDateString(), 'reason' => $reason], $this->hr);
                if ($approve) {
                    $service->approve($request, $this->hr);
                }
            } catch (ValidationException) {
                continue;
            }
            $this->used[] = $employee->id;
            if ($approve || $code === 'sick') {
                $this->clearAttendance($employee->id, $from, $to->min($this->today));
            }

            return $request;
        }

        return null;
    }

    /** One person missing for the last 5 working days (and today), with no leave filed. */
    private function absentStreak(): void
    {
        $since = $this->today;
        for ($i = 0; $i < 5; $i++) {
            $since = $this->previousWorkingDay($since);
        }
        $employee = Employee::current()->whereDate('join_date', '<', $since->subMonth()->toDateString())
            ->whereNotIn('id', $this->used)->orderByDesc('employee_number')->first();
        if ($employee) {
            $this->used[] = $employee->id;
            $this->clearAttendance($employee->id, $since, $this->today);
        }
    }

    private function previousWorkingDay(CarbonImmutable $day): CarbonImmutable
    {
        do {
            $day = $day->subDay();
        } while (! WorkTime::isWorkingDay($day));

        return $day;
    }

    private function clearAttendance(int $employeeId, CarbonImmutable $from, CarbonImmutable $to): void
    {
        if ($to->lt($from)) {
            return;
        }
        AttendancePunch::where('employee_id', $employeeId)->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])->delete();
        Attendance::where('employee_id', $employeeId)->whereBetween('date', [$from->toDateString(), $to->toDateString()])->delete();
    }
}
