<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Approved overtime for a month: per request (for the export) and per employee (for the page
 * and the monthly recap). Paid time and pay come from OvertimeCalculator, so the overtime page,
 * the recap and the export always agree.
 */
class OvertimeReport
{
    public function __construct(private OvertimeCalculator $calculator) {}

    /**
     * @return array{month: CarbonImmutable, lines: list<array{request: OvertimeRequest, pay: array<string, mixed>}>,
     *     employees: list<array{employee: Employee, requests: int, paid: int, units: float, amount: int, unpaid: int}>,
     *     totals: array{requests: int, paid: int, units: float, amount: int, unpaid: int}}
     */
    public function forMonth(CarbonImmutable $month, string $search = ''): array
    {
        $start = $month->startOfMonth();
        $requests = OvertimeRequest::with(['employee:id,name,employee_number,base_salary,fixed_allowance,department_id', 'employee.department:id,name', 'decider:id,name'])
            ->where('status', OvertimeRequest::APPROVED)
            ->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->when(trim($search) !== '', fn ($q) => $q->whereIn('employee_id', Employee::search(trim($search))->select('id')))
            ->orderBy('date')->orderBy('start_time')->orderBy('id')
            ->get();
        $pay = $this->calculator->forRequests($requests);

        $lines = [];
        $byEmployee = [];
        foreach ($requests as $r) {
            $p = $pay[$r->id];
            $lines[] = ['request' => $r, 'pay' => $p];
            $row = $byEmployee[$r->employee_id] ?? ['employee' => $r->employee, 'requests' => 0, 'paid' => 0, 'units' => 0.0, 'amount' => 0, 'unpaid' => 0];
            $row['requests']++;
            $row['paid'] += $p['paid'];
            $row['units'] += $p['units'];
            $row['amount'] += $p['amount'];
            $row['unpaid'] += $p['paid'] === 0 ? 1 : 0;   // approved, but nothing clocked
            $byEmployee[$r->employee_id] = $row;
        }
        usort($byEmployee, fn (array $a, array $b) => strcmp($a['employee']->name, $b['employee']->name));

        $sum = fn (string $key) => array_sum(array_column($byEmployee, $key));

        return [
            'month' => $start,
            'lines' => $lines,
            'employees' => $byEmployee,
            'totals' => ['requests' => (int) $sum('requests'), 'paid' => (int) $sum('paid'), 'units' => (float) $sum('units'),
                'amount' => (int) $sum('amount'), 'unpaid' => (int) $sum('unpaid')],
        ];
    }

    /**
     * Overtime approved after its month's payroll was locked: paid in the first open month after
     * it (docs/research/17). A request counts here when its month is locked or paid, no run has
     * paid it yet, and no month between is still a draft (that earlier draft pays it first).
     *
     * @param  list<int>  $employeeIds
     *                                  'late' is false for someone who had no payslip in that month (they joined after its last
     *                                  working day): it is their first payday, nothing was paid late.
     * @return array<int, list<array{month: CarbonImmutable, ids: list<int>, paid: int, units: float, amount: int, late: bool}>>
     */
    public function late(CarbonImmutable $month, array $employeeIds): array
    {
        $start = $month->startOfMonth();
        $runs = PayrollRun::where('month', '<', $start->toDateString())->orderBy('month')->get(['id', 'month', 'status'])
            ->keyBy(fn (PayrollRun $r) => $r->month->format('Y-m'));
        $closed = $runs->reject(fn (PayrollRun $r) => $r->isDraft());
        if ($closed->isEmpty() || $employeeIds === []) {
            return [];
        }
        $drafts = $runs->filter(fn (PayrollRun $r) => $r->isDraft())->keys()->all();

        $requests = OvertimeRequest::with('employee:id,base_salary,fixed_allowance')
            ->where('status', OvertimeRequest::APPROVED)->whereNull('payroll_run_id')->whereIn('employee_id', $employeeIds)
            ->whereBetween('date', [$closed->first()->month->toDateString(), $start->subDay()->toDateString()])
            ->orderBy('date')->orderBy('id')->get()
            ->filter(function (OvertimeRequest $r) use ($closed, $drafts) {
                $m = $r->date->format('Y-m');

                return isset($closed[$m]) && ! array_filter($drafts, fn (string $d) => $d > $m);
            })->values();

        $hadPayslip = DB::table('payslips')->whereIn('payroll_run_id', $closed->pluck('id'))
            ->whereIn('employee_id', $requests->pluck('employee_id')->unique()->all())->get(['employee_id', 'payroll_run_id'])
            ->mapWithKeys(fn (object $p) => [$p->employee_id.'|'.$p->payroll_run_id => true]);

        $out = [];
        foreach ($this->calculator->forRequests($requests) as $id => $p) {
            $r = $requests->firstWhere('id', $id);
            $key = $r->date->format('Y-m');
            $row = $out[$r->employee_id][$key] ?? ['month' => $r->date->startOfMonth(), 'ids' => [], 'paid' => 0, 'units' => 0.0, 'amount' => 0,
                'late' => $hadPayslip->has($r->employee_id.'|'.$closed[$key]->id)];
            $row['ids'][] = (int) $id;
            $row['paid'] += $p['paid'];
            $row['units'] += $p['units'];
            $row['amount'] += $p['amount'];
            $out[$r->employee_id][$key] = $row;
        }

        return array_map('array_values', $out);
    }

    /**
     * Paid overtime minutes per employee between two dates, for the monthly recap.
     *
     * @param  array<int, int>  $employeeIds
     * @return array<int, int>
     */
    public function paidMinutes(array $employeeIds, string $from, string $to): array
    {
        $requests = OvertimeRequest::with('employee:id,base_salary,fixed_allowance')
            ->where('status', OvertimeRequest::APPROVED)->whereIn('employee_id', $employeeIds)
            ->whereBetween('date', [$from, $to])->get();

        $out = [];
        foreach ($this->calculator->forRequests($requests) as $id => $p) {
            $employeeId = $requests->firstWhere('id', $id)?->employee_id;
            if ($employeeId !== null) {
                $out[$employeeId] = ($out[$employeeId] ?? 0) + $p['paid'];
            }
        }

        return $out;
    }
}
