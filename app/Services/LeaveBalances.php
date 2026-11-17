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
use Illuminate\Support\Facades\Cache;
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

        // Never back-fill years from before the system tracked someone: when leave never expires
        // (HRIS_LEAVE_EXPIRY_MONTHS=0), a 2010 joiner would otherwise get 16 years at once. Their
        // first grant is the latest year only; older days come in as an opening balance (Correct).
        // Once they have a grant, every later year is given, even after a long gap in runs.
        $from = 0;
        if ($this->expiryMonths() === 0) {
            $first = LeaveBalanceEntry::where('employee_id', $employee->id)->where('leave_type_id', $annual->id)
                ->where('kind', LeaveBalanceEntry::GRANT)->whereNotNull('grant_key')->min('date');
            $from = $this->yearsOfServiceOn($employee, $first
                ? CarbonImmutable::parse(substr((string) $first, 0, 10))
                : ($employee->end_date && $employee->end_date->lt($today) ? $employee->end_date : $today));
        }

        for ($years = 1; ; $years++) {
            $anniversary = $employee->join_date->addYearsNoOverflow($years);
            if ($anniversary->gt($today) || ($employee->end_date && $anniversary->gt($employee->end_date))) {
                break;
            }
            $expires = $this->expiryFor($employee, $years);
            if (($expires && $expires->lte($today)) || $years < $from) {
                continue;   // already expired, or from before the system was used
            }

            $created += $this->grantOnce($employee, $annual, $anniversary, $expires, $this->annualDays(), "Year {$years} annual leave");

            if ($years % 5 === 0 && ($longRestFrom === null || $anniversary->toDateString() >= $longRestFrom)) {
                $created += $this->grantOnce($employee, $longRest, $anniversary, $expires, 30, "{$years} years of service");
            }
        }

        return $created;
    }

    /**
     * Counted from the join date, not from the (clamped) anniversary: someone who joined on
     * 29 Feb has a grant dated 28 Feb 2027 that must last until the next one on 29 Feb 2028.
     */
    private function expiryFor(Employee $employee, int $years): ?CarbonImmutable
    {
        return $this->expiryMonths() ? $employee->join_date->addMonthsNoOverflow(12 * $years + $this->expiryMonths()) : null;
    }

    /** Completed years of service on $date (29 Feb joiners complete a year on 28 Feb). */
    private function yearsOfServiceOn(Employee $employee, CarbonImmutable $date): int
    {
        $years = 0;
        while ($employee->join_date->addYearsNoOverflow($years + 1)->lte($date)) {
            $years++;
        }

        return $years;
    }

    private function grantKey(int $employeeId, int $typeId, CarbonImmutable $date): string
    {
        return $employeeId.':'.$typeId.':'.$date->toDateString();
    }

    /** The nightly run (hris:grant-leave): every grant due today for everyone who may need one. */
    public function grantAllDue(CarbonImmutable $today): int
    {
        $created = 0;
        Employee::query()
            // A day of slack for 29 Feb joiners, whose anniversary is 28 Feb (grantDue decides exactly).
            ->whereDate('join_date', '<=', $today->subYear()->addDay()->toDateString())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today->subMonths(24)->toDateString()))
            ->orderBy('id')
            ->chunkById(200, function ($employees) use ($today, &$created) {
                foreach ($employees as $employee) {
                    $created += $this->grantDue($employee, $today);
                }
            });

        return $created;
    }

    /**
     * Grants must not depend on a scheduler being set up (a laptop demo has none). The first
     * leave page visit of the day runs what the nightly job would have done; when the job does
     * run, this finds nothing to do.
     */
    public function catchUp(): void
    {
        $today = today()->toImmutable();
        if (Cache::add('leave-grants-ran:'.$today->toDateString(), true, $today->endOfDay())) {
            $this->grantAllDue($today);
        }
    }

    /**
     * After the join date or the last working day changes: move each automatic grant to its
     * anniversary under the new dates (year 3 stays year 3, with everything taken from it),
     * remove grants that no longer exist, and give any that are now due. A grant that would
     * disappear but was already used stops the change: that leave must be cancelled first.
     *
     * @throws RuntimeException
     */
    public function rebuildGrants(Employee $employee, CarbonImmutable $oldJoin): void
    {
        DB::transaction(function () use ($employee, $oldJoin) {
            $this->lock($employee->id);
            $today = today()->toImmutable();
            $longRest = LeaveType::byCode(LeaveType::LONG_REST)->id;
            $longRestFrom = $this->longRestFrom();

            $grants = LeaveBalanceEntry::where('employee_id', $employee->id)->where('kind', LeaveBalanceEntry::GRANT)
                ->whereNotNull('grant_key')->withCount('movements')->get();
            // Free the keys first: moving year 1 onto year 2's old date must not collide.
            LeaveBalanceEntry::whereKey($grants->modelKeys())->update(['grant_key' => null]);

            foreach ($grants as $g) {
                $years = (int) round($oldJoin->diffInMonths($g->date) / 12);
                $date = $employee->join_date->addYearsNoOverflow($years);
                $keep = $years >= 1 && $date->lte($today) && (! $employee->end_date || $date->lte($employee->end_date))
                    && ($g->leave_type_id !== $longRest || $longRestFrom === null || $date->toDateString() >= $longRestFrom);

                if (! $keep) {
                    if ($g->movements_count > 0) {
                        $what = $g->leave_type_id === $longRest ? 'long rest' : 'annual leave';
                        throw new RuntimeException("Year {$years} {$what} (given on {$g->date->format('d M Y')}) has already been used and wouldn't exist with these dates. Cancel that leave first.");
                    }
                    $g->delete();

                    continue;
                }

                $g->update(['date' => $date, 'expires_on' => $this->expiryFor($employee, $years),
                    'grant_key' => $this->grantKey($employee->id, $g->leave_type_id, $date)]);
            }

            $this->grantDue($employee, $today);
        });
    }

    /**
     * The unique grant_key makes a grant impossible to give twice, even when two grant runs
     * overlap (a manual run during the nightly one, or two servers).
     */
    private function grantOnce(Employee $employee, LeaveType $type, CarbonImmutable $date, ?CarbonImmutable $expires, int $days, string $note): int
    {
        $key = $this->grantKey($employee->id, $type->id, $date);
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
     * Long rest taken: no annual leave in that year (Pasal 118(4)). "That year" is the leave
     * year of the long rest: what is left of the annual grant from the same anniversary is
     * forfeited. Older years' days and HR's added days stay. A cancel gives it back.
     */
    public function forfeitAnnualFor(LeaveRequest $longRest, ?User $by): void
    {
        $annual = LeaveType::byCode(LeaveType::ANNUAL);
        $start = $longRest->start_date->toDateString();
        $usedId = LeaveBalanceEntry::where('leave_request_id', $longRest->id)
            ->where('kind', LeaveBalanceEntry::USE)->orderBy('id')->value('grant_id');
        $used = $usedId ? LeaveBalanceEntry::whereKey((int) $usedId)->first() : null;
        $year = $used?->kind === LeaveBalanceEntry::GRANT
            ? $used->date->toDateString()
            : LeaveBalanceEntry::where('employee_id', $longRest->employee_id)->where('leave_type_id', $annual->id)
                ->where('kind', LeaveBalanceEntry::GRANT)->where('date', '<=', $start)->max('date');
        $year = $year ? substr((string) $year, 0, 10) : null;

        foreach ($this->grants($longRest->employee_id, $annual->id, $start) as $grant) {
            if ($grant->kind !== LeaveBalanceEntry::GRANT || $grant->date->toDateString() !== $year) {
                continue;
            }
            LeaveBalanceEntry::create([
                'employee_id' => $longRest->employee_id, 'leave_type_id' => $annual->id, 'grant_id' => $grant->id,
                'leave_request_id' => $longRest->id, 'kind' => LeaveBalanceEntry::FORFEIT, 'days' => -$grant->getAttribute('left'),
                'date' => $longRest->start_date, 'note' => 'Long rest taken: no annual leave this year (Pasal 118(4))',
                'user_id' => $by?->id,
            ]);
        }
    }

    /**
     * Give back everything a request still holds (its days and any forfeit), to the same
     * grants. Net per grant, so a request that was already partly given back (recounted after a
     * new holiday) isn't refunded twice.
     */
    public function reverse(LeaveRequest $request, ?User $by, string $note): void
    {
        foreach ($this->heldBy($request) as $row) {
            if ($row['days'] > 0) {
                $this->giveBack($row['grant_id'], $request, $row['type_id'], $row['days'], $by, $note);
            }
        }
    }

    /**
     * An approved request now counts $newDays (a holiday was added or removed inside it): take
     * the extra days, or give back the difference. Throws when there aren't enough days.
     */
    public function changeDays(LeaveRequest $request, float $newDays, ?User $by, string $note): void
    {
        $diff = round($newDays - $request->days, 1);
        if ($diff > 0) {
            $this->take($request->employee_id, $request->leave_type_id, $request->start_date->toDateString(), $diff,
                LeaveBalanceEntry::USE, $request->id, $by, $note);
        }
        foreach (array_reverse($this->heldBy($request)) as $row) {   // the last grant taken from first
            if ($diff >= 0) {
                break;
            }
            if ($row['type_id'] !== $request->leave_type_id || $row['days'] <= 0) {
                continue;
            }
            $part = min(-$diff, $row['days']);
            $this->giveBack($row['grant_id'], $request, $row['type_id'], $part, $by, $note);
            $diff = round($diff + $part, 1);
        }
    }

    /**
     * What a request still holds, per grant: days taken (or forfeited) minus days given back.
     *
     * @return array<int, array{grant_id: int, type_id: int, days: float}>
     */
    private function heldBy(LeaveRequest $request): array
    {
        return LeaveBalanceEntry::where('leave_request_id', $request->id)->whereNotNull('grant_id')
            ->selectRaw('grant_id, leave_type_id, sum(days) as total')->groupBy('grant_id', 'leave_type_id')->orderBy('grant_id')
            ->toBase()->get()
            ->map(fn ($r) => ['grant_id' => (int) $r->grant_id, 'type_id' => (int) $r->leave_type_id, 'days' => round(-(float) $r->total, 1)])
            ->values()->all();
    }

    /**
     * Days going back to a grant. In a long-rest year (Pasal 118(4)) annual days given back to
     * that year's forfeited grant stay forfeited: cancelling earlier annual leave mustn't make
     * annual leave bookable again. They're tied to the long rest, so cancelling it frees them.
     */
    private function giveBack(int $grantId, LeaveRequest $request, int $typeId, float $days, ?User $by, string $note): void
    {
        LeaveBalanceEntry::create([
            'employee_id' => $request->employee_id, 'leave_type_id' => $typeId, 'grant_id' => $grantId,
            'leave_request_id' => $request->id, 'kind' => LeaveBalanceEntry::REFUND, 'days' => $days,
            'date' => today(), 'note' => $note, 'user_id' => $by?->id,
        ]);

        if ($typeId !== LeaveType::byCode(LeaveType::ANNUAL)->id) {
            return;
        }
        $longRestId = LeaveBalanceEntry::where('grant_id', $grantId)->where('kind', LeaveBalanceEntry::FORFEIT)
            ->where('leave_request_id', '!=', $request->id)
            ->whereIn('leave_request_id', LeaveRequest::select('id')->where('status', LeaveRequest::APPROVED))
            ->value('leave_request_id');
        if ($longRestId) {
            LeaveBalanceEntry::create([
                'employee_id' => $request->employee_id, 'leave_type_id' => $typeId, 'grant_id' => $grantId,
                'leave_request_id' => $longRestId, 'kind' => LeaveBalanceEntry::FORFEIT, 'days' => -$days,
                'date' => today(), 'note' => 'Given back in a long-rest year: stays forfeited (Pasal 118(4))', 'user_id' => $by?->id,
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
            $available = $this->available($employee->id, $type->id, today()->toDateString());
            $pending = $this->pendingDays($employee->id, $type->id);
            $after = round($available + $days, 1);
            if ($after < 0) {
                throw new RuntimeException("The balance can't go below zero: only {$this->num($available)} left.");
            }
            if ($after < $pending) {
                throw new RuntimeException("{$this->num($pending)} days are waiting for approval and only {$this->num($after)} would be left for them. "
                    .'Reject or cancel one of those requests first, or take away at most '.$this->num(max(0, $available - $pending)).'.');
            }
            $this->take($employee->id, $type->id, today()->toDateString(), -$days, LeaveBalanceEntry::ADJUST, null, $by, $note);
        }
    }

    private function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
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
