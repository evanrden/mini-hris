<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Models\TaxOpeningBalance;
use App\Models\User;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * A month's payroll run (docs/research/16 §8):
 *   draft  -> calculated as often as needed; attendance, leave and overtime changes flow in;
 *   locked -> calculated one last time and frozen; payslips are final;
 *   paid   -> the money went out. Never unlocked: a mistake is fixed in the next month.
 * Only an admin can unlock a locked run, with a reason, and only while no later month of the
 * same year is locked (its yearly tax used this month's numbers).
 */
class PayrollService
{
    public function __construct(private PayrollCalculator $calculator) {}

    public function runFor(CarbonImmutable $month): PayrollRun
    {
        return PayrollRun::firstOrCreate(['month' => $month->startOfMonth()->toDateString()], ['status' => PayrollRun::DRAFT]);
    }

    /** (Re)calculate every payslip of a draft run. */
    public function calculate(CarbonImmutable $month, User $by): PayrollRun
    {
        return DB::transaction(function () use ($month, $by) {
            $run = $this->runFor($month);
            $run = PayrollRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            $this->mustBeDraft($run, 'recalculated');

            try {
                $results = $this->calculator->forMonth($run->month);
            } catch (LogicException $e) {
                // A rate the law changes on a date we don't know yet (the JP cap each March),
                // or a setting with a typo: tell HR instead of a server error.
                throw ValidationException::withMessages(['run' => $e->getMessage()]);
            }
            $run->payslips()->delete();   // lines go with them (cascade)
            $this->write($run, $results);

            $run->calculated_by = $by->id;
            $run->calculated_at = now();
            $run->log($by, 'Calculated', count($results).' '.str('payslip')->plural(count($results)));
            $run->save();

            return $run;
        });
    }

    /**
     * Write the payslips and their lines in chunks, not one INSERT per row: at 1,000 employees
     * that is about 30 statements instead of 13,000 (review 7, data M2). Rows are grouped by the
     * columns they set, because a bulk insert needs every row of a statement to have the same
     * ones (a settlement payslip has `settlement_for`, a normal one doesn't).
     *
     * @param  array<int, array{payslip: array<string, mixed>, lines: list<array<string, mixed>>}>  $results
     */
    private function write(PayrollRun $run, array $results): void
    {
        $now = now();
        $rows = [];
        foreach ($results as $employeeId => $result) {
            $payslip = $run->payslips()->make(['employee_id' => $employeeId] + $result['payslip']);
            $payslip->created_at = $payslip->updated_at = $now;
            $rows[] = $payslip->getAttributes();   // casts applied (notes as JSON, the bank account encrypted)
        }
        self::insertRows(Payslip::query(), $rows, 200);

        $ids = $run->payslips()->pluck('id', 'employee_id');
        $lines = [];
        foreach ($results as $employeeId => $result) {
            foreach ($result['lines'] as $i => $line) {
                $lines[] = (new PayslipLine($line + ['payslip_id' => $ids[$employeeId], 'position' => $i]))->getAttributes();
            }
        }
        self::insertRows(PayslipLine::query(), $lines, 500);
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @param  list<array<string, mixed>>  $rows
     * @param  int<1, max>  $chunk
     */
    private static function insertRows(Builder $query, array $rows, int $chunk): void
    {
        $groups = [];
        foreach ($rows as $row) {
            $keys = array_keys($row);
            sort($keys);
            $groups[implode(',', $keys)][] = $row;
        }
        foreach ($groups as $group) {
            foreach (array_chunk($group, $chunk) as $part) {
                $query->clone()->insert($part);
            }
        }
    }

    /** Calculate one last time and freeze the payslips. Earlier months of the year go first. */
    public function lock(PayrollRun $run, User $by): PayrollRun
    {
        $this->mustBeDraft($run, 'locked');
        // Not before the month's last working day is over: absences after the lock would be
        // lost (the next month only reads its own days).
        if (today()->lt($run->lockableFrom())) {
            $last = $run->lockableFrom()->subDay();
            while (! WorkTime::isWorkingDay($last) && $last->gt($run->month)) {
                $last = $last->subDay();
            }
            throw ValidationException::withMessages(['run' => "{$run->month->format('F Y')} can be locked from {$run->lockableFrom()->format('j M Y')}, "
                ."after its last working day ({$last->format('j M')}), so every absent day is counted."]);
        }
        // Months lock in order from the first payroll here, with none skipped, also across a new
        // year: the yearly tax adds them up, and late overtime and final settlements go to the
        // first open month. The month before must be locked (it was checked the same way).
        if (PayrollRun::where('month', '<', $run->month->toDateString())->exists()) {
            $m = $run->month->subMonth();
            $earlier = PayrollRun::where('month', $m->toDateString())->first();
            if (! $earlier || $earlier->isDraft()) {
                throw ValidationException::withMessages(['run' => "Lock {$m->format('F Y')} first".($earlier ? '' : ' (calculate it)')
                    .': months are locked in order, because the yearly tax adds them up.']);
            }
        }

        return DB::transaction(function () use ($run, $by) {
            $run = $this->calculate($run->month, $by);
            // A "tax before Mini HRIS" record covering this month would count it twice.
            $covered = TaxOpeningBalance::with('employee:id,name')->where('year', $run->month->year)->where('from_month', '<=', $run->month->month)
                ->where('to_month', '>=', $run->month->month)->whereIn('employee_id', $run->payslips()->select('employee_id'))->first();
            if ($covered) {
                throw ValidationException::withMessages(['run' => "{$covered->employee->name}'s tax before Mini HRIS ({$covered->period()}) covers "
                    ."{$run->month->format('F')}: shorten it first, or the yearly tax counts the month twice."]);
            }
            // The overtime on these payslips is paid by this run: it can't be cancelled, and it
            // isn't paid again as late overtime in a later month.
            $ids = [];
            foreach ($run->payslips()->get(['id', 'notes']) as $p) {
                array_push($ids, ...array_map('intval', $p->notes['overtime_ids'] ?? []));
            }
            foreach (array_chunk($ids, 1000) as $chunk) {
                OvertimeRequest::whereIn('id', $chunk)->whereNull('payroll_run_id')->update(['payroll_run_id' => $run->id]);
            }
            $run->status = PayrollRun::LOCKED;
            $run->locked_by = $by->id;
            $run->locked_at = now();
            $run->log($by, 'Locked');
            $run->save();

            return $run;
        });
    }

    public function unlock(PayrollRun $run, User $by, string $reason): PayrollRun
    {
        if ($by->role !== Role::Admin) {
            throw ValidationException::withMessages(['run' => 'Only an admin can unlock a payroll run.']);
        }
        if (! $run->isLocked()) {
            throw ValidationException::withMessages(['run' => $run->isPaid()
                ? 'This run is paid and can no longer be unlocked. Fix a mistake with an item in the next month.'
                : 'This run is not locked.']);
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Give the reason for unlocking (at least 5 characters).']);
        }
        // Any later locked month (also in the next year) was worked out on top of this one: its
        // yearly tax, late overtime and final settlements.
        $later = PayrollRun::where('status', '!=', PayrollRun::DRAFT)->where('month', '>', $run->month->toDateString())
            ->orderByDesc('month')->first();
        if ($later) {
            throw ValidationException::withMessages(['run' => "{$later->month->format('F Y')} is {$later->statusWord()} and was worked out on top of this month. Unlock that first."]);
        }

        return DB::transaction(function () use ($run, $by, $reason) {
            OvertimeRequest::where('payroll_run_id', $run->id)->update(['payroll_run_id' => null]);   // paid again on relock
            $run->status = PayrollRun::DRAFT;
            $run->locked_by = null;
            $run->locked_at = null;
            $run->log($by, 'Unlocked', mb_substr($reason, 0, 300));
            $run->save();

            return $run;
        });
    }

    public function markPaid(PayrollRun $run, User $by, string $payDate): PayrollRun
    {
        if (! $run->isLocked()) {
            throw ValidationException::withMessages(['run' => 'Lock the run before marking it paid.']);
        }
        $date = CarbonImmutable::parse($payDate)->startOfDay();
        if ($date->lt($run->month) || $date->gt(today())) {
            throw ValidationException::withMessages(['payDate' => "Enter the day the money went out: from {$run->month->format('j M Y')} up to today."]);
        }
        $run->status = PayrollRun::PAID;
        $run->pay_date = $date->toDateString();
        $run->paid_by = $by->id;
        $run->paid_at = now();
        $run->log($by, 'Marked paid', 'Pay date '.$date->format('j M Y'));
        $run->save();

        return $run;
    }

    /**
     * Add a one-off item (THR, bonus, other income, a Pasal 63 deduction, or "don't deduct the
     * absent days") for a person and month whose run is still open.
     *
     * @param  array{employee_id: int, type: string, amount?: int, deduction_kind?: ?string, note: string}  $data
     */
    public function addItem(CarbonImmutable $month, array $data, User $by): PayrollItem
    {
        $month = $month->startOfMonth();
        $run = PayrollRun::where('month', $month->toDateString())->first();
        if ($run && ! $run->isDraft()) {
            throw ValidationException::withMessages(['item' => "{$month->format('F Y')} is {$run->statusWord()}: add it to the next month instead."]);
        }
        $type = $data['type'];
        if (! isset(PayrollItem::TYPES[$type])) {
            throw ValidationException::withMessages(['type' => 'Choose what kind of item this is.']);
        }
        $employee = Employee::whereKey((int) $data['employee_id'])->firstOrFail();
        if ($employee->join_date->gt($month->endOfMonth()) || ($employee->end_date && $employee->end_date->lt($month))) {
            throw ValidationException::withMessages(['employee_id' => "{$employee->name} isn't employed in {$month->format('F Y')}."]);
        }
        $amount = $type === 'waive_absence' ? 0 : (int) ($data['amount'] ?? 0);
        if ($type !== 'waive_absence' && $amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above 0.']);
        }
        $kind = $type === 'deduction' ? ($data['deduction_kind'] ?? null) : null;
        if ($type === 'deduction' && ! isset(PayrollItem::DEDUCTION_KINDS[(string) $kind])) {
            throw ValidationException::withMessages(['deduction_kind' => 'Only the deductions PP 36/2021 Pasal 63 allows: choose one.']);
        }
        $note = trim($data['note']);
        if (mb_strlen($note) < 3) {
            throw ValidationException::withMessages(['note' => $type === 'deduction'
                ? 'Write what it is for, and for rent or a loan the written agreement (PP 36/2021 Pasal 63(3)).'
                : 'Write what it is for.']);
        }
        if ($type === 'waive_absence' && PayrollItem::where('employee_id', $employee->id)->where('month', $month->toDateString())->where('type', 'waive_absence')->exists()) {
            throw ValidationException::withMessages(['type' => 'Absent days are already not deducted for this person this month.']);
        }

        return PayrollItem::create(['employee_id' => $employee->id, 'month' => $month->toDateString(), 'type' => $type,
            'deduction_kind' => $kind, 'amount' => $amount, 'note' => mb_substr($note, 0, 300), 'created_by' => $by->id]);
    }

    public function removeItem(PayrollItem $item): void
    {
        $run = PayrollRun::where('month', $item->month->toDateString())->first();
        if ($run && ! $run->isDraft()) {
            throw ValidationException::withMessages(['item' => "{$item->month->format('F Y')} is {$run->statusWord()}: the item is on a final payslip."]);
        }
        $item->delete();
    }

    private function mustBeDraft(PayrollRun $run, string $what): void
    {
        if (! $run->isDraft()) {
            throw ValidationException::withMessages(['run' => "{$run->month->format('F Y')} is {$run->statusWord()} and can't be {$what}."]);
        }
    }
}
