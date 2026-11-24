<?php

namespace App\Services;

use App\Models\PayrollRun;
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

    /** Why something inside a closed month can't change, and what to do instead. */
    public static function refusal(PayrollRun $run, string $what): string
    {
        return "{$run->month->format('F Y')}'s payroll is ".strtolower($run->statusLabel()).", so {$what} can't change any more. "
            .($run->isPaid() ? 'Correct the pay with an item in the next month.' : 'An admin can unlock it first.');
    }
}
