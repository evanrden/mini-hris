<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\TaxOpeningBalance;
use App\Support\PayrollRules;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Works out a month's payslips from what the app already knows (docs/research/16 §8):
 *  1. basic + fixed allowance, pro-rated by working days for someone who joins or leaves;
 *  2. day cuts: absent days (from the attendance recap) and unpaid leave at (basic + fixed) ÷ 21
 *     (÷ 25 for a 6-day week); long sickness 75/50/25% (UU 27/2026 Pasal 149(3)) and months 5-6
 *     of maternity at 75% (Pasal 123(3));
 *  3. overtime (OvertimeReport), THR, bonuses and other items HR added;
 *  4. BPJS on the monthly wage, never pro-rated;
 *  5. PPh 21: TER, or the yearly calculation in December and in the month someone leaves (from
 *     this year's earlier payslips); interns at the Pasal 17 rate;
 *  6. unused annual leave paid out on exit, with its final tax (PP 68/2009);
 *  7. the PP 36 Pasal 63 deductions, at most 50% of the pay (Pasal 65).
 *
 * Nothing is saved here: PayrollService stores the result in a run.
 *
 * @phpstan-type Line array{kind: string, code: string, label: string, amount: int, basis: ?string, taxable: bool, a1_bucket: ?string}
 * @phpstan-type Result array{employee: Employee, payslip: array<string, mixed>, lines: list<Line>}
 * @phpstan-type Previous array{tax_gross: int, pph21: int, pension: int, months: int, status: ?string, intern_months: int, overlap: ?string}
 * @phpstan-type LateOvertime array{month: CarbonImmutable, ids: list<int>, paid: int, units: float, amount: int, late: bool}
 */
class PayrollCalculator
{
    public function __construct(
        private MonthlyRecap $recap,
        private OvertimeReport $overtime,
        private LeaveBalances $balances,
    ) {}

    /** @return array<int, Result> employee id => payslip */
    public function forMonth(CarbonImmutable $month, ?int $onlyEmployeeId = null): array
    {
        $start = $month->startOfMonth();
        $end = $start->endOfMonth()->startOfDay();
        $workingDays = [];
        for ($d = $start; $d->lte($end); $d = $d->addDay()) {
            if (WorkTime::isWorkingDay($d)) {
                $workingDays[] = $d->toDateString();
            }
        }

        $employees = Employee::with('department:id,name')
            ->whereDate('join_date', '<=', $end->toDateString())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $start->toDateString()))
            ->when($onlyEmployeeId, fn ($q) => $q->whereKey($onlyEmployeeId))
            ->orderBy('name')->orderBy('id')->get();
        if ($employees->isEmpty()) {
            return $this->settlements($start, $workingDays, $onlyEmployeeId);
        }
        $ids = array_values($employees->pluck('id')->map(fn ($id) => (int) $id)->all());

        $recap = $this->recap->forMonth($start);
        $absent = [];
        foreach ($recap['rows'] as $row) {
            $absent[$row['employee']->id] = (float) $row['absent'];
        }
        $countedUntil = $recap['until'];

        // This month's approved overtime that no run has paid yet (a run marks what it paid when
        // it is locked), and overtime approved after an earlier month was locked.
        $overtime = [];
        foreach ($this->overtime->forMonth($start)['lines'] as ['request' => $r, 'pay' => $p]) {
            if ($r->payroll_run_id !== null) {
                continue;
            }
            $row = $overtime[$r->employee_id] ?? ['ids' => [], 'paid' => 0, 'units' => 0.0, 'amount' => 0];
            $row['ids'][] = (int) $r->id;
            $row['paid'] += $p['paid'];
            $row['units'] += $p['units'];
            $row['amount'] += $p['amount'];
            $overtime[$r->employee_id] = $row;
        }
        $late = $this->overtime->late($start, $ids);

        $items = PayrollItem::where('month', $start->toDateString())->whereIn('employee_id', $ids)->orderBy('id')->get()->groupBy('employee_id');
        $leave = $this->leaveCuts($ids, $start, $end);
        $previous = $this->previousPayslips($ids, $start);
        $missingMonths = $this->monthsWithoutLockedRun($start);
        $coveredBefore = TaxOpeningBalance::where('year', $start->year)->where('from_month', '<=', $start->month)
            ->where('to_month', '>=', $start->month)->whereIn('employee_id', $ids)->pluck('employee_id')->flip();

        $out = [];
        foreach ($employees as $e) {
            // Someone who joins after the month's last working day starts on next month's payroll:
            // no pay is due, and BPJS for a month without a working day would only cost them.
            $joined = $e->join_date->toDateString();
            if ($joined >= $start->toDateString() && ! $e->join_date->lt(PayrollRun::lockableFromFor($start))
                && ($e->end_date === null || $e->end_date->gt($end))) {
                continue;
            }
            $out[$e->id] = $this->one($e, $start, $end, $workingDays, $absent[$e->id] ?? 0.0, $countedUntil,
                $leave[$e->id] ?? ['unpaid' => 0.0, 'sick' => 0.0, 'sick_days' => 0, 'maternity' => 0],
                $overtime[$e->id] ?? null, $items->get($e->id) ?? collect(), $previous[$e->id] ?? null, $missingMonths, $late[$e->id] ?? []);
            if ($coveredBefore->has($e->id)) {
                $out[$e->id]['payslip']['notes']['warnings'][] = "{$start->format('F')} is also in the tax before Mini HRIS: shorten that record, or the yearly tax counts the month twice.";
            }
        }

        return $out + $this->settlements($start, $workingDays, $onlyEmployeeId);
    }

    /**
     * Overtime is part of the wage, due on the agreed payday (PP 36/2021 Pasal 55): paid a month
     * later, the late-pay fine may apply. The app doesn't know the agreed payday, so it warns.
     *
     * @param  list<LateOvertime>  $late
     */
    private static function lateOvertimeNote(array $late): ?string
    {
        $late = array_filter($late, fn (array $l) => $l['late']);   // not overtime before someone's first payslip
        if ($late === []) {
            return null;
        }
        $months = implode(', ', array_map(fn (array $l) => $l['month']->format('F Y'), $late));

        return "Overtime from {$months} is paid after its payday: from the 4th day late a fine of 5% a day is due, then 1% a day more, "
            .'up to 50%, and the overtime is still owed (PP 36/2021 Pasal 61). Add it as other income if it applies.';
    }

    private static function overlapNote(string $period): string
    {
        return "The tax before Mini HRIS ({$period}) covers months that have payslips here, so the yearly tax leaves it out: "
            .'shorten it to the months before Mini HRIS under Payroll > Tax before Mini HRIS.';
    }

    /**
     * Final settlements, in the first open month after a leaver's exit month (docs/research/17 §3):
     *  - "full": the last working day was recorded after the exit month was locked, so that month
     *    was paid as a normal month. The last tax period stays the exit month (PMK 168/2023
     *    Pasal 1 angka 18, 15(1)): the yearly tax is worked out for January to that month and the
     *    difference, the unused leave and any overtime approved late are paid, with no salary and
     *    no BPJS. A December exit already had its yearly tax: only the leave is still due.
     *  - "arrears": overtime of a month they worked, approved after it was locked, for someone who
     *    has no later payslip. It belongs to the exit month's yearly tax, so that is redone too.
     * A full settlement is made once; arrears whenever late overtime is approved.
     *
     * @param  list<string>  $workingDays
     * @return array<int, Result>
     */
    private function settlements(CarbonImmutable $start, array $workingDays, ?int $onlyEmployeeId): array
    {
        $runs = PayrollRun::where('month', '<', $start->toDateString())->get(['id', 'month', 'status'])->keyBy(fn (PayrollRun $r) => $r->month->format('Y-m'));
        $closed = $runs->reject(fn (PayrollRun $r) => $r->isDraft());
        if ($closed->isEmpty()) {
            return [];
        }
        $drafts = $runs->filter(fn (PayrollRun $r) => $r->isDraft())->keys()->all();
        // A full settlement already made (in any locked or paid month, also a later one).
        $settled = DB::table('payslips')->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')
            ->whereNotNull('payslips.settlement_for')->where('payroll_runs.status', '!=', PayrollRun::DRAFT)
            ->where('payroll_runs.month', '!=', $start->toDateString())->pluck('payslips.employee_id')->flip();

        $rows = DB::table('payslips')->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')
            ->join('employees', 'employees.id', '=', 'payslips.employee_id')
            ->whereIn('payroll_runs.id', $closed->pluck('id'))->whereNull('payslips.settlement_for')->where('payslips.tax_method', '!=', 'intern')
            ->whereNotNull('employees.end_date')->whereDate('employees.end_date', '<', $start->toDateString())
            ->when($onlyEmployeeId, fn ($q) => $q->where('payslips.employee_id', $onlyEmployeeId))
            ->get(['payslips.employee_id', 'payroll_runs.month', 'payslips.tax_method', 'payslips.notes', 'employees.end_date']);

        $exits = [];
        foreach ($rows as $r) {
            $exitMonth = CarbonImmutable::parse(substr((string) $r->end_date, 0, 10))->startOfMonth();
            $key = $exitMonth->format('Y-m');
            if (substr((string) $r->month, 0, 7) !== $key || array_filter($drafts, fn (string $d) => $d > $key)) {
                continue;   // not their exit month, or an earlier open month settles it
            }
            $notes = json_decode((string) $r->notes, true);
            // Was the exit already worked out on that payslip? Outside December only an exit is yearly.
            $processed = $r->tax_method === 'annual' && (($notes['exit'] ?? false) || $exitMonth->month !== 12);
            $exits[(int) $r->employee_id] = ['month' => $exitMonth, 'full' => ! $processed && ! $settled->has($r->employee_id),
                'ter' => $r->tax_method === 'ter'];
        }
        if ($exits === []) {
            return [];
        }

        $late = $this->overtime->late($start, array_keys($exits));
        $employees = Employee::with('department:id,name')->whereKey(array_keys($exits))->orderBy('name')->get();

        // The yearly figures for every leaver at once: one query set per exit month (usually one),
        // and one for the settlements already made for those exits, instead of per person.
        $byMonth = [];
        foreach ($exits as $id => $x) {
            $byMonth[$x['month']->format('Y-m')][] = $id;
        }
        $previousAll = [];
        foreach ($byMonth as $key => $ids) {
            $previousAll += $this->previousPayslips($ids, CarbonImmutable::parse($key.'-01'), includeStart: true);
        }
        $earlierAll = [];   // "<employee id>|<exit month>" => the tax of the settlements already made
        foreach (DB::table('payslips')->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')
            ->whereIn('payslips.employee_id', array_keys($exits))->whereNotNull('payslips.settlement_for')
            ->where('payroll_runs.status', '!=', PayrollRun::DRAFT)
            ->get(['payslips.employee_id', 'payslips.settlement_for', 'payslips.tax_gross', 'payslips.pph21']) as $row) {
            $key = $row->employee_id.'|'.substr((string) $row->settlement_for, 0, 10);
            $earlierAll[$key]['tax_gross'] = ($earlierAll[$key]['tax_gross'] ?? 0) + (int) $row->tax_gross;
            $earlierAll[$key]['pph21'] = ($earlierAll[$key]['pph21'] ?? 0) + (int) $row->pph21;
        }

        $out = [];
        foreach ($employees as $e) {
            $x = $exits[$e->id];
            if (! $x['full'] && empty($late[$e->id])) {
                continue;
            }
            $previous = $previousAll[$e->id] ?? null;
            // Earlier settlements for this exit are part of its yearly figures too.
            $earlier = $earlierAll[$e->id.'|'.$x['month']->toDateString()] ?? null;
            if ($earlier) {
                $previous ??= ['tax_gross' => 0, 'pph21' => 0, 'pension' => 0, 'months' => 0, 'status' => null, 'intern_months' => 0, 'overlap' => null];
                $previous['tax_gross'] += $earlier['tax_gross'];
                $previous['pph21'] += $earlier['pph21'];
            }
            $out[$e->id] = $this->settlement($e, $start, $x['month'], $workingDays, $previous, $late[$e->id] ?? [],
                $runs[$x['month']->format('Y-m')], $x['full'], $x['ter']);
        }

        return $out;
    }

    /**
     * @param  list<string>  $workingDays
     * @param  Previous|null  $previous  January to the exit month
     * @param  list<LateOvertime>  $late
     * @return Result
     */
    private function settlement(Employee $e, CarbonImmutable $start, CarbonImmutable $exitMonth, array $workingDays, ?array $previous,
        array $late, PayrollRun $exitRun, bool $full, bool $exitWasTer): array
    {
        $lines = [];
        $notes = [];
        $add = function (string $kind, string $code, string $label, int $amount, ?string $basis = null, bool $taxable = false, ?string $bucket = null) use (&$lines) {
            if ($amount > 0) {
                $lines[] = ['kind' => $kind, 'code' => $code, 'label' => $label, 'amount' => $amount, 'basis' => $basis, 'taxable' => $taxable, 'a1_bucket' => $bucket];
            }
        };
        $rp = fn (int|float $n) => 'Rp '.number_format((float) $n, 0, ',', '.');
        $num = fn (float $n) => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
        $exit = $exitMonth->format('F Y');
        $last = (string) $e->end_date?->toDateString();
        $wage = $e->base_salary + $e->fixed_allowance;

        // Pay for months worked, approved late, belongs to the exit month's yearly tax.
        $lateGross = 0;
        foreach ($late as $l) {
            $add('earning', 'overtime_late', "Overtime from {$l['month']->format('F Y')}", (int) $l['amount'],
                $num(round($l['paid'] / 60, 2)).' h, '.$num($l['units']).' rate hours, approved after that month was locked', true, 'other_benefit');
            $lateGross += (int) $l['amount'];
        }
        if ($note = self::lateOvertimeNote($late)) {
            $notes[] = $note;
        }

        // The yearly tax of the last tax period, as it should have been in the exit month.
        $status = $previous['status'] ?? PayrollRules::taxStatus($e->ptkp_status, $e->gender, $e->husband_no_income);
        $months = max(1, (int) ($previous['months'] ?? 1));
        $annual = PayrollRules::annual(($previous['tax_gross'] ?? 0) + $lateGross, $previous['pension'] ?? 0, $status, $previous['pph21'] ?? 0, $months);
        $due = $annual['due'];
        if ($previous['overlap'] ?? null) {
            $notes[] = self::overlapNote($previous['overlap']);
        }
        $expected = $exitMonth->month - (TaxOpeningBalances::firstMonth($e, $exitMonth->year) ?? $exitMonth->month) + 1 - (int) ($previous['intern_months'] ?? 0);
        if ($months < $expected && $due < 0) {
            $missing = $expected - $months;
            $notes[] = "{$missing} of the {$expected} months worked in {$exitMonth->year} ".($missing === 1 ? 'is' : 'are').' not in the yearly tax: enter their pay and tax under Payroll > Tax before Mini HRIS. The refund is held back until then.';
            $due = 0;
        }
        if ($due < 0) {
            $add('earning', 'pph21_correction', "PPh 21 refund: {$exit} recalculated as the last month", -$due, "Yearly calculation, {$months} months");
        } else {
            $add('deduction', 'pph21_correction', "PPh 21 still due for {$exit} (recalculated as the last month)", $due, "Yearly calculation, {$months} months");
        }
        $refundDue = $due < 0 ? ' A refund was due by the end of '.$exitMonth->addMonth()->format('F Y').' (Pasal 21(1)).' : '';
        $lastDay = CarbonImmutable::parse($last)->format('j M Y');
        $notes[] = match (true) {
            $full && $exitWasTer => "{$e->name}'s last working day ({$lastDay}) was recorded after {$exit} was ".strtolower($exitRun->statusLabel()).'. '
                ."The last tax period stays {$exit} (PMK 168/2023 Pasal 1 and 15): in Coretax, cancel {$exitMonth->format('F')}'s BPMP for this person, "
                ."issue the BPA1 for January to {$exitMonth->format('F')} and correct {$exitMonth->format('F')}'s SPT Masa.".$refundDue,
            $full => "{$e->name}'s last working day ({$lastDay}) was recorded after {$exit} was ".strtolower($exitRun->statusLabel())
                .". {$exit}'s yearly tax already covered the year: the unused leave is still due (BP21, code 21-401-01).",
            default => "Overtime approved after {$exit} was locked changes the yearly tax of {$e->name}'s last tax period: in Coretax, correct the BPA1 "
                ."for January to {$exitMonth->format('F')} and {$exitMonth->format('F')}'s SPT Masa (PMK 168/2023 Pasal 1 and 15).".$refundDue,
        };

        // Unused annual leave, final tax (PP 68/2009: final when paid within two calendar years).
        $finalTax = 0;
        $days = $full ? $this->balances->available($e->id, LeaveType::byCode(LeaveType::ANNUAL)->id, $last) : 0.0;
        if ($days > 0) {
            $payout = PayrollRules::days($wage, $days);
            $add('earning', 'leave_payout', 'Unused annual leave paid out', $payout, "{$num($days)} × {$rp($wage / PayrollRules::dayDivisor())}, UU 27/2026 Pasal 232(4)");
            $finalTax = PayrollRules::pesangonTax($payout);
            $add('deduction', 'final_tax', 'Final tax on the leave payout', $finalTax, 'PP 68/2009 (0% up to Rp 50.000.000)');
        }

        // Salary paid in the exit month for working days after the last one.
        $exitNotes = json_decode((string) DB::table('payslips')->where('payroll_run_id', $exitRun->id)->where('employee_id', $e->id)->value('notes'), true);
        $paidDays = (int) (is_array($exitNotes) ? ($exitNotes['days']['employed'] ?? 0) : 0);
        $monthDays = 0;
        $shouldDays = 0;
        for ($d = $exitMonth; $d->month === $exitMonth->month; $d = $d->addDay()) {
            if (WorkTime::isWorkingDay($d)) {
                $monthDays++;
                $shouldDays += $d->toDateString() >= $e->join_date->toDateString() && $d->toDateString() <= $last ? 1 : 0;
            }
        }
        if ($full && $paidDays > $shouldDays) {
            $over = (int) round($wage * ($paidDays - $shouldDays) / max(1, $monthDays));
            $notes[] = "{$exit} paid ".($paidDays - $shouldDays).' working '.str('day')->plural($paidDays - $shouldDays).' after the last working day: about '.$rp($over)
                .'. It may be taken from wages (PP 36/2021 Pasal 63(4)), but the leave payout isn\'t a wage: agree the repayment with them in writing.';
        }

        $sum = fn (string $kind) => (int) array_sum(array_column(array_filter($lines, fn ($l) => $l['kind'] === $kind), 'amount'));
        $net = $sum('earning') - $sum('deduction');
        if ($net < 0) {
            $notes[] = 'Net pay is negative: the tax still due is more than this settlement pays.';
        }

        return [
            'employee' => $e,
            'payslip' => [
                'employee_number' => $e->employee_number, 'name' => $e->name, 'department' => $e->department->name ?? null,
                'position' => $e->position, 'employment_status' => $e->employment_status, 'ptkp_status' => $status,
                'tax_method' => 'annual', 'settlement_for' => $exitMonth->toDateString(), 'ter_rate_bp' => null,
                'bank_name' => $e->bank_name, 'bank_account_number' => $e->bank_account_number, 'bank_account_name' => $e->bank_account_name,
                'earnings' => $sum('earning'), 'tax_gross' => $lateGross, 'employee_bpjs' => 0, 'employer_bpjs' => 0,
                'pph21' => $due, 'final_tax' => $finalTax, 'other_deductions' => 0, 'net_pay' => $net,
                'notes' => ['warnings' => $notes, 'annual' => $annual + ['months' => $months],
                    'bpjs' => ['wage' => 0, 'jp_base' => 0, 'kes_base' => 0],
                    'overtime_ids' => array_merge(...array_column($late, 'ids')),
                    'days' => ['working' => count($workingDays), 'employed' => 0, 'absent' => 0, 'unpaid_leave' => 0, 'counted_until' => null]],
            ],
            'lines' => $lines,
        ];
    }

    /**
     * @param  list<string>  $workingDays
     * @param  array{unpaid: float, sick: float, sick_days: int, maternity: int}  $leave
     * @param  array<string, mixed>|null  $overtime
     * @param  Collection<int, PayrollItem>  $items
     * @param  Previous|null  $previous
     * @param  list<string>  $missingMonths
     * @param  list<LateOvertime>  $late
     * @return Result
     */
    private function one(Employee $e, CarbonImmutable $start, CarbonImmutable $end, array $workingDays, float $absent,
        ?CarbonImmutable $countedUntil, array $leave, ?array $overtime, Collection $items, ?array $previous, array $missingMonths,
        array $late = []): array
    {
        $lines = [];
        $notes = [];
        $add = function (string $kind, string $code, string $label, int $amount, ?string $basis = null, bool $taxable = false, ?string $bucket = null) use (&$lines) {
            if ($amount > 0) {
                $lines[] = ['kind' => $kind, 'code' => $code, 'label' => $label, 'amount' => $amount, 'basis' => $basis, 'taxable' => $taxable, 'a1_bucket' => $bucket];
            }
        };
        $rp = fn (int|float $n) => 'Rp '.number_format((float) $n, 0, ',', '.');   // Indonesian style, like the rest of the app
        $num = fn (float $n) => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');

        $intern = $e->employment_status === 'intern';
        $wage = $e->base_salary + $e->fixed_allowance;
        $joined = $e->join_date->toDateString();
        $last = $e->end_date?->toDateString();
        $leaving = $last !== null && $last <= $end->toDateString();

        // 1. Pro-rating for a joiner or leaver: working days employed / working days in the month.
        $employedDays = count(array_filter($workingDays, fn (string $d) => $d >= $joined && ($last === null || $d <= $last)));
        $monthDays = count($workingDays);
        $full = $employedDays === $monthDays;
        $basis = $full ? null : "{$employedDays} of {$monthDays} working days";
        $basic = $full ? $e->base_salary : (int) round($e->base_salary * $employedDays / max(1, $monthDays));
        $fixed = $full ? $e->fixed_allowance : (int) round($e->fixed_allowance * $employedDays / max(1, $monthDays));
        $add('earning', 'basic', $intern ? 'Allowance (uang saku)' : 'Basic salary', $basic, $basis, true, 'salary');
        $add('earning', 'fixed_allowance', 'Fixed allowance', $fixed, $basis, true, 'other_benefit');

        // 2. Day cuts, never more than the pay itself.
        $room = $basic + $fixed;
        $dayRate = $rp($wage / PayrollRules::dayDivisor());
        $cut = function (string $code, string $label, int $amount, string $basis) use (&$room, $add) {
            $amount = min($amount, $room);
            $room -= $amount;
            $add('deduction', $code, $label, $amount, $basis, true, 'salary');
        };
        $waived = $items->firstWhere('type', 'waive_absence');
        if ($absent > 0 && $waived) {
            $notes[] = "{$num($absent)} absent ".($absent == 1 ? 'day' : 'days')." not deducted: {$waived->note}";
        } elseif ($absent > 0) {
            $cut('absence', 'Absent without leave', PayrollRules::days($wage, $absent), "{$num($absent)} × {$dayRate}");
        }
        if ($leave['unpaid'] > 0) {
            $cut('unpaid_leave', 'Unpaid leave', PayrollRules::days($wage, $leave['unpaid']), "{$num($leave['unpaid'])} × {$dayRate}");
        }
        if ($leave['sick'] > 0) {
            // A share of the month's wage (Pasal 149(3) pays "75% dari Upah"), not day rates: the
            // same in a 20- or 23-working-day month.
            $cut('sick_pay', 'Long sickness (paid 75/50/25%)', (int) round($wage * $leave['sick'] / max(1, $monthDays)),
                "{$leave['sick_days']} sick days, UU 27/2026 Pasal 149(3)");
        }
        if ($leave['maternity'] > 0) {
            $cut('maternity_pay', 'Maternity months 5-6 (paid 75%)', (int) round($wage * 0.25 * $leave['maternity'] / $start->daysInMonth),
                "{$leave['maternity']} days at 75%, UU 27/2026 Pasal 123(3)");
        }

        // 3. Overtime and one-off income.
        if ($overtime && $overtime['amount'] > 0) {
            $add('earning', 'overtime', 'Overtime', (int) $overtime['amount'],
                $num(round($overtime['paid'] / 60, 2)).' h, '.$num($overtime['units']).' rate hours', true, 'other_benefit');
        }
        foreach ($late as $l) {
            // Taxed now, when it is paid; never part of the BPJS wage.
            $add('earning', 'overtime_late', "Overtime from {$l['month']->format('F Y')}", (int) $l['amount'],
                $num(round($l['paid'] / 60, 2)).' h, '.$num($l['units']).' rate hours, '
                .($l['late'] ? 'approved after that month was locked' : 'before the first payslip'), true, 'other_benefit');
        }
        if ($note = self::lateOvertimeNote($late)) {
            $notes[] = $note;
        }
        $overtimeIds = array_merge($overtime['ids'] ?? [], ...array_column($late, 'ids'));
        foreach ($items->whereIn('type', ['thr', 'bonus', 'other_income']) as $item) {
            $add('earning', $item->type, $item->label(), $item->amount, $item->note, true, $item->type === 'other_income' ? 'other_benefit' : 'bonus_thr');
        }

        // 4. BPJS on the monthly wage (interns: JKK + JKM on the lowest wage for the job).
        $minWage = (int) config('hris.min_wage');
        $bpjsWage = $intern && $minWage > 0 ? $minWage : $wage;
        if ($intern && $minWage === 0) {
            $notes[] = 'BPJS for interns should be on the lowest wage for the same job (Permenaker 5/2021 Pasal 45): set HRIS_MIN_WAGE.';
        }
        $jp = PayrollRules::jp($e->birth_date, $e->join_date, $e->jp_deferred, $start->format('Y-m'));
        if (! $intern && $jp['note']) {
            $notes[] = $jp['note'];
        }
        $bpjs = PayrollRules::bpjs($bpjsWage, $start->format('Y-m'), $minWage, $intern, $jp['due']);
        $bpjsBasis = $rp($bpjsWage);
        foreach (['jht' => ['BPJS JHT', '2%'], 'jp' => ['BPJS JP', '1%'], 'kes' => ['BPJS Kesehatan', '1%']] as $code => [$label, $pct]) {
            $base = $code === 'kes' ? $rp($bpjs['kes_base']) : ($code === 'jp' ? $rp($bpjs['jp_base']) : $bpjsBasis);
            $add('deduction', $code, $label, $bpjs['employee'][$code] ?? 0, "{$pct} of {$base}");
        }
        $employerLabels = ['jht' => 'BPJS JHT (3.7%)', 'jkk' => 'BPJS JKK ('.$num(PayrollRules::jkkRate() / 1000).'%)', 'jkm' => 'BPJS JKM (0.3%)',
            'jp' => 'BPJS JP (2%)', 'kes' => 'BPJS Kesehatan (4%)'];
        foreach ($employerLabels as $code => $label) {
            $taxable = in_array($code, ['jkk', 'jkm', 'kes'], true);   // PMK 168/2023 Pasal 5(3)
            $add('employer', $code, $label, $bpjs['employer'][$code] ?? 0, null, $taxable, $taxable ? 'insurance' : null);
        }

        // 5. PPh 21.
        // A full closure reading $lines by reference: an arrow function would copy the lines as
        // they are now and miss the tax, refund and payout lines added below.
        $sum = function (string $kind, ?bool $taxable = null) use (&$lines): int {
            return (int) array_sum(array_column(array_filter($lines,
                fn ($l) => $l['kind'] === $kind && ($taxable === null || $l['taxable'] === $taxable)), 'amount'));
        };
        $cash = $sum('earning', true) - $sum('deduction', true);
        $taxGross = $intern ? $cash : $cash + $sum('employer', true);
        $ownStatus = PayrollRules::taxStatus($e->ptkp_status, $e->gender, $e->husband_no_income);
        $status = $previous['status'] ?? $ownStatus;
        if ($status !== $e->ptkp_status && ! $intern) {
            $notes[] = isset($previous['status']) && $previous['status'] !== $ownStatus
                ? "Taxed as {$status}: the PTKP status is fixed on 1 January (PMK 168/2023 Pasal 9(4))."
                : "Taxed as {$status}: a married woman's PTKP covers only herself unless she shows that her husband has no income (PMK 168/2023 Pasal 9(2)-(3)).";
        }
        $employeePension = ($bpjs['employee']['jht'] ?? 0) + ($bpjs['employee']['jp'] ?? 0);
        $rate = null;
        $months = 0;   // months in the yearly calculation
        if ($intern) {
            $method = 'intern';
            $pph21 = PayrollRules::internTax($taxGross);
        } elseif ($start->month === 12 || $leaving) {
            $method = 'annual';
            $months = ($previous['months'] ?? 0) + 1;
            $annual = PayrollRules::annual(($previous['tax_gross'] ?? 0) + $taxGross, ($previous['pension'] ?? 0) + $employeePension,
                $status, $previous['pph21'] ?? 0, $months);
            $pph21 = $annual['due'];
            $notes['annual'] = $annual + ['months' => $months];   // shown on the payslip
            // Months this person should have a payslip (or "tax before Mini HRIS") for.
            $expected = $start->month - (TaxOpeningBalances::firstMonth($e, $start->year) ?? $start->month) + 1 - (int) ($previous['intern_months'] ?? 0);
            if ($previous['overlap'] ?? null) {
                $notes[] = self::overlapNote($previous['overlap']);
            }
            if ($months < $expected) {
                $missing = $expected - $months;
                $notes[] = "{$missing} of the {$expected} months worked this year ".($missing === 1 ? 'is' : 'are').' not in the yearly tax: enter their pay and tax under Payroll > Tax before Mini HRIS.'
                    .($pph21 < 0 ? ' The refund is held back until then.' : '');
                $pph21 = max(0, $pph21);   // a refund worked out from part of the year would be wrong
            }
        } else {
            $method = 'ter';
            $rate = PayrollRules::terRate($status, $taxGross);
            $pph21 = PayrollRules::terTax($status, $taxGross);
        }
        if ($pph21 >= 0) {
            $add('deduction', 'pph21', 'PPh 21', $pph21, match ($method) {
                'ter' => 'TER '.PayrollRules::terCategory($status).' '.$num($rate / 100).'% × '.$rp($taxGross),
                'intern' => 'Pasal 17 rate × '.$rp($taxGross),
                default => "Yearly calculation, {$months} months",
            });
        } else {
            $add('earning', 'pph21_refund', 'PPh 21 refund (overpaid this year)', -$pph21, "Yearly calculation, {$months} months");
        }
        if ($method === 'annual' && $missingMonths) {
            $notes[] = 'Earlier months of this year are not locked yet: '.implode(', ', $missingMonths).'. Lock them first, so the yearly tax uses final numbers.';
        }

        // 6. Unused annual leave paid out on exit (UU 27/2026 Pasal 232(4)), final tax (PP 68/2009).
        $finalTax = 0;
        if ($leaving && ! $intern) {
            $days = $this->balances->available($e->id, LeaveType::byCode(LeaveType::ANNUAL)->id, (string) $last);
            if ($days > 0) {
                $payout = PayrollRules::days($wage, $days);
                $add('earning', 'leave_payout', 'Unused annual leave paid out', $payout, "{$num($days)} × {$dayRate}, UU 27/2026 Pasal 232(4)");
                $finalTax = PayrollRules::pesangonTax($payout);
                $add('deduction', 'final_tax', 'Final tax on the leave payout', $finalTax, 'PP 68/2009 (0% up to Rp 50.000.000)');
            }
        }

        // 7. PP 36 Pasal 63 deductions: together at most 50% of the pay (Pasal 65).
        $pay = $sum('earning') - $sum('deduction');
        $limit = intdiv(max(0, $sum('earning') - $sum('deduction', true)), 2);
        $other = 0;
        foreach ($items->where('type', 'deduction') as $item) {
            $amount = min($item->amount, $limit - $other);
            if ($amount < $item->amount) {
                $notes[] = $item->label().': '.$rp($item->amount - $amount).' not deducted, over the 50% limit (PP 36/2021 Pasal 65).';
            }
            $other += $amount;
            $add('deduction', 'deduction', $item->label(), $amount, $item->note);
        }
        $net = $pay - $other;

        // Checks.
        if (! $intern && $e->fixed_allowance > 0 && $e->base_salary * 4 < $wage * 3) {
            $notes[] = 'Basic salary is below 75% of basic + fixed allowance (UU 27/2026 Pasal 150).';
        }
        if (! $intern && $minWage > 0 && $wage < $minWage) {
            $notes[] = 'The monthly wage is below the minimum wage ('.$rp($minWage).').';
        }
        if ($net < 0) {
            $notes[] = 'Net pay is negative: check the deductions.';
        }
        // "Attendance counted up to ..." is the same for everyone: the payroll page shows it once.

        return [
            'employee' => $e,
            'payslip' => [
                'employee_number' => $e->employee_number, 'name' => $e->name, 'department' => $e->department->name ?? null,
                'position' => $e->position, 'employment_status' => $e->employment_status, 'ptkp_status' => $status,
                'tax_method' => $method, 'ter_rate_bp' => $rate,
                'bank_name' => $e->bank_name, 'bank_account_number' => $e->bank_account_number, 'bank_account_name' => $e->bank_account_name,
                'earnings' => $sum('earning'), 'tax_gross' => $taxGross,
                'employee_bpjs' => array_sum($bpjs['employee']), 'employer_bpjs' => array_sum($bpjs['employer']),
                'pph21' => $pph21, 'final_tax' => $finalTax, 'other_deductions' => $other, 'net_pay' => $net,
                'notes' => ['warnings' => array_values(array_filter($notes, 'is_string')), 'annual' => $notes['annual'] ?? null,
                    'bpjs' => ['wage' => $bpjsWage, 'jp_base' => $bpjs['jp_base'], 'kes_base' => $bpjs['kes_base']],   // for the BPJS report
                    'overtime_ids' => $overtimeIds,   // marked as paid by this run when it is locked
                    'exit' => $leaving,   // the leaver's last month was worked out here
                    'days' => ['working' => $monthDays, 'employed' => $employedDays, 'absent' => $absent, 'unpaid_leave' => $leave['unpaid'],
                        'counted_until' => $countedUntil?->toDateString()]],
            ],
            'lines' => $lines,
        ];
    }

    /**
     * Unpaid leave days, long-sickness cuts (in days' pay) and maternity days at 75% in the month.
     * Sickness and maternity are counted from the start of an unbroken run of requests.
     *
     * @param  list<int>  $ids
     * @return array<int, array{unpaid: float, sick: float, sick_days: int, maternity: int}>
     */
    private function leaveCuts(array $ids, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = DB::table('leave_requests')->join('leave_types', 'leave_types.id', '=', 'leave_requests.leave_type_id')
            ->join('employees', 'employees.id', '=', 'leave_requests.employee_id')
            ->where('leave_requests.status', LeaveRequest::APPROVED)
            ->whereIn('leave_requests.employee_id', $ids)
            ->whereIn('leave_types.code', ['unpaid', 'sick', 'maternity'])
            ->where('leave_requests.start_date', '<=', $end->toDateString())
            ->where('leave_requests.end_date', '>=', $start->subYears(2)->toDateString())
            ->orderBy('leave_requests.start_date')
            ->get(['leave_requests.employee_id', 'leave_requests.start_date', 'leave_requests.end_date', 'leave_requests.half_day',
                'leave_types.code', 'employees.join_date', 'employees.end_date as last_day']);

        $out = [];
        $spells = [];   // employee:code => [spell start, last end]
        foreach ($rows as $r) {
            $id = (int) $r->employee_id;
            $code = (string) $r->code;
            $from = substr((string) $r->start_date, 0, 10);
            $to = substr((string) $r->end_date, 0, 10);
            $out[$id] ??= ['unpaid' => 0.0, 'sick' => 0.0, 'sick_days' => 0, 'maternity' => 0];

            // An unbroken run: the next request starts by the next working (or calendar) day.
            $key = $id.':'.$code;
            $spellStart = $from;
            if (isset($spells[$key])) {
                $next = CarbonImmutable::parse($spells[$key][1])->addDay();
                while ($code !== 'maternity' && ! WorkTime::isWorkingDay($next)) {
                    $next = $next->addDay();
                }
                if ($from <= $next->toDateString()) {
                    $spellStart = $spells[$key][0];
                }
            }
            $spells[$key] = [$spellStart, max($to, $spells[$key][1] ?? $to)];

            $spell = CarbonImmutable::parse($spellStart);
            $first = max($from, $start->toDateString(), substr((string) $r->join_date, 0, 10));
            $last = min($to, $end->toDateString(), $r->last_day ? substr((string) $r->last_day, 0, 10) : $to);
            for ($d = CarbonImmutable::parse($first); $d->toDateString() <= $last; $d = $d->addDay()) {
                if ($code === 'maternity') {
                    $out[$id]['maternity'] += $d->gte($spell->addMonthsNoOverflow(4)) ? 1 : 0;   // months 5 and 6

                    continue;
                }
                if (! WorkTime::isWorkingDay($d)) {
                    continue;
                }
                if ($code === 'unpaid') {
                    $out[$id]['unpaid'] += $r->half_day ? 0.5 : 1.0;
                } else {
                    $cut = match (true) {
                        $d->gte($spell->addMonthsNoOverflow(12)) => 0.75,
                        $d->gte($spell->addMonthsNoOverflow(8)) => 0.5,
                        $d->gte($spell->addMonthsNoOverflow(4)) => 0.25,
                        default => 0.0,
                    };
                    $out[$id]['sick'] += $cut;
                    $out[$id]['sick_days'] += $cut > 0 ? 1 : 0;
                }
            }
        }

        return $out;
    }

    /**
     * This year's earlier payslips and "tax before Mini HRIS", for the yearly calculation.
     * Intern months are taxed per payment and left out (only counted, so the months expected
     * start after them); a final settlement adds its tax but is no month worked; a "tax before"
     * record that covers a month with a payslip here is left out (it would count it twice).
     *
     * @param  list<int>  $ids
     * @return array<int, Previous>
     */
    private function previousPayslips(array $ids, CarbonImmutable $start, bool $includeStart = false): array
    {
        $through = $includeStart ? $start : $start->subMonth();   // the last month counted
        if ($through->year !== $start->year || $ids === []) {
            return [];
        }
        $rows = DB::table('payslips')->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')
            ->whereIn('payslips.employee_id', $ids)
            ->whereBetween('payroll_runs.month', [$start->startOfYear()->toDateString(), $through->toDateString()])
            ->orderBy('payroll_runs.month')
            ->get(['payslips.id', 'payslips.employee_id', 'payslips.tax_gross', 'payslips.pph21', 'payslips.ptkp_status',
                'payslips.tax_method', 'payslips.settlement_for', 'payroll_runs.month']);
        $pension = DB::table('payslip_lines')->whereIn('payslip_id', $rows->pluck('id'))
            ->where('kind', 'deduction')->whereIn('code', ['jht', 'jp'])
            ->groupBy('payslip_id')->selectRaw('payslip_id, sum(amount) as total')->pluck('total', 'payslip_id');

        $out = [];
        $paidMonths = [];   // employee id => [month number => true]
        $blank = ['tax_gross' => 0, 'pph21' => 0, 'pension' => 0, 'months' => 0, 'status' => null, 'intern_months' => 0, 'overlap' => null];
        foreach ($rows as $r) {
            $id = (int) $r->employee_id;
            $month = (int) substr((string) $r->month, 5, 2);
            $out[$id] ??= $blank;
            if ($r->tax_method === 'intern') {
                $out[$id]['intern_months']++;
                $paidMonths[$id][$month] = true;

                continue;
            }
            $out[$id]['status'] ??= (string) $r->ptkp_status;
            $out[$id]['tax_gross'] += (int) $r->tax_gross;
            $out[$id]['pph21'] += (int) $r->pph21;
            $out[$id]['pension'] += (int) ($pension[$r->id] ?? 0);
            // A settlement is paid in a month after its exit month, so it is never inside this
            // range today; the check keeps it out of the month count if that ever changes.
            if ($r->settlement_for === null) {
                $out[$id]['months']++;
                $paidMonths[$id][$month] = true;
            }
        }

        // The months before Mini HRIS ran this person's payroll ("Tax before Mini HRIS").
        foreach (TaxOpeningBalance::where('year', $start->year)->where('to_month', '<=', $through->month)->whereIn('employee_id', $ids)->get() as $o) {
            $out[$o->employee_id] ??= $blank;
            if (array_filter(range($o->from_month, $o->to_month), fn (int $m) => isset($paidMonths[$o->employee_id][$m]))) {
                $out[$o->employee_id]['overlap'] = $o->period();

                continue;
            }
            $out[$o->employee_id]['tax_gross'] += $o->tax_gross;
            $out[$o->employee_id]['pph21'] += $o->pph21;
            $out[$o->employee_id]['pension'] += $o->pension;
            $out[$o->employee_id]['months'] += $o->months();
        }

        return $out;
    }

    /**
     * Earlier months of the year whose run is still a draft (so the yearly tax may change).
     *
     * @return list<string>
     */
    private function monthsWithoutLockedRun(CarbonImmutable $start): array
    {
        return array_values(PayrollRun::where('status', PayrollRun::DRAFT)
            ->whereBetween('month', [$start->startOfYear()->toDateString(), $start->subMonth()->toDateString()])
            ->orderBy('month')->get()->map(fn (PayrollRun $r) => $r->month->format('M Y'))->all());
    }
}
