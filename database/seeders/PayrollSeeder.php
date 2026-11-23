<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\PayrollService;
use App\Support\WorkTime;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;

/**
 * Demo payroll: last month calculated, locked and paid on its last working day; this month a
 * draft with a few items (a bonus, a loan instalment, and absent days not deducted for someone).
 * Goes through PayrollService, so every rule is applied. Does nothing if a run exists.
 */
class PayrollSeeder extends Seeder
{
    public function run(): void
    {
        if (PayrollRun::exists()) {
            return;
        }
        $hr = User::where('email', 'admin@mini-hris.test')->first() ?? User::first();
        if (! $hr) {
            return;
        }
        $service = app(PayrollService::class);
        $thisMonth = today()->toImmutable()->startOfMonth();
        $lastMonth = $thisMonth->subMonthNoOverflow();

        $run = $service->lock($service->runFor($lastMonth), $hr);
        $payDay = $lastMonth->endOfMonth()->startOfDay();
        while (! WorkTime::isWorkingDay($payDay)) {
            $payDay = $payDay->subDay();
        }
        $service->markPaid($run, $hr, $payDay->toDateString());

        $people = Employee::current()->where('employment_status', 'permanent')->orderBy('employee_number')->get();
        $items = [
            ['type' => 'bonus', 'amount' => 1_500_000, 'note' => 'Q3 sales target met'],
            ['type' => 'deduction', 'deduction_kind' => 'debt', 'amount' => 500_000, 'note' => 'Cooperative loan, instalment 3 of 10 (agreement of 2 Aug 2026)'],
            ['type' => 'waive_absence', 'note' => 'Absent days covered by a doctor\'s letter handed in late'],
        ];
        foreach ($items as $i => $item) {
            $employee = $people[$i] ?? null;
            if ($employee) {
                try {
                    $service->addItem($thisMonth, ['employee_id' => $employee->id] + $item, $hr);
                } catch (ValidationException) {
                    // not employed this month: skip
                }
            }
        }
        $service->calculate($thisMonth, $hr);
    }
}
