<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Services\LeaveBalances;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Gives leave that is due: 12 days of annual leave on each work anniversary, and 30 days of
 * long rest every 5 years. Runs every morning (routes/console.php) and can be run by hand;
 * nothing is ever given twice.
 */
#[Signature('hris:grant-leave')]
#[Description('Give annual leave and long rest that are due (work anniversaries)')]
class GrantLeave extends Command
{
    public function handle(LeaveBalances $balances): int
    {
        $today = today()->toImmutable();
        $created = 0;

        Employee::query()
            ->whereDate('join_date', '<=', $today->subYear()->toDateString())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today->subMonths(24)->toDateString()))
            ->orderBy('id')
            ->chunkById(200, function ($employees) use ($balances, $today, &$created) {
                foreach ($employees as $employee) {
                    $created += $balances->grantDue($employee, $today);
                }
            });

        $this->info($created ? "Gave {$created} new ".str('grant')->plural($created).'.' : 'Nothing due today.');

        return self::SUCCESS;
    }
}
