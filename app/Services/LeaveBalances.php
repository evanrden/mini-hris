<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveBalanceEntry;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Leave balances as a ledger (see LeaveBalanceEntry).
 *
 * The law (UU 27/2026, docs/research/14):
 *  - annual leave: at least 12 working days after 12 continuous months (Pasal 118(5)); given here
 *    on each work anniversary, probation included (Pasal 92(6));
 *  - long rest: 30 calendar days after every 5 continuous years (Pasal 118(2)c); taking it means
 *    no annual leave that year (Pasal 118(4));
 *  - unused days that haven't expired are paid out when someone leaves (Pasal 232(4)), so the
 *    balance on any date must be exact. How long leave stays valid is company policy
 *    (HRIS_LEAVE_EXPIRY_MONTHS, default 12).
 *
 * Days are taken from the grant that expires first.
 */
class LeaveBalances
{
    public function annualDays(): int
    {
        return max(12, (int) config('hris.annual_leave_days', 12));   // the law's minimum is 12
    }

    public function expiryMonths(): int
    {
        return max(0, (int) config('hris.leave_expiry_months', 12));   // 0 = never expires
    }

    /**
     * Long rest is given for 5-year anniversaries on or after this date. UU 27/2026 is in force
     * from 28 Oct 2026 and has no transition rule; null also gives it for earlier anniversaries.
     */
    public function longRestFrom(): ?string
    {
        $from = config('hris.long_rest_from', '2026-10-28');

        return $from ? CarbonImmutable::parse($from)->toDateString() : null;
    }

    public function firstAnnualDate(Employee $employee): CarbonImmutable
    {
        return $employee->join_date->addYearsNoOverflow(1);
    }

    /** The next 5-year anniversary that gives long rest, on or after $from. */
    public function nextLongRestDate(Employee $employee, CarbonImmutable $from): CarbonImmutable
    {
        $start = $this->longRestFrom();
        for ($years = 5; ; $years += 5) {
            $date = $employee->join_date->addYearsNoOverflow($years);
            if ($date->gte($from) && ($start === null || $date->toDateString() >= $start)) {
                return $date;
            }
        }
    }

    /**
     * Give every grant that is due by $today and hasn't expired yet. Safe to run every day:
     * a grant that already exists is never given twice.
     *
     * @return int grants created
     */
    public function grantDue(Employee $employee, CarbonImmutable $today): int
    {
        $annual = LeaveType::byCode(LeaveType::ANNUAL);
        $longRest = LeaveType::byCode(LeaveType::LONG_REST);
        $longRestFrom = $this->longRestFrom();
        $created = 0;

        for ($years = 1; ; $years++) {
            $anniversary = $employee->join_date->addYearsNoOverflow($years);
            if ($anniversary->gt($today) || ($employee->end_date && $anniversary->gt($employee->end_date))) {
                break;
            }
            // Counted from the join date, not from the (clamped) anniversary: someone who joined on
            // 29 Feb has a grant dated 28 Feb 2027 that must last until the next one on 29 Feb 2028.
            $expires = $this->expiryMonths() ? $employee->join_date->addMonthsNoOverflow(12 * $years + $this->expiryMonths()) : null;
            if ($expires && $expires->lte($today)) {
                continue;   // already expired: nothing left to give
            }

            $created += $this->grantOnce($employee, $annual, $anniversary, $expires, $this->annualDays(), "Year {$years} annual leave");

            if ($years % 5 === 0 && ($longRestFrom === null || $anniversary->toDateString() >= $longRestFrom)) {
                $created += $this->grantOnce($employee, $longRest, $anniversary, $expires, 30, "{$years} years of service");
            }
        }

        return $created;
    }

    /**
     * The unique grant_key makes a grant impossible to give twice, even when two grant runs
     * overlap (a manual run during the nightly one, or two servers).
     */
    private function grantOnce(Employee $employee, LeaveType $type, CarbonImmutable $date, ?CarbonImmutable $expires, int $days, string $note): int
    {
        $key = $employee->id.':'.$type->id.':'.$date->toDateString();
        if (LeaveBalanceEntry::where('grant_key', $key)->exists()) {
            return 0;
        }

        try {
            DB::transaction(fn () => LeaveBalanceEntry::create([
                'employee_id' => $employee->id, 'leave_type_id' => $type->id, 'kind' => LeaveBalanceEntry::GRANT,
                'grant_key' => $key, 'days' => $days, 'date' => $date, 'expires_on' => $expires, 'note' => $note,
            ]));
        } catch (UniqueConstraintViolationException) {
            return 0;   // the other run was faster
        }

        return 1;
    }

    /**
     * Grants valid on $date (given by then, not yet expired), with what is left of each,
     * the one that expires first first.
     *
     * @return Collection<int, LeaveBalanceEntry> each with ->left
     */
    public function grants(int $employeeId, int $typeId, string $date): Collection
    {
        return LeaveBalanceEntry::query()
            ->where('employee_id', $employeeId)->where('leave_type_id', $typeId)
            ->whereNull('grant_id')->where('days', '>', 0)
            ->where('date', '<=', $date)
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>', $date))
            ->withSum('movements', 'days')
            ->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('date')->orderBy('id')
            ->get()
            ->each(function (LeaveBalanceEntry $g) {
                $g->setAttribute('left', round($g->days + (float) $g->getAttribute('movements_sum_days'), 1));
            })
            ->filter(fn (LeaveBalanceEntry $g) => $g->getAttribute('left') > 0)
            ->values();
    }

    /**
     * Balances for a page of employees in a few queries: annual leave and long rest left on
     * $date, the first expiry date, and days waiting for approval.
     *
     * @param  list<int>  $employeeIds
     * @return array<int, array{annual: float, long_rest: float, expires: ?string, pending: float, long_rest_pending: float}>
     */
    public function overview(array $employeeIds, string $date): array
    {
        $annual = LeaveType::byCode(LeaveType::ANNUAL)->id;
        $longRest = LeaveType::byCode(LeaveType::LONG_REST)->id;
        /** @var array<int, array{annual: float, long_rest: float, expires: ?string, pending: float, long_rest_pending: float}> $out */
        $out = [];
        foreach ($employeeIds as $id) {
            $out[$id] = ['annual' => 0.0, 'long_rest' => 0.0, 'expires' => null, 'pending' => 0.0, 'long_rest_pending' => 0.0];
        }

        $grants = LeaveBalanceEntry::query()
            ->whereIn('employee_id', $employeeIds)->whereIn('leave_type_id', [$annual, $longRest])
            ->whereNull('grant_id')->where('days', '>', 0)->where('date', '<=', $date)
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>', $date))
            ->withSum('movements', 'days')
            ->get(['id', 'employee_id', 'leave_type_id', 'days', 'expires_on']);

        foreach ($grants as $g) {
            $left = round($g->days + (float) $g->getAttribute('movements_sum_days'), 1);
            if ($left <= 0 || ! isset($out[$g->employee_id])) {
                continue;
            }
            $row = $out[$g->employee_id];
            if ($g->leave_type_id === $annual) {
                $row['annual'] = round($row['annual'] + $left, 1);
                $expires = $g->expires_on?->toDateString();
                if ($expires !== null && ($row['expires'] === null || $expires < $row['expires'])) {
                    $row['expires'] = $expires;
                }
            } else {
                $row['long_rest'] = round($row['long_rest'] + $left, 1);
            }
            $out[$g->employee_id] = $row;
        }

        $pending = LeaveRequest::whereIn('employee_id', $employeeIds)->where('status', LeaveRequest::PENDING)
            ->whereIn('leave_type_id', [$annual, $longRest])
            ->selectRaw('employee_id, leave_type_id, sum(days) as total')->groupBy('employee_id', 'leave_type_id')->toBase()->get();
        foreach ($pending as $r) {
            if (isset($out[(int) $r->employee_id])) {
                $out[(int) $r->employee_id][(int) $r->leave_type_id === $annual ? 'pending' : 'long_rest_pending'] = round((float) $r->total, 1);
            }
        }

        return $out;
    }

    /** Days that can still be taken on $date (approved leave already subtracted). */
    public function available(int $employeeId, int $typeId, string $date): float
    {
        return round((float) $this->grants($employeeId, $typeId, $date)->sum('left'), 1);
    }

    /** Days asked for in requests still waiting for approval. */
    public function pendingDays(int $employeeId, int $typeId, ?int $exceptRequestId = null): float
    {
        return round((float) LeaveRequest::where('employee_id', $employeeId)->where('leave_type_id', $typeId)
            ->where('status', LeaveRequest::PENDING)
            ->when($exceptRequestId, fn ($q) => $q->whereKeyNot($exceptRequestId))
            ->sum('days'), 1);
    }

    /** Take an approved request's days from the grants valid on its first day. */
    public function charge(LeaveRequest $request, ?User $by): void
    {
        $this->take($request->employee_id, $request->leave_type_id, $request->start_date->toDateString(), $request->days,
            LeaveBalanceEntry::USE, $request->id, $by, "{$request->start_date->format('d M Y')}: {$request->days} days");
    }

    /**
     * Long rest taken: no annual leave in that year (Pasal 118(4)). What is left of the annual
     * grant valid on the first day of the long rest is forfeited; a cancel gives it back.
     */
    public function forfeitAnnualFor(LeaveRequest $longRest, ?User $by): void
    {
        $annual = LeaveType::byCode(LeaveType::ANNUAL);
        foreach ($this->grants($longRest->employee_id, $annual->id, $longRest->start_date->toDateString()) as $grant) {
            LeaveBalanceEntry::create([
                'employee_id' => $longRest->employee_id, 'leave_type_id' => $annual->id, 'grant_id' => $grant->id,
                'leave_request_id' => $longRest->id, 'kind' => LeaveBalanceEntry::FORFEIT, 'days' => -$grant->getAttribute('left'),
                'date' => $longRest->start_date, 'note' => 'Long rest taken: no annual leave this year (Pasal 118(4))',
                'user_id' => $by?->id,
            ]);
        }
    }

    /** Give back everything a request took (its days and any forfeit), to the same grants. */
    public function reverse(LeaveRequest $request, ?User $by, string $note): void
    {
        $entries = LeaveBalanceEntry::where('leave_request_id', $request->id)
            ->whereIn('kind', [LeaveBalanceEntry::USE, LeaveBalanceEntry::FORFEIT])->get();

        foreach ($entries as $e) {
            LeaveBalanceEntry::create([
                'employee_id' => $e->employee_id, 'leave_type_id' => $e->leave_type_id, 'grant_id' => $e->grant_id,
                'leave_request_id' => $request->id, 'kind' => LeaveBalanceEntry::REFUND, 'days' => -$e->days,
                'date' => today(), 'note' => $note, 'user_id' => $by?->id,
            ]);
        }
    }

    /**
     * HR correction. Plus: extra days with the normal expiry. Minus: taken from the grants
     * like a use. Never below zero.
     */
    public function adjust(Employee $employee, LeaveType $type, float $days, string $note, User $by): void
    {
        DB::transaction(function () use ($employee, $type, $days, $note, $by) {
            $this->lock($employee->id);   // like approvals: two changes can't spend the same days
            $this->adjustLocked($employee, $type, $days, $note, $by);
        });
    }

    private function adjustLocked(Employee $employee, LeaveType $type, float $days, string $note, User $by): void
    {
        $days = round($days, 1);
        if ($days > 0) {
            LeaveBalanceEntry::create([
                'employee_id' => $employee->id, 'leave_type_id' => $type->id, 'kind' => LeaveBalanceEntry::ADJUST,
                'days' => $days, 'date' => today(),
                'expires_on' => $this->expiryMonths() ? today()->addMonthsNoOverflow($this->expiryMonths()) : null,
                'note' => $note, 'user_id' => $by->id,
            ]);
        } elseif ($days < 0) {
            $this->take($employee->id, $type->id, today()->toDateString(), -$days, LeaveBalanceEntry::ADJUST, null, $by, $note);
        }
    }

    /**
     * Take days from the grants valid on $date, the one that expires first first. Checks the
     * total before writing anything, and writes all parts or none.
     */
    private function take(int $employeeId, int $typeId, string $date, float $days, string $kind, ?int $requestId, ?User $by, string $note): void
    {
        $need = round($days, 1);
        $grants = $this->grants($employeeId, $typeId, $date);
        $short = round($need - (float) $grants->sum('left'), 1);
        if ($short > 0) {
            throw new RuntimeException("Not enough leave balance: {$short} days short.");
        }

        DB::transaction(fn () => $this->takeFrom($grants, $employeeId, $typeId, $date, $need, $kind, $requestId, $by, $note));
    }

    /** @param  Collection<int, LeaveBalanceEntry>  $grants */
    private function takeFrom(Collection $grants, int $employeeId, int $typeId, string $date, float $need, string $kind, ?int $requestId, ?User $by, string $note): void
    {
        foreach ($grants as $grant) {
            if ($need <= 0) {
                break;
            }
            $part = min($need, $grant->getAttribute('left'));
            LeaveBalanceEntry::create([
                'employee_id' => $employeeId, 'leave_type_id' => $typeId, 'grant_id' => $grant->id,
                'leave_request_id' => $requestId, 'kind' => $kind, 'days' => -$part,
                'date' => $date, 'note' => $note, 'user_id' => $by?->id,
            ]);
            $need = round($need - $part, 1);
        }
    }

    /**
     * Balance overview for one employee on $date: what's left, what's waiting for approval,
     * and when the next days come or the current ones expire.
     *
     * @return array<string, array{available: float, pending: float, next_grant: ?CarbonImmutable, expires: ?CarbonImmutable}>
     */
    public function summary(Employee $employee, CarbonImmutable $date): array
    {
        $out = [];
        foreach ([LeaveType::ANNUAL, LeaveType::LONG_REST] as $code) {
            $type = LeaveType::byCode($code);
            $grants = $this->grants($employee->id, $type->id, $date->toDateString());
            $next = $code === LeaveType::ANNUAL
                ? $this->nextAnniversary($employee, $date)
                : $this->nextLongRestDate($employee, $date->addDay());
            $out[$code] = [
                'available' => round((float) $grants->sum('left'), 1),
                'pending' => $this->pendingDays($employee->id, $type->id),
                'next_grant' => $employee->end_date && $next->gt($employee->end_date) ? null : $next,
                'expires' => $grants->first()?->expires_on,
            ];
        }

        return $out;
    }

    private function nextAnniversary(Employee $employee, CarbonImmutable $after): CarbonImmutable
    {
        $years = max(1, $employee->join_date->diffInYears($after) + 1);
        $date = $employee->join_date->addYearsNoOverflow((int) $years);

        return $date->lte($after) ? $employee->join_date->addYearsNoOverflow((int) $years + 1) : $date;
    }

    /** Lock the employee's row so two approvals can't spend the same days. */
    public function lock(int $employeeId): void
    {
        DB::table('employees')->where('id', $employeeId)->lockForUpdate()->first();
    }
}
