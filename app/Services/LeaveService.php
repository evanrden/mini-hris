<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Leave requests: counting the days, the legal checks, and approve / reject / cancel.
 * The numbers come from UU 27/2026 and UU 4/2024; see docs/research/14 for each one.
 */
class LeaveService
{
    public function __construct(private LeaveBalances $balances) {}

    /**
     * Days a request counts. Working-day types skip weekends, holidays and cuti bersama (the
     * same calendar as attendance); long rest and maternity count calendar days.
     */
    public function countDays(LeaveType $type, CarbonImmutable $start, CarbonImmutable $end, bool $halfDay = false): float
    {
        if ($end->lt($start)) {
            return 0;
        }
        if ($type->countsCalendarDays()) {
            return (float) ($start->diffInDays($end) + 1);
        }

        $days = 0;
        for ($d = $start; $d->lte($end); $d = $d->addDay()) {
            $days += WorkTime::isWorkingDay($d) ? 1 : 0;
        }

        return $halfDay && $days === 1 ? 0.5 : (float) $days;
    }

    /**
     * Every legal and practical check for a request. Returns the days it counts and the
     * problems found, keyed by form field.
     *
     * @return array{days: float, errors: array<string, string>}
     */
    public function check(Employee $employee, LeaveType $type, CarbonImmutable $start, CarbonImmutable $end,
        bool $halfDay = false, bool $hasLetter = false, ?int $ignoreRequestId = null, bool $countPending = true): array
    {
        $errors = [];
        $days = 0.0;
        $range = $start->format('d M Y').($start->eq($end) ? '' : ' to '.$end->format('d M Y'));

        if ($end->lt($start)) {
            return ['days' => 0, 'errors' => ['end' => 'The last day is before the first day.']];
        }
        if ($start->diffInDays($end) > 365) {
            return ['days' => 0, 'errors' => ['end' => 'One request can cover at most a year.']];
        }
        if (! $type->active) {
            $errors['type'] = 'This leave type is switched off.';
        }
        if ($type->gender !== null && $employee->gender === null) {
            $errors['type'] = "Set {$employee->name}'s gender on the employee record first.";
        } elseif (! $type->isFor($employee->gender)) {
            $errors['type'] = "{$type->name} is for ".($type->gender === 'F' ? 'women' : 'men').' only.';
        }
        if ($start->lt($employee->join_date)) {
            $errors['start'] = "{$employee->name} joined on {$employee->join_date->format('d M Y')}.";
        }
        if ($employee->end_date && $end->gt($employee->end_date)) {
            $errors['end'] = "{$employee->name}'s last working day is {$employee->end_date->format('d M Y')}.";
        }
        // Leave in a month whose payroll is final would no longer match what was paid.
        if ($closed = app(PayrollPeriods::class)->firstClosed($start, $end)) {
            $errors['start'] ??= PayrollPeriods::refusal($closed, 'leave in that month');
        }
        if ($halfDay && (! $type->half_day || ! $start->eq($end))) {
            $errors['halfDay'] = $type->half_day ? 'A half day is a single day.' : "{$type->name} can't be taken as a half day.";
        }

        $days = $this->countDays($type, $start, $end, $halfDay && ! isset($errors['halfDay']));
        if ($days <= 0) {
            $errors['end'] ??= 'No working days in those dates (weekends and holidays don\'t count).';
        }
        if ($type->max_days !== null && $days > $type->max_days) {
            $errors['end'] ??= "{$type->name} is at most {$type->max_days} ".str('working day')->plural($type->max_days)." ({$type->law}).";
        }

        if ($type->code === LeaveType::MATERNITY) {
            $three = $this->lastDayOfMonths($start, 3);
            $six = $this->lastDayOfMonths($start, 6);
            if ($end->gt($six)) {
                $errors['end'] ??= 'Maternity leave is at most 6 months: 3, plus up to 3 more with a doctor\'s letter.';
            } elseif ($end->gt($three) && ! $hasLetter) {
                $errors['attachment'] = 'More than 3 months of maternity leave needs a doctor\'s letter (Pasal 121(2)).';
            }
        }

        // A day they already worked can't be a day of (full-day) leave: the recap would show
        // them present while the balance still lost the day.
        if (! $halfDay) {
            $worked = Attendance::where('employee_id', $employee->id)
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])->orderBy('date')->pluck('date')
                ->map(fn ($d) => substr((string) $d, 0, 10))
                ->first(fn (string $d) => $type->countsCalendarDays() || WorkTime::isWorkingDay($d));
            if ($worked) {
                $errors['start'] ??= "{$employee->name} came in to work on ".CarbonImmutable::parse($worked)->format('d M Y')
                    .'. Leave can\'t cover a day they worked: change the dates, or ask for half a day.';
            }
            // Nor a day with overtime ordered (OvertimeService refuses the other way round).
            $overtime = OvertimeRequest::active()->where('employee_id', $employee->id)
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])->orderBy('date')->get(['date'])
                ->map(fn (OvertimeRequest $o) => $o->date->toDateString())
                ->first(fn (string $d) => $type->countsCalendarDays() || WorkTime::isWorkingDay($d));
            if ($overtime) {
                $errors['start'] ??= "{$employee->name} has overtime ordered on ".CarbonImmutable::parse($overtime)->format('d M Y')
                    .'. Cancel the overtime first, or ask for half a day.';
            }
        }

        $clash = LeaveRequest::with('type:id,name')->active()
            ->where('employee_id', $employee->id)
            ->overlapping($start->toDateString(), $end->toDateString())
            ->when($ignoreRequestId, fn ($q) => $q->whereKeyNot($ignoreRequestId))
            ->first();
        if ($clash) {
            $errors['start'] ??= "Overlaps with {$clash->type->name}, {$clash->start_date->format('d M')} to {$clash->end_date->format('d M Y')} ({$clash->statusLabel()}).";
        }

        if ($type->uses_balance && $days > 0 && ! isset($errors['type'])) {
            $available = $this->balances->available($employee->id, $type->id, $start->toDateString());
            $pending = $countPending ? $this->balances->pendingDays($employee->id, $type->id, $ignoreRequestId) : 0.0;
            if ($available - $pending < $days) {
                $errors['end'] ??= $this->balanceMessage($employee, $type, $start, $available, $pending, $days);
            }
        }

        return ['days' => $days, 'errors' => $errors];
    }

    /**
     * The last day of a period of $months months starting on $start: 10 Nov + 3 months runs to
     * 9 Feb. When the start day doesn't exist in the target month (30 Nov, 31 Aug), the period
     * runs to the end of that month (28 Feb, 30 Nov), not a day before it.
     */
    private function lastDayOfMonths(CarbonImmutable $start, int $months): CarbonImmutable
    {
        $target = $start->startOfMonth()->addMonths($months);

        return $start->day > $target->daysInMonth
            ? $target->endOfMonth()->startOfDay()
            : $target->setDay($start->day)->subDay();
    }

    private function balanceMessage(Employee $employee, LeaveType $type, CarbonImmutable $start, float $available, float $pending, float $days): string
    {
        if ($available <= 0 && $pending <= 0) {
            if ($type->code === LeaveType::ANNUAL && $start->lt($this->balances->firstAnnualDate($employee))) {
                return "Annual leave starts after 12 months of work: from {$this->balances->firstAnnualDate($employee)->format('d M Y')} (Pasal 118(5)).";
            }
            if ($type->code === LeaveType::LONG_REST) {
                return 'No long rest available. It comes after every 5 years of work; next on '
                    .$this->balances->nextLongRestDate($employee, $start)->format('d M Y').' (Pasal 118(2)c).';
            }

            return "No {$type->name} left on {$start->format('d M Y')}.";
        }

        $left = $available - $pending;

        return "Only {$this->num($left)} ".str('day')->plural($left == 1 ? 1 : 2).' left'
            .($pending > 0 ? " ({$this->num($pending)} more waiting for approval)" : '')
            .", this request needs {$this->num($days)}.";
    }

    private function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
    }

    /**
     * File a request (status: waiting for approval). Days come from the balance only when it
     * is approved.
     *
     * @param  array{employee_id: int, leave_type_id: int, start_date: string, end_date: string, half_day?: bool, reason?: ?string, attachment_path?: ?string, attachment_name?: ?string}  $data
     */
    public function file(array $data, User $by): LeaveRequest
    {
        return DB::transaction(function () use ($data, $by) {
            $this->balances->lock($data['employee_id']);
            $employee = Employee::findOrFail($data['employee_id']);
            $this->balances->grantDue($employee, today()->toImmutable());   // an anniversary today counts already
            $type = LeaveType::findOrFail($data['leave_type_id']);
            $start = CarbonImmutable::parse($data['start_date']);
            $end = CarbonImmutable::parse($data['end_date']);
            $halfDay = (bool) ($data['half_day'] ?? false);

            $result = $this->check($employee, $type, $start, $end, $halfDay, ! empty($data['attachment_path']));
            if ($result['errors']) {
                throw ValidationException::withMessages($result['errors']);
            }

            return LeaveRequest::create([
                'employee_id' => $employee->id, 'leave_type_id' => $type->id,
                'start_date' => $start, 'end_date' => $end, 'half_day' => $halfDay, 'days' => $result['days'],
                'reason' => ($data['reason'] ?? null) ?: null,
                'attachment_path' => $data['attachment_path'] ?? null, 'attachment_name' => $data['attachment_name'] ?? null,
                'status' => LeaveRequest::PENDING, 'requested_by' => $by->id,
            ]);
        });
    }

    /** Approve: checked again (the balance may have changed), then the days are taken. */
    public function approve(LeaveRequest $request, User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($request, $by, $note) {
            $this->balances->lock($request->employee_id);
            $request->refresh();
            if (! $request->isPending()) {
                throw ValidationException::withMessages(['request' => 'This request was already '.strtolower($request->statusLabel()).'.']);
            }

            $this->balances->grantDue($request->employee, today()->toImmutable());
            $result = $this->check($request->employee, $request->type, $request->start_date, $request->end_date,
                $request->half_day, $request->attachment_path !== null, $request->id, countPending: false);
            if ($result['errors']) {
                throw ValidationException::withMessages(['request' => 'Can\'t approve: '.implode(' ', $result['errors'])]);
            }

            // Charged as counted now: a holiday may have been added since it was filed.
            $request->update(['status' => LeaveRequest::APPROVED, 'days' => $result['days'],
                'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note ?: null]);
            if ($request->type->uses_balance) {
                $this->balances->charge($request, $by);
            }
            if ($request->type->code === LeaveType::LONG_REST) {
                $this->balances->forfeitAnnualFor($request, $by);
            }
        });
    }

    /**
     * A holiday was added or removed on $date: count the leave over it again. Waiting requests
     * get the new number; approved ones also take or give back the difference. A request left
     * with no working days is cancelled (days returned). One that would need more days than are
     * left is kept as it was and reported, so HR can sort it out.
     *
     * @return array{changed: int, cancelled: int, short: list<string>}
     */
    public function recountDay(CarbonImmutable $date, User $by, string $why): array
    {
        $out = ['changed' => 0, 'cancelled' => 0, 'short' => []];
        $requests = LeaveRequest::with(['type', 'employee'])->active()
            ->overlapping($date->toDateString(), $date->toDateString())->orderBy('id')->get();

        foreach ($requests as $request) {
            if ($request->type->countsCalendarDays()) {
                continue;   // long rest, maternity: holidays don't change them
            }
            $days = $this->countDays($request->type, $request->start_date, $request->end_date, $request->half_day);
            if ($days == $request->days) {
                continue;
            }

            try {
                DB::transaction(function () use ($request, $days, $by, $why, &$out) {
                    $this->balances->lock($request->employee_id);
                    $charged = $request->isApproved() && $request->type->uses_balance;
                    if ($days <= 0) {
                        if ($charged) {
                            $this->balances->reverse($request, $by, "No working days left: {$why}");
                        }
                        $request->update(['status' => LeaveRequest::CANCELLED, 'cancelled_by' => $by->id, 'cancelled_at' => now(),
                            'decision_note' => $request->decision_note ?? "No working days left: {$why}"]);
                        $out['cancelled']++;

                        return;
                    }
                    if ($charged) {
                        $this->balances->changeDays($request, $days, $by, "Recounted: {$why}");
                    }
                    $request->update(['days' => $days]);
                    $out['changed']++;
                });
            } catch (\RuntimeException) {
                $out['short'][] = $request->employee->name;
            }
        }

        return $out;
    }

    public function reject(LeaveRequest $request, User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($request, $by, $note) {
            $this->balances->lock($request->employee_id);
            $request->refresh();
            if (! $request->isPending()) {
                throw ValidationException::withMessages(['request' => 'Only a request waiting for approval can be rejected.']);
            }
            $request->update(['status' => LeaveRequest::REJECTED, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note ?: null]);
        });
    }

    /**
     * Cancel a waiting or approved request. Approved days go back to the balance. Who approved
     * it stays on record; who cancelled it is stored separately.
     */
    public function cancel(LeaveRequest $request, User $by): void
    {
        DB::transaction(function () use ($request, $by) {
            $this->balances->lock($request->employee_id);
            $request->refresh();
            if (! in_array($request->status, [LeaveRequest::PENDING, LeaveRequest::APPROVED], true)) {
                throw ValidationException::withMessages(['request' => 'This request was already '.strtolower($request->statusLabel()).'.']);
            }
            if ($request->isApproved() && ($closed = app(PayrollPeriods::class)->firstClosed($request->start_date, $request->end_date))) {
                throw ValidationException::withMessages(['request' => PayrollPeriods::refusal($closed, 'leave in that month')]);
            }
            if ($request->isApproved()) {
                $this->balances->reverse($request, $by, 'Cancelled: days returned');
            }
            $request->update(['status' => LeaveRequest::CANCELLED, 'cancelled_by' => $by->id, 'cancelled_at' => now()]);
        });
    }
}
