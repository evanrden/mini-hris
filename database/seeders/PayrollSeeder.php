<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\PayrollService;
use App\Services\TaxOpeningBalances;
use App\Support\PayrollRules;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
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

        $this->taxBeforeMiniHris($lastMonth, $hr);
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

    /**
     * The demo company started using Mini HRIS last month: the months of that year before it
     * were paid by the old payroll. Their pay and TER tax, worked out with the same rules, go in
     * as "tax before Mini HRIS", so December's (and a leaver's) yearly tax covers the whole year.
     */
    private function taxBeforeMiniHris(CarbonImmutable $firstMonth, User $hr): void
    {
        $year = $firstMonth->year;
        $minWage = (int) config('hris.min_wage');
        $service = app(TaxOpeningBalances::class);
        foreach (Employee::where('employment_status', '!=', 'intern')->get() as $e) {
            $from = TaxOpeningBalances::firstMonth($e, $year);
            $to = $firstMonth->month - 1;
            if ($e->end_date && $e->end_date->year === $year) {
                $to = min($to, $e->end_date->month);
            }
            if ($from === null || $from > $to || ($e->end_date && $e->end_date->year < $year)) {
                continue;
            }
            $gross = $pension = $tax = 0;
            $status = PayrollRules::taxStatus($e->ptkp_status, $e->gender, $e->husband_no_income);
            for ($m = $from; $m <= $to; $m++) {
                $month = CarbonImmutable::create($year, $m, 1)->format('Y-m');
                $wage = $e->base_salary + $e->fixed_allowance;
                $jp = PayrollRules::jp($e->birth_date, $e->join_date, $e->jp_deferred, $month)['due'];
                $bpjs = PayrollRules::bpjs($wage, $month, $minWage, false, $jp);
                $monthGross = $wage + $bpjs['employer']['jkk'] + $bpjs['employer']['jkm'] + $bpjs['employer']['kes'];
                $gross += $monthGross;
                $pension += $bpjs['employee']['jht'] + $bpjs['employee']['jp'];
                $tax += PayrollRules::terTax($status, $monthGross);
            }
            $service->save(['employee_id' => $e->id, 'year' => $year, 'from_month' => $from, 'to_month' => $to, 'tax_gross' => $gross,
                'pension' => $pension, 'pph21' => $tax, 'note' => 'From the payroll before Mini HRIS (demo data)'], $hr);
        }
    }
}
