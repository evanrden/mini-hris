<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use App\Services\LeaveBalances;
use App\Services\PayrollService;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Whole payslips (docs/research/16 §9). Test clock: Tuesday 10 Nov 2026, so November's
 * attendance is counted up to Monday 9 Nov; office days Monday-Friday.
 */
class PayrollCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hr = User::factory()->create(['role' => Role::Admin]);
    }

    private function employee(array $attributes = []): Employee
    {
        return Employee::factory()->create(['join_date' => '2025-01-06', 'end_date' => null, 'employment_status' => 'permanent',
            'probation_end_date' => null, 'contract_end_date' => null, 'gender' => 'M', 'ptkp_status' => 'TK/0',
            'husband_no_income' => false, 'base_salary' => 8_000_000, 'fixed_allowance' => 1_000_000, ...$attributes]);
    }

    /** Clocked in on every working day from $from to $to (while employed), except $skip. */
    private function attend(Employee $e, string $from, string $to, array $skip = []): void
    {
        $rows = [];
        for ($d = CarbonImmutable::parse($from); $d->toDateString() <= $to; $d = $d->addDay()) {
            $date = $d->toDateString();
            if (WorkTime::isWorkingDay($d) && $e->isEmployedOn($d) && ! in_array($date, $skip, true)) {
                $rows[] = ['employee_id' => $e->id, 'date' => $date, 'clock_in' => "{$date} 07:55:00", 'clock_out' => "{$date} 17:05:00",
                    'created_at' => now(), 'updated_at' => now()];
            }
        }
        DB::table('attendances')->insert($rows);
    }

    private function service(): PayrollService
    {
        return app(PayrollService::class);
    }

    private function payslip(string $month, Employee $e): Payslip
    {
        $run = $this->service()->calculate(CarbonImmutable::parse($month), $this->hr);

        return $run->payslips()->where('employee_id', $e->id)->with('lines')->firstOrFail();
    }

    /** Calculate and lock each month from $from to $to. */
    private function lockMonths(string $from, string $to): void
    {
        for ($m = CarbonImmutable::parse($from); $m->lte(CarbonImmutable::parse($to)); $m = $m->addMonth()) {
            $this->service()->lock($this->service()->runFor($m), $this->hr);
        }
    }

    private function leave(Employee $e, string $type, string $from, string $to, bool $half = false): void
    {
        LeaveRequest::create(['employee_id' => $e->id, 'leave_type_id' => LeaveType::byCode($type)->id, 'start_date' => $from,
            'end_date' => $to, 'half_day' => $half, 'days' => 1, 'reason' => 'Test', 'status' => LeaveRequest::APPROVED]);
    }

    public function test_a_november_payslip_with_ter(): void
    {
        $e = $this->employee();
        $this->attend($e, '2026-11-01', '2026-11-09');
        $p = $this->payslip('2026-11-01', $e);

        $this->assertSame('ter', $p->tax_method);
        $this->assertSame(175, $p->ter_rate_bp);
        $this->assertSame(9_000_000, $p->earnings);
        $this->assertSame(9_408_600, $p->tax_gross);       // + employer JKK, JKM and Kesehatan
        $this->assertSame(164_650, $p->pph21);
        $this->assertSame(360_000, $p->employee_bpjs);
        $this->assertSame(921_600, $p->employer_bpjs);
        $this->assertSame(8_475_350, $p->net_pay);
        $this->assertSame(0, $p->line('absence', 'deduction'));
    }

    public function test_a_july_joiner_is_refunded_in_december(): void
    {
        $this->travelTo('2026-12-01 09:00');
        $e = $this->employee(['join_date' => '2026-07-01']);
        $this->attend($e, '2026-07-01', '2026-11-30');
        $this->lockMonths('2026-07-01', '2026-11-01');
        $this->assertSame([164_650], Payslip::where('employee_id', $e->id)->pluck('pph21')->unique()->values()->all());

        $p = $this->payslip('2026-12-01', $e);
        $this->assertSame('annual', $p->tax_method);
        $this->assertSame(-823_250, $p->pph21);
        $this->assertSame(823_250, $p->line('pph21_refund'));
        $this->assertSame(9_463_250, $p->net_pay);
        $this->assertSame(6, $p->notes['annual']['months']);
    }

    public function test_a_september_leaver_gets_the_yearly_tax_and_unused_leave_paid_out(): void
    {
        $e = $this->employee(['join_date' => '2020-01-01', 'end_date' => '2026-09-30', 'ptkp_status' => 'K/1',
            'base_salary' => 15_000_000, 'fixed_allowance' => 0]);
        $this->attend($e, '2026-01-01', '2026-09-30');
        $balances = app(LeaveBalances::class);
        $balances->grantAllDue(CarbonImmutable::parse('2026-09-30'));
        $balances->adjust($e, LeaveType::byCode(LeaveType::ANNUAL), -7, 'Taken before Mini HRIS', $this->hr);
        $this->lockMonths('2026-01-01', '2026-08-01');
        $this->assertSame(8 * 933_660, (int) Payslip::where('employee_id', $e->id)->sum('pph21'));

        $p = $this->payslip('2026-09-01', $e);
        $this->assertSame('annual', $p->tax_method);
        $this->assertSame(68_862_000, $p->notes['annual']['pkp']);
        $this->assertSame(4_329_300, $p->notes['annual']['annual_tax']);
        $this->assertSame(-3_139_980, $p->pph21);
        $this->assertSame(3_571_429, $p->line('leave_payout'));     // 5 days x 15,000,000 / 21
        $this->assertSame(0, $p->final_tax);                        // PP 68/2009: 0% up to 50M
        $this->assertSame(15_561_000, $p->tax_gross);               // the payout isn't in it
        $this->assertFalse($p->lines->firstWhere('code', 'leave_payout')->taxable);   // nor in the BPA1 income
        $this->assertSame(15_000_000 - 530_863 + 3_139_980 + 3_571_429, $p->net_pay);
    }

    public function test_a_married_woman_is_taxed_as_tk0_unless_her_husband_has_no_income(): void
    {
        $e = $this->employee(['gender' => 'F', 'ptkp_status' => 'K/2']);
        $this->attend($e, '2026-11-01', '2026-11-09');
        $p = $this->payslip('2026-11-01', $e);
        $this->assertSame('TK/0', $p->ptkp_status);
        $this->assertSame(164_650, $p->pph21);
        $this->assertStringContainsString("married woman's PTKP", implode(' ', $p->notes['warnings']));

        $e->update(['husband_no_income' => true]);
        $p = $this->payslip('2026-11-01', $e);
        $this->assertSame('K/2', $p->ptkp_status);
        $this->assertSame(150, $p->ter_rate_bp);                          // TER B, 9,200,001-10,750,000
        $this->assertSame(141_129, $p->pph21);
    }

    public function test_the_ptkp_status_of_january_holds_for_the_year(): void
    {
        $e = $this->employee(['join_date' => '2026-10-01']);
        $this->attend($e, '2026-10-01', '2026-11-09');
        $this->lockMonths('2026-10-01', '2026-10-01');
        $e->update(['ptkp_status' => 'K/1']);   // married in November

        $p = $this->payslip('2026-11-01', $e);
        $this->assertSame('TK/0', $p->ptkp_status);
        $this->assertStringContainsString('fixed on 1 January', implode(' ', $p->notes['warnings']));
    }

    public function test_a_mid_month_joiner_is_paid_for_the_working_days_but_bpjs_is_the_whole_month(): void
    {
        $e = $this->employee(['join_date' => '2026-11-16', 'base_salary' => 10_500_000, 'fixed_allowance' => 0]);
        $p = $this->payslip('2026-11-01', $e);
        $this->assertSame(5_500_000, $p->line('basic'));            // 11 of 21 working days
        $this->assertSame('11 of 21 working days', $p->lines->firstWhere('code', 'basic')->basis);
        $this->assertSame(210_000, $p->line('jht', 'deduction'));   // 2% of 10,500,000
    }

    public function test_absent_days_and_unpaid_leave_are_cut_at_a_21st_of_the_month(): void
    {
        $e = $this->employee();
        $this->attend($e, '2026-11-01', '2026-11-09', ['2026-11-04', '2026-11-05', '2026-11-06']);
        $this->leave($e, 'unpaid', '2026-11-06', '2026-11-06', true);   // half of the 6th: ½A
        $this->leave($e, 'unpaid', '2026-11-12', '2026-11-12');
        $p = $this->payslip('2026-11-01', $e);

        $this->assertSame(1_071_429, $p->line('absence', 'deduction'));       // 2.5 days x 428,571.43
        $this->assertSame(642_857, $p->line('unpaid_leave', 'deduction'));    // 1.5 days
        $this->assertSame(9_000_000 - 1_071_429 - 642_857 + 408_600, $p->tax_gross);
    }

    public function test_hr_can_waive_the_absent_days_for_a_person(): void
    {
        $e = $this->employee();
        $this->attend($e, '2026-11-01', '2026-11-09', ['2026-11-04']);
        $this->service()->addItem(CarbonImmutable::parse('2026-11-01'), ['employee_id' => $e->id, 'type' => 'waive_absence',
            'note' => 'Flood, office closed for him'], $this->hr);
        $p = $this->payslip('2026-11-01', $e);
        $this->assertSame(0, $p->line('absence', 'deduction'));
        $this->assertStringContainsString('Flood, office closed for him', implode(' ', $p->notes['warnings']));
    }

    public function test_long_sickness_is_paid_75_then_50_percent(): void
    {
        $e = $this->employee(['base_salary' => 9_000_000, 'fixed_allowance' => 0]);
        // Two requests with only a weekend between them are one spell from 1 Jun.
        $this->leave($e, 'sick', '2026-06-01', '2026-07-31');
        $this->leave($e, 'sick', '2026-08-03', '2026-11-30');
        $p = $this->payslip('2026-11-01', $e);
        $this->assertSame(2_250_000, $p->line('sick_pay', 'deduction'));   // months 5-8: 75% paid

        $f = $this->employee(['base_salary' => 9_000_000, 'fixed_allowance' => 0]);
        $this->leave($f, 'sick', '2026-03-02', '2026-11-30');
        $this->assertSame(4_500_000, $this->payslip('2026-11-01', $f)->line('sick_pay', 'deduction'));   // month 9: 50%
    }

    public function test_a_break_in_sickness_starts_the_count_again(): void
    {
        $e = $this->employee(['base_salary' => 9_000_000, 'fixed_allowance' => 0]);
        $this->leave($e, 'sick', '2026-06-01', '2026-07-31');
        $this->leave($e, 'sick', '2026-08-04', '2026-11-30');   // back at work on Mon 3 Aug
        $this->assertSame(0, $this->payslip('2026-11-01', $e)->line('sick_pay', 'deduction'));
    }

    public function test_months_five_and_six_of_maternity_are_paid_75_percent(): void
    {
        $e = $this->employee(['gender' => 'F', 'base_salary' => 9_000_000, 'fixed_allowance' => 0]);
        $this->leave($e, 'maternity', '2026-07-01', '2026-12-31');
        $this->assertSame(2_250_000, $this->payslip('2026-11-01', $e)->line('maternity_pay', 'deduction'));
        $this->assertSame(0, $this->payslip('2026-10-01', $e)->line('maternity_pay', 'deduction'));   // month 4: full
    }

    public function test_overtime_thr_and_bonus_are_taxed_but_not_in_bpjs(): void
    {
        $e = $this->employee();
        $this->attend($e, '2026-11-01', '2026-11-09');
        DB::table('attendances')->where('employee_id', $e->id)->where('date', '2026-11-09')->update(['clock_out' => '2026-11-09 19:00:00']);
        OvertimeRequest::create(['employee_id' => $e->id, 'date' => '2026-11-09', 'start_time' => '17:00', 'end_time' => '19:00',
            'break_minutes' => 0, 'planned_minutes' => 120, 'reason' => 'Stock count', 'status' => OvertimeRequest::APPROVED,
            'consent_at' => now(), 'decided_at' => now()]);
        $this->service()->addItem(CarbonImmutable::parse('2026-11-01'), ['employee_id' => $e->id, 'type' => 'bonus', 'amount' => 2_000_000, 'note' => 'Target met'], $this->hr);
        $p = $this->payslip('2026-11-01', $e);

        $this->assertSame(182_081, $p->line('overtime'));            // 3.5 rate hours x 9,000,000 / 173
        $this->assertSame(2_000_000, $p->line('bonus'));
        $this->assertSame(9_408_600 + 182_081 + 2_000_000, $p->tax_gross);
        $this->assertSame(360_000, $p->employee_bpjs);               // still on 9,000,000
    }

    public function test_pasal_63_deductions_stop_at_half_the_pay(): void
    {
        $e = $this->employee();
        $this->attend($e, '2026-11-01', '2026-11-09');
        $this->service()->addItem(CarbonImmutable::parse('2026-11-01'), ['employee_id' => $e->id, 'type' => 'deduction',
            'deduction_kind' => 'advance', 'amount' => 6_000_000, 'note' => 'Advance of 2 Nov, signed'], $this->hr);
        $p = $this->payslip('2026-11-01', $e);
        $this->assertSame(4_500_000, $p->other_deductions);
        $this->assertSame(8_475_350 - 4_500_000, $p->net_pay);
        $this->assertStringContainsString('Rp 1.500.000 not deducted', implode(' ', $p->notes['warnings']));
    }

    public function test_only_the_pasal_63_kinds_of_deduction_are_allowed(): void
    {
        $e = $this->employee();
        $this->expectException(ValidationException::class);
        $this->service()->addItem(CarbonImmutable::parse('2026-11-01'), ['employee_id' => $e->id, 'type' => 'deduction',
            'deduction_kind' => 'uniform', 'amount' => 100_000, 'note' => 'Uniform'], $this->hr);
    }

    public function test_interns_pay_pasal_17_and_get_jkk_and_jkm_on_the_minimum_wage(): void
    {
        config(['hris.min_wage' => 5_729_876]);
        $e = $this->employee(['employment_status' => 'intern', 'base_salary' => 3_600_000, 'fixed_allowance' => 0]);
        $this->attend($e, '2026-11-01', '2026-11-09');
        $p = $this->payslip('2026-11-01', $e);
        $this->assertSame('intern', $p->tax_method);
        $this->assertSame(180_000, $p->pph21);
        $this->assertSame(0, $p->employee_bpjs);
        $this->assertSame(13_752 + 17_190, $p->employer_bpjs);       // 0.24% and 0.3% of 5,729,876
        $this->assertSame(3_420_000, $p->net_pay);
    }

    public function test_the_75_percent_basic_and_minimum_wage_checks(): void
    {
        config(['hris.min_wage' => 5_729_876]);
        $e = $this->employee(['base_salary' => 3_000_000, 'fixed_allowance' => 2_000_000]);
        $warnings = implode(' ', $this->payslip('2026-11-01', $e)->notes['warnings']);
        $this->assertStringContainsString('below 75%', $warnings);
        $this->assertStringContainsString('below the minimum wage', $warnings);
    }

    public function test_locking_recalculates_and_freezes(): void
    {
        $this->travelTo('2026-12-01 09:00');
        $e = $this->employee();
        $this->attend($e, '2026-11-01', '2026-11-30');
        $run = $this->service()->calculate(CarbonImmutable::parse('2026-11-01'), $this->hr);
        $e->update(['base_salary' => 10_000_000]);
        $run = $this->service()->lock($run, $this->hr);
        $this->assertSame(PayrollRun::LOCKED, $run->status);
        $this->assertSame(10_000_000, $run->payslips()->first()->line('basic'));   // the lock recalculated

        try {
            $this->service()->calculate(CarbonImmutable::parse('2026-11-01'), $this->hr);
            $this->fail('A locked run was recalculated.');
        } catch (ValidationException) {
        }
        $this->expectException(ValidationException::class);
        $this->service()->addItem(CarbonImmutable::parse('2026-11-01'), ['employee_id' => $e->id, 'type' => 'bonus', 'amount' => 1, 'note' => 'Late bonus'], $this->hr);
    }

    public function test_months_are_locked_in_order_and_unlocked_in_reverse(): void
    {
        $this->travelTo('2026-12-01 09:00');   // November can be locked once its last working day is over
        $e = $this->employee();
        $this->attend($e, '2026-10-01', '2026-11-30');
        $october = $this->service()->calculate(CarbonImmutable::parse('2026-10-01'), $this->hr);
        $november = $this->service()->calculate(CarbonImmutable::parse('2026-11-01'), $this->hr);

        try {
            $this->service()->lock($november, $this->hr);
            $this->fail('November was locked before October.');
        } catch (ValidationException $ex) {
            $this->assertStringContainsString('Lock October 2026 first', $ex->getMessage());
        }
        $this->service()->lock($october, $this->hr);
        $this->service()->lock($november->fresh(), $this->hr);

        try {
            $this->service()->unlock($october->fresh(), $this->hr, 'Wrong overtime');
            $this->fail('October was unlocked under a locked November.');
        } catch (ValidationException $ex) {
            $this->assertStringContainsString('November 2026 is locked', $ex->getMessage());
        }
        $this->service()->unlock($november->fresh(), $this->hr, 'Wrong overtime');
        $this->assertSame(PayrollRun::DRAFT, $november->fresh()->status);
        $this->assertSame('Wrong overtime', collect($november->fresh()->history)->last()['note']);
    }

    public function test_only_an_admin_unlocks_and_a_paid_run_never(): void
    {
        $this->travelTo('2026-12-01 09:00');
        $e = $this->employee();
        $this->attend($e, '2026-11-01', '2026-11-30');
        $run = $this->service()->lock($this->service()->runFor(CarbonImmutable::parse('2026-11-01')), $this->hr);

        $hr = User::factory()->create(['role' => Role::Hr]);
        try {
            $this->service()->unlock($run, $hr, 'Wrong overtime');
            $this->fail('HR unlocked a run.');
        } catch (ValidationException) {
        }
        try {
            $this->service()->unlock($run, $this->hr, 'oops');
            $this->fail('Unlocked without a real reason.');
        } catch (ValidationException) {
        }

        $this->service()->markPaid($run, $this->hr, '2026-11-25');
        $this->assertSame('2026-11-25', $run->fresh()->pay_date->toDateString());
        $this->expectException(ValidationException::class);
        $this->service()->unlock($run->fresh(), $this->hr, 'Wrong overtime');
    }

    public function test_a_payslip_keeps_the_details_of_its_time(): void
    {
        $this->travelTo('2026-12-01 09:00');
        $e = $this->employee(['position' => 'Payroll Officer', 'bank_name' => 'BCA', 'bank_account_number' => '1234567890']);
        $run = $this->service()->lock($this->service()->runFor(CarbonImmutable::parse('2026-11-01')), $this->hr);
        $e->update(['position' => 'HR Manager', 'bank_account_number' => '999']);

        $p = $run->payslips()->first();
        $this->assertSame('Payroll Officer', $p->position);
        $this->assertSame('1234567890', $p->bank_account_number);
        $this->assertNotSame('1234567890', DB::table('payslips')->value('bank_account_number'));   // encrypted
        $this->assertArrayNotHasKey('bank_account_number', $p->toArray());
    }

    public function test_an_employee_with_a_payslip_cannot_be_deleted(): void
    {
        $e = $this->employee();
        $this->service()->calculate(CarbonImmutable::parse('2026-11-01'), $this->hr);
        $this->expectException(QueryException::class);
        $e->delete();
    }

    public function test_the_employees_page_deactivates_someone_with_a_payslip(): void
    {
        $e = $this->employee();
        $this->service()->calculate(CarbonImmutable::parse('2026-11-01'), $this->hr);
        $this->actingAs($this->hr);

        Livewire::test('pages::employees.index')->call('confirmDelete', $e->id)
            ->assertSee('They also have 1 payslip; payslips are kept for good.')
            ->call('delete');
        $this->assertSame('2026-11-10', $e->fresh()->end_date->toDateString());
    }

    public function test_items_belong_to_months_the_person_works(): void
    {
        $e = $this->employee(['join_date' => '2026-12-01']);
        $this->expectException(ValidationException::class);
        $this->service()->addItem(CarbonImmutable::parse('2026-11-01'), ['employee_id' => $e->id, 'type' => 'bonus', 'amount' => 1_000, 'note' => 'Sign-on'], $this->hr);
    }

    public function test_a_waived_month_does_not_double(): void
    {
        $e = $this->employee();
        $item = ['employee_id' => $e->id, 'type' => 'waive_absence', 'note' => 'Flood'];
        $this->service()->addItem(CarbonImmutable::parse('2026-11-01'), $item, $this->hr);
        $this->expectException(ValidationException::class);
        $this->service()->addItem(CarbonImmutable::parse('2026-11-01'), $item, $this->hr);
        $this->assertSame(1, PayrollItem::count());
    }
}
