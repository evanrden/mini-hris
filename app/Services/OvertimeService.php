<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\User;
use App\Support\OvertimeRules;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Overtime requests: the checks of UU 27/2026 Pasal 116 and 125, then file, approve, reject,
 * cancel. Rules and sources: docs/research/15-overtime-rules-and-design.md.
 *
 * HR files the request (the order) and ticks that the employee agreed; approving needs that
 * agreement (Pasal 116(1)a). When employees get their own logins, they'll agree themselves.
 */
class OvertimeService
{
    public function __construct(private LeaveCalendar $leave) {}

    /**
     * Everything wrong with a request (keyed by form field) and what HR should know.
     *
     * @return array{minutes: int, day: array{kind: string, table: string, label: string, cuti_bersama: bool},
     *     errors: array<string, string>, warnings: list<string>}
     */
    public function check(Employee $employee, string $date, string $start, string $end, int $break = 0,
        ?int $ignoreRequestId = null, bool $countPending = true): array
    {
        $errors = [];
        $warnings = [];
        $day = OvertimeRules::day($date);
        $minutes = 0;

        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start) || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end)) {
            return ['minutes' => 0, 'day' => $day, 'errors' => ['start' => 'Enter the times as HH:MM, e.g. 17:00.'], 'warnings' => []];
        }
        if ($end <= $start) {
            $errors['end'] = 'The end time must be after the start time (overtime past midnight isn\'t supported yet).';
        } else {
            $minutes = $this->minutesBetween($start, $end) - $break;
            if ($break < 0 || $minutes <= 0) {
                $errors['break'] = 'The break must be shorter than the overtime.';
            }
        }

        if ($employee->employment_status === 'intern') {
            $errors['employee_id'] = 'Interns can\'t work overtime: an internship isn\'t employment and is capped at 8 hours a day (UU 27/2026 Pasal 36, 38).';
        }
        if (! $employee->isEmployedOn(CarbonImmutable::parse($date))) {
            $errors['date'] = "{$employee->name} isn't employed on that day (check the join date and last working day).";
        }

        if ($day['kind'] === 'workday' && ! isset($errors['end']) && $end > WorkTime::startTime() && $start < WorkTime::endTime()) {
            $errors['start'] = 'On a working day, overtime is before '.WorkTime::startTime().' or after '.WorkTime::endTime().' (office hours).';
        }

        $leave = $this->leave->days([$employee->id], $date, $date)[$employee->id][$date] ?? null;
        if ($leave && ! $leave['half']) {
            $errors['date'] ??= "{$employee->name} is on approved leave that day. Cancel or shorten the leave first.";
        } elseif ($leave) {
            $warnings[] = 'Half a day of leave that day: check the hours.';
        }

        $clash = OvertimeRequest::active()->where('employee_id', $employee->id)->where('date', $date)
            ->when($ignoreRequestId, fn ($q) => $q->whereKeyNot($ignoreRequestId))->first();
        if ($clash) {
            $errors['date'] ??= "{$employee->name} already has overtime that day ({$clash->start_time}–{$clash->end_time}, ".strtolower($clash->statusLabel()).').';
        }

        if ($minutes > 0) {
            $max = OvertimeRules::maxMinutes($day['table']);
            if ($day['kind'] === 'workday' && $minutes > OvertimeRules::DAY_CAP_MINUTES) {
                $errors['end'] ??= 'At most 4 hours of overtime on a working day (UU 27/2026 Pasal 116(1)c).';
            } elseif ($minutes > $max) {
                $errors['end'] ??= 'At most '.($max / 60).' hours on this day: the pay table in UU 27/2026 Pasal 125 ends there.';
            }

            [$weekdays, $all] = $this->weekMinutes($employee->id, $date, $ignoreRequestId, $countPending);
            $monday = CarbonImmutable::parse($date)->startOfWeek()->format('d M');
            if ($day['kind'] === 'workday' && $weekdays + $minutes > OvertimeRules::WEEK_CAP_MINUTES) {
                $errors['end'] ??= 'At most 18 hours of overtime on working days in a week (Pasal 116(1)c): '
                    .$this->hours($weekdays)." already in the week of {$monday}.";
            } elseif ($all + $minutes > OvertimeRules::WEEK_CAP_MINUTES) {
                $warnings[] = "More than 18 hours of overtime in the week of {$monday}, counting rest days and holidays. "
                    .'PP 35/2021 leaves those out of the limit, but the new law\'s explanation may not.';
            }
            if ($minutes >= OvertimeRules::MEAL_FROM_MINUTES) {
                $warnings[] = 'Overtime of 4 hours or more: provide food and drink of at least 1,400 kcal; money can\'t replace it (PP 35/2021 Pasal 29).';
            }
        }
        if ($day['cuti_bersama']) {
            $warnings[] = 'Cuti bersama: paid like a holiday (Kemnaker guidance of 16 Nov 2026).';
        }
        if ($closed = app(PayrollPeriods::class)->firstClosed($date)) {
            $warnings[] = "{$closed->month->format('F Y')}'s payroll is ".strtolower($closed->statusLabel())
                .': this overtime is paid with the next open month, as \'Overtime from '.$closed->month->format('F Y').'\'.';
        }

        return ['minutes' => max(0, $minutes), 'day' => $day, 'errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * Overtime in the Monday–Sunday week of $date, from other waiting and approved requests:
     * [working days only, every day].
     *
     * @return array{int, int}
     */
    private function weekMinutes(int $employeeId, string $date, ?int $ignoreRequestId, bool $countPending): array
    {
        $monday = CarbonImmutable::parse($date)->startOfWeek();
        $requests = OvertimeRequest::where('employee_id', $employeeId)
            ->whereIn('status', $countPending ? [OvertimeRequest::PENDING, OvertimeRequest::APPROVED] : [OvertimeRequest::APPROVED])
            ->whereBetween('date', [$monday->toDateString(), $monday->addDays(6)->toDateString()])
            ->when($ignoreRequestId, fn ($q) => $q->whereKeyNot($ignoreRequestId))
            ->get(['date', 'planned_minutes']);

        $weekdays = 0;
        foreach ($requests as $r) {
            $weekdays += WorkTime::isWorkingDay($r->date) ? $r->planned_minutes : 0;
        }

        return [$weekdays, (int) $requests->sum('planned_minutes')];
    }

    private function minutesBetween(string $start, string $end): int
    {
        [$sh, $sm] = array_map('intval', explode(':', $start));
        [$eh, $em] = array_map('intval', explode(':', $end));

        return ($eh * 60 + $em) - ($sh * 60 + $sm);
    }

    private function hours(int $minutes): string
    {
        return rtrim(rtrim(number_format($minutes / 60, 2, '.', ''), '0'), '.').' h';
    }

    /**
     * File a request (HR's order). $data: employee_id, date, start_time, end_time,
     * break_minutes, reason, consent (the employee agreed).
     *
     * @param  array<string, mixed>  $data
     */
    public function file(array $data, User $by): OvertimeRequest
    {
        return DB::transaction(function () use ($data, $by) {
            $this->lock((int) $data['employee_id']);
            $employee = Employee::whereKey((int) $data['employee_id'])->firstOrFail();
            $date = CarbonImmutable::parse($data['date'])->toDateString();
            $break = (int) ($data['break_minutes'] ?? 0);

            $result = $this->check($employee, $date, (string) $data['start_time'], (string) $data['end_time'], $break);
            if ($result['errors']) {
                throw ValidationException::withMessages($result['errors']);
            }

            return OvertimeRequest::create([
                'employee_id' => $employee->id, 'date' => $date,
                'start_time' => $data['start_time'], 'end_time' => $data['end_time'], 'break_minutes' => $break,
                'planned_minutes' => $result['minutes'], 'reason' => trim((string) $data['reason']),
                'status' => OvertimeRequest::PENDING, 'ordered_by' => $by->id,
                'consent_at' => ! empty($data['consent']) ? now() : null, 'consent_by' => ! empty($data['consent']) ? $by->id : null,
            ]);
        });
    }

    /** The employee agreed (a signed list, a message): recorded with who noted it and when. */
    public function recordConsent(OvertimeRequest $request, User $by): void
    {
        $request->update(['consent_at' => now(), 'consent_by' => $by->id]);
    }

    /** Approve: needs the employee's agreement, and every check again (things may have changed). */
    public function approve(OvertimeRequest $request, User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($request, $by, $note) {
            $this->lock($request->employee_id);
            $request->refresh();
            if (! $request->isPending()) {
                throw ValidationException::withMessages(['request' => 'This request was already '.strtolower($request->statusLabel()).'.']);
            }
            if ($request->consent_at === null) {
                throw ValidationException::withMessages(['request' => "Can't approve: record that {$request->employee->name} agreed to the overtime first (UU 27/2026 Pasal 116(1)a)."]);
            }

            $result = $this->check($request->employee, $request->date->toDateString(), $request->start_time, $request->end_time,
                $request->break_minutes, $request->id, countPending: false);
            if ($result['errors']) {
                throw ValidationException::withMessages(['request' => 'Can\'t approve: '.implode(' ', $result['errors'])]);
            }

            $request->update(['status' => OvertimeRequest::APPROVED, 'planned_minutes' => $result['minutes'],
                'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note ?: null]);
        });
    }

    public function reject(OvertimeRequest $request, User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($request, $by, $note) {
            $this->lock($request->employee_id);
            $request->refresh();
            if (! $request->isPending()) {
                throw ValidationException::withMessages(['request' => 'Only a request waiting for approval can be rejected.']);
            }
            $request->update(['status' => OvertimeRequest::REJECTED, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note ?: null]);
        });
    }

    /** Cancel a waiting or approved request. Who approved it stays on record. */
    public function cancel(OvertimeRequest $request, User $by): void
    {
        DB::transaction(function () use ($request, $by) {
            $this->lock($request->employee_id);
            $request->refresh();
            if (! in_array($request->status, [OvertimeRequest::PENDING, OvertimeRequest::APPROVED], true)) {
                throw ValidationException::withMessages(['request' => 'This request was already '.strtolower($request->statusLabel()).'.']);
            }
            if ($request->payroll_run_id !== null && ($run = PayrollRun::find($request->payroll_run_id))) {
                throw ValidationException::withMessages(['request' => "This overtime is on {$run->month->format('F Y')}'s payroll, which is "
                    .strtolower($run->statusLabel()).', so it can\'t be cancelled. '.($run->isPaid() ? 'Correct the pay with an item in the next month.' : 'An admin can unlock that month first.')]);
            }
            $request->update(['status' => OvertimeRequest::CANCELLED, 'cancelled_by' => $by->id, 'cancelled_at' => now()]);
        });
    }

    /** Two requests for the same person can't pass the weekly cap together. */
    private function lock(int $employeeId): void
    {
        DB::table('employees')->where('id', $employeeId)->lockForUpdate()->first();
    }
}
