<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\TaxOpeningBalance;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Tax before Mini HRIS": the months of a year this company paid before Mini HRIS ran its
 * payroll. December's yearly tax (and a leaver's last month) covers the whole year at the same
 * employer (PMK 168/2023 Pasal 10, 15), so those months must be added; until they are, the
 * yearly tax holds back any refund (docs/research/17 §4).
 *
 * Only this company's own earlier months. Income from a previous employer (another NPWP) needs
 * that employer's bukti potong and isn't in this version.
 */
class TaxOpeningBalances
{
    /**
     * The first month of a year this person is paid for: January, or the join month (the next
     * one for someone who joined after its last working day). Null when they joined later.
     */
    public static function firstMonth(Employee $e, int $year): ?int
    {
        if ($e->join_date->year < $year) {
            return 1;
        }
        if ($e->join_date->year > $year) {
            return null;
        }
        $month = $e->join_date->month + ($e->join_date->lt(PayrollRun::lockableFromFor($e->join_date)) ? 0 : 1);

        return $month <= 12 ? $month : null;
    }

    /**
     * Everyone employed in the year before its first payroll here, with the months to cover and
     * what has been entered.
     *
     * @return list<array{employee: Employee, from: int, to: int, record: ?TaxOpeningBalance}>
     */
    public function forYear(int $year): array
    {
        $firstRun = PayrollRun::whereBetween('month', ["{$year}-01-01", "{$year}-12-01"])->orderBy('month')->first();
        $records = TaxOpeningBalance::where('year', $year)->get()->keyBy('employee_id');
        if (! $firstRun && $records->isEmpty()) {
            return [];
        }
        $before = $firstRun ? $firstRun->month->month - 1 : 12;

        $employees = Employee::with('department:id,name')->where('employment_status', '!=', 'intern')
            ->whereDate('join_date', '<=', CarbonImmutable::create($year, max(1, $before), 1)->endOfMonth()->toDateString())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', "{$year}-01-01"))
            ->orderBy('name')->orderBy('id')->get();

        $out = [];
        foreach ($employees as $e) {
            $from = self::firstMonth($e, $year);
            $to = $before;
            if ($e->end_date && $e->end_date->year === $year) {
                $to = min($to, $e->end_date->month);
            }
            $record = $records->get($e->id);
            if (($from !== null && $from <= $to) || $record) {
                $out[] = ['employee' => $e, 'from' => $from ?? 1, 'to' => max($to, 0), 'record' => $record];
            }
        }

        return $out;
    }

    /**
     * @param  array{employee_id: int, year: int, from_month: int, to_month: int, tax_gross: int, pension: int, pph21: int, note?: ?string}  $data
     */
    public function save(array $data, User $by): TaxOpeningBalance
    {
        return DB::transaction(function () use ($data, $by) {
            $e = Employee::whereKey((int) $data['employee_id'])->firstOrFail();
            $year = (int) $data['year'];
            [$from, $to] = [(int) $data['from_month'], (int) $data['to_month']];
            $this->mustBeOpen($e, $year);

            $errors = [];
            if ($e->employment_status === 'intern') {
                $errors['employee_id'] = 'Interns are taxed on each payment, with no yearly calculation: nothing to enter.';
            }
            $first = self::firstMonth($e, $year);
            if ($from < 1 || $to > 12 || $from > $to) {
                $errors['to_month'] = 'Choose the months: the last one can\'t be before the first.';
            } elseif ($first === null || $from < $first) {
                $errors['from_month'] = "{$e->name} joined on {$e->join_date->format('j M Y')}: start from ".($first ? CarbonImmutable::create($year, $first, 1)->format('F') : 'a later year').'.';
            } elseif ($e->end_date && $e->end_date->year === $year && $to > $e->end_date->month) {
                $errors['to_month'] = "{$e->name}'s last working day is {$e->end_date->format('j M Y')}.";
            }
            $paid = DB::table('payslips')->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')
                ->where('payslips.employee_id', $e->id)->whereBetween('payroll_runs.month', ["{$year}-01-01", "{$year}-12-01"])
                ->min('payroll_runs.month');
            if ($paid && $to >= ($paidMonth = CarbonImmutable::parse(substr((string) $paid, 0, 10)))->month) {
                $errors['to_month'] ??= "Mini HRIS has {$e->name}'s payslips from {$paidMonth->format('F')}: enter the months before it only.";
            }
            foreach (['tax_gross', 'pension', 'pph21'] as $field) {
                if ((int) $data[$field] < 0 || (int) $data[$field] > 100_000_000_000) {
                    $errors[$field] = 'Enter an amount in rupiah, 0 or more.';
                }
            }
            if ((int) $data['pension'] > (int) $data['tax_gross']) {
                $errors['pension'] ??= 'JHT + JP can\'t be more than the gross.';
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            return TaxOpeningBalance::updateOrCreate(['employee_id' => $e->id, 'year' => $year], [
                'from_month' => $from, 'to_month' => $to, 'tax_gross' => (int) $data['tax_gross'], 'pension' => (int) $data['pension'],
                'pph21' => (int) $data['pph21'], 'note' => isset($data['note']) && trim($data['note']) !== '' ? mb_substr(trim($data['note']), 0, 300) : null,
                'created_by' => $by->id,
            ]);
        });
    }

    public function remove(TaxOpeningBalance $record): void
    {
        $this->mustBeOpen($record->employee, $record->year);
        $record->delete();
    }

    /** A yearly tax that already used it, in a locked or paid month, must not change under it. */
    private function mustBeOpen(Employee $e, int $year): void
    {
        $used = DB::table('payslips')->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')
            ->where('payslips.employee_id', $e->id)->where('payslips.tax_method', 'annual')
            ->where('payroll_runs.status', '!=', PayrollRun::DRAFT)
            ->whereBetween('payroll_runs.month', ["{$year}-01-01", "{$year}-12-01"])->value('payroll_runs.month');
        if ($used) {
            $month = CarbonImmutable::parse(substr((string) $used, 0, 10));
            throw ValidationException::withMessages(['employee_id' => "{$e->name}'s yearly tax in {$month->format('F Y')} is final and used these numbers: an admin must unlock that month first."]);
        }
    }
}
