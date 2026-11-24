<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Payslip;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Which months are closed for payroll: their run is locked or paid, so the payslips are final
 * (docs/research/17). Attendance, leave and holidays inside a closed month can't change any
 * more, or the records would no longer match what was paid. Overtime approved late is the
 * exception: it is paid in the next open month (OvertimeReport::late).
 *
 * Not cached: a month can be locked between two checks in the same request (and in a test).
 * Callers that check many rows load closedMonths() once.
 */
class PayrollPeriods
{
    /** @return array<string, PayrollRun> 'Y-m' => the locked or paid run */
    public function closedMonths(): array
    {
        return PayrollRun::where('status', '!=', PayrollRun::DRAFT)->orderBy('month')->get()
            ->keyBy(fn (PayrollRun $r) => $r->month->format('Y-m'))->all();
    }

    /** The locked or paid run of the first closed month from $from to $to, if any. */
    public function firstClosed(CarbonInterface|string $from, CarbonInterface|string|null $to = null): ?PayrollRun
    {
        $from = CarbonImmutable::parse($from)->startOfMonth();
        $to = CarbonImmutable::parse($to ?? $from)->startOfMonth();

        return PayrollRun::where('status', '!=', PayrollRun::DRAFT)
            ->whereBetween('month', [$from->toDateString(), $to->toDateString()])->orderBy('month')->first();
    }

    /**
     * Why a last working day can't be set to $newEnd (null = still employed), or null when it can
     * (docs/research/17 §3):
     *  - once the final pay is on a locked or paid run (the exit month's own yearly tax, or a final
     *    settlement), the date can't move or be cleared: rehiring is a new employee record;
     *  - it can't be before a later month already locked or paid to the person;
     *  - in a locked (not paid) month an admin unlocks it first; in a paid month the next open
     *    month settles it.
     */
    public function lastDayProblem(Employee $e, ?string $newEnd): ?string
    {
        if ($newEnd === ($e->end_date?->toDateString())) {
            return null;
        }
        $slips = Payslip::with('run:id,month,status')->where('employee_id', $e->id)
            ->whereHas('run', fn ($q) => $q->where('status', '!=', PayrollRun::DRAFT))->get(['id', 'payroll_run_id', 'tax_method', 'settlement_for', 'notes']);
        $final = $slips->first(fn (Payslip $p) => $p->settlement_for !== null
            || ($p->tax_method === 'annual' && (($p->notes['exit'] ?? false) || $p->run->month->month !== 12)));
        if ($final && $e->end_date) {
            return "{$e->name}'s final pay is on {$final->run->month->format('F Y')}'s payroll, which is {$final->run->statusWord()}: "
                .'the last working day can\'t change any more. To hire them again, add them as a new employee.';
        }
        if ($newEnd === null) {
            return null;
        }
        $month = CarbonImmutable::parse($newEnd)->startOfMonth();
        $later = $slips->filter(fn (Payslip $p) => $p->run->month->gt($month))->sortByDesc(fn (Payslip $p) => $p->run->month)->first();
        if ($later) {
            return "{$e->name} is on {$later->run->month->format('F Y')}'s payroll, which is {$later->run->statusWord()}: "
                ."the last working day can't be before {$later->run->month->format('j M Y')}.";
        }
        $same = $slips->first(fn (Payslip $p) => $p->run->month->eq($month));
        if ($same && $same->run->isLocked()) {
            return "{$month->format('F Y')}'s payroll is locked: an admin must unlock it first, so the final pay is worked out in that month.";
        }

        return null;
    }

    /** Why something inside a closed month can't change, and what to do instead. */
    public static function refusal(PayrollRun $run, string $what): string
    {
        return "{$run->month->format('F Y')}'s payroll is ".strtolower($run->statusLabel()).", so {$what} can't change any more. "
            .($run->isPaid() ? 'Correct the pay with an item in the next month.' : 'An admin can unlock it first.');
    }
}
