<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use App\Services\LeaveBalances;
use App\Services\OvertimeService;
use App\Services\PayrollService;
use App\Services\TaxOpeningBalances;
use App\Support\PayrollRules;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review 7, batch A: money bugs in the locked-month, settlement and tax-before code
 * (mini-hris-notes/code-reviews/review7-code.md, review7-data.md).
 */
class PayrollReview7Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => Role::Admin]);
    }

    private function emp(array $attrs = []): Employee
    {
        return Employee::factory()->create($attrs + ['join_date' => '2020-01-01', 'end_date' => null, 'employment_status' => 'permanent',
            'probation_end_date' => null, 'contract_end_date' => null, 'gender' => 'M', 'ptkp_status' => 'TK/0', 'birth_date' => '1985-03-03',
            'nik' => null, 'base_salary' => 10_000_000, 'fixed_allowance' => 0, 'jp_deferred' => false]);
    }

    private function attend(Employee $e, string $from, string $to): void
    {
        $rows = [];
        for ($d = CarbonImmutable::parse($from); $d->toDateString() <= $to; $d = $d->addDay()) {
            if (WorkTime::isWorkingDay($d)) {
                $date = $d->toDateString();
                $rows[] = ['employee_id' => $e->id, 'date' => $date, 'clock_in' => "{$date} 07:55:00", 'clock_out' => "{$date} 19:30:00"];
            }
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('attendances')->insert($chunk);
        }
    }

    private function svc(): PayrollService
    {
        return app(PayrollService::class);
    }

    private function lock(string $month): PayrollRun
    {
        return $this->svc()->lock($this->svc()->runFor(CarbonImmutable::parse($month)), $this->admin);
    }

    private function calc(string $month, Employee $e): ?Payslip
    {
        return $this->svc()->calculate(CarbonImmutable::parse($month), $this->admin)->payslips()->with('lines')->where('employee_id', $e->id)->first();
    }

    private function overtime(Employee $e, string $date): OvertimeRequest
    {
        return app(OvertimeService::class)->file(['employee_id' => $e->id, 'date' => $date, 'start_time' => '17:00', 'end_time' => '19:00',
            'break_minutes' => 0, 'reason' => 'Handover', 'consent' => true], $this->admin);
    }

    private function message(callable $fn): string
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return (string) collect($e->errors())->flatten()->first();
        }
        $this->fail('Expected a validation error.');
    }

    public function test_late_overtime_of_someone_who_left_on_time_is_paid_once_with_the_last_months_tax(): void
    {
        $this->travelTo('2026-12-02 09:00');
        $e = $this->emp(['end_date' => '2026-10-30']);
        $this->attend($e, '2026-10-01', '2026-10-30');
        $r = $this->overtime($e, '2026-10-14');
        $october = $this->lock('2026-10-01');
        $this->assertSame('annual', $october->payslips()->first()->tax_method);   // the exit was known: yearly tax done
        app(OvertimeService::class)->approve($r, $this->admin);   // after October was locked

        $p = $this->calc('2026-11-01', $e);
        $amount = $p->line('overtime_late');
        $this->assertGreaterThan(0, $amount);
        $this->assertSame([null, 0, 0], [$p->lines->firstWhere('code', 'leave_payout'), $p->line('basic'), $p->employee_bpjs]);
        $this->assertSame($amount, $p->tax_gross);
        $this->assertStringContainsString('Overtime approved after October 2026 was locked changes the yearly tax of', implode(' ', $p->notes['warnings']));
        $this->assertSame($p->notes['annual']['due'], $p->pph21);   // the yearly tax redone with the overtime in it

        $november = $this->lock('2026-11-01');
        $this->assertSame($november->id, $r->fresh()->payroll_run_id);
        $this->assertNull($this->calc('2026-12-01', $e));   // nothing left to pay
    }

    public function test_more_late_overtime_after_a_final_settlement_is_paid_too(): void
    {
        $this->travelTo('2026-12-02 09:00');
        $e = $this->emp();
        $this->attend($e, '2026-09-01', '2026-11-30');
        app(LeaveBalances::class)->grantAllDue(CarbonImmutable::parse('2026-09-30'));
        // Too much tax withheld before Mini HRIS, so the settlement refunds some.
        app(TaxOpeningBalances::class)->save(['employee_id' => $e->id, 'year' => 2026, 'from_month' => 1, 'to_month' => 8,
            'tax_gross' => 8 * 10_000_000, 'pension' => 0, 'pph21' => 8 * 1_000_000], $this->admin);
        $r = $this->overtime($e, '2026-09-14');
        $september = $this->lock('2026-09-01');
        $this->svc()->markPaid($september, $this->admin, '2026-09-30');
        $e->update(['end_date' => '2026-09-30']);   // recorded late
        $october = $this->lock('2026-10-01');
        $settlement = $october->payslips()->with('lines')->where('employee_id', $e->id)->first();
        $this->assertNotNull($settlement->settlement_for);
        $this->assertGreaterThan(0, $settlement->line('leave_payout'));
        $this->assertLessThan(0, $settlement->pph21);
        app(OvertimeService::class)->approve($r, $this->admin);

        $p = $this->calc('2026-11-01', $e);
        $this->assertGreaterThan(0, $p->line('overtime_late'));
        $this->assertSame(0, $p->line('leave_payout'));   // paid once, in October
        // The yearly figures include October's settlement: its refund counts as tax already settled.
        $this->assertSame(8_000_000 + (int) Payslip::where('employee_id', $e->id)->where('id', '!=', $p->id)->sum('pph21'), $p->notes['annual']['withheld']);
        $this->assertSame(9, $p->notes['annual']['months']);   // Jan-Aug before Mini HRIS + September; the settlement is no month worked
    }

    public function test_a_december_exit_recorded_after_december_was_paid_pays_the_leave(): void
    {
        $this->travelTo('2027-01-05 09:00');
        $e = $this->emp(['base_salary' => 15_000_000]);
        $this->attend($e, '2026-12-01', '2026-12-31');
        app(LeaveBalances::class)->grantAllDue(CarbonImmutable::parse('2026-12-15'));
        $days = app(LeaveBalances::class)->available($e->id, LeaveType::byCode(LeaveType::ANNUAL)->id, '2026-12-15');
        $december = $this->lock('2026-12-01');
        $this->svc()->markPaid($december, $this->admin, '2026-12-31');
        $e->update(['end_date' => '2026-12-15']);

        $p = $this->calc('2027-01-01', $e);
        $this->assertSame('2026-12-01', $p->settlement_for->toDateString());
        $this->assertSame(PayrollRules::days(15_000_000, $days), $p->line('leave_payout'));
        $this->assertSame(0, $p->pph21);   // December's yearly tax already covered the year
        $this->assertNull($p->lines->firstWhere('code', 'pph21_correction'));
        $this->assertStringContainsString("December 2026's yearly tax already covered the year: the unused leave is still due (BP21, code 21-401-01).", implode(' ', $p->notes['warnings']));
    }

    public function test_months_lock_in_order_across_the_new_year(): void
    {
        $this->travelTo('2027-02-02 09:00');
        $this->emp();
        $this->lock('2026-11-01');
        $this->assertSame('Lock December 2026 first (calculate it): months are locked in order, because the yearly tax adds them up.',
            $this->message(fn () => $this->lock('2027-01-01')));

        $this->lock('2026-12-01');
        $january = $this->lock('2027-01-01');
        $this->assertSame('January 2027 is locked and was worked out on top of this month. Unlock that first.',
            $this->message(fn () => $this->svc()->unlock(PayrollRun::where('month', '2026-12-01')->first(), $this->admin, 'Wrong bonus')));
        $this->assertSame(PayrollRun::LOCKED, $january->fresh()->status);
    }

    public function test_the_last_working_day_cant_change_once_the_final_pay_is_locked(): void
    {
        $this->travelTo('2026-12-02 09:00');
        $e = $this->emp(['nik' => null]);
        $this->attend($e, '2026-10-01', '2026-10-20');
        $october = $this->lock('2026-10-01');
        $this->svc()->markPaid($october, $this->admin, '2026-10-30');
        $e->update(['end_date' => '2026-10-20']);
        $this->lock('2026-11-01');   // the final settlement
        $this->actingAs($this->admin);
        $message = "{$e->name}'s final pay is on November 2026's payroll, which is locked: the last working day can't change any more. To hire them again, add them as a new employee.";

        foreach (['', '2026-10-30'] as $value) {
            $this->assertSame([$message], Livewire::test('pages::employees.index')->call('edit', $e->id)->set('end_date', $value)->call('save')
                ->errors()->get('end_date'), "end date '{$value}'");
        }
        $this->assertSame('2026-10-20', $e->fresh()->end_date->toDateString());
    }

    public function test_deactivating_checks_the_payroll_too(): void
    {
        $this->travelTo('2026-10-31 10:00');   // a Saturday: October can be locked already
        $e = $this->emp();
        $this->attend($e, '2026-10-01', '2026-10-30');
        $this->lock('2026-10-01');
        $this->actingAs($this->admin);

        Livewire::test('pages::employees.index')->call('confirmDelete', $e->id)->call('delete');
        $this->assertNull($e->fresh()->end_date);   // October is locked: an admin unlocks it first
    }

    public function test_an_intern_made_permanent_gets_the_december_refund(): void
    {
        $this->travelTo('2026-12-02 09:00');
        $e = $this->emp(['join_date' => '2026-01-05', 'employment_status' => 'intern']);
        $this->attend($e, '2026-01-05', '2026-12-01');
        for ($m = CarbonImmutable::parse('2026-01-01'); $m->month <= 11; $m = $m->addMonth()) {
            if ($m->month === 7) {
                $e->update(['employment_status' => 'permanent']);
            }
            $this->lock($m->toDateString());
        }

        $p = $this->calc('2026-12-01', $e);
        $this->assertSame(6, $p->notes['annual']['months']);   // July to December as a permanent employee
        $this->assertSame($p->notes['annual']['due'], $p->pph21);
        $this->assertLessThan(0, $p->pph21);
        $this->assertEmpty(array_filter($p->notes['warnings'], fn (string $w) => str_contains($w, 'not in the yearly tax')));
    }

    public function test_a_tax_before_record_that_covers_a_payslip_month_is_left_out_and_blocks_the_lock(): void
    {
        $this->travelTo('2026-12-02 09:00');
        $e = $this->emp();
        $this->attend($e, '2026-09-01', '2026-11-30');
        app(TaxOpeningBalances::class)->save(['employee_id' => $e->id, 'year' => 2026, 'from_month' => 1, 'to_month' => 9,
            'tax_gross' => 9 * 10_300_000, 'pension' => 9 * 300_000, 'pph21' => 9 * 200_000], $this->admin);

        $this->assertSame("{$e->name}'s tax before Mini HRIS (Jan-Sep 2026) covers September: shorten it first, or the yearly tax counts the month twice.",
            $this->message(fn () => $this->lock('2026-09-01')));

        // Calculated anyway (a draft): December leaves the record out, says so, and holds the refund.
        $this->calc('2026-09-01', $e);
        $p = $this->calc('2026-12-01', $e);
        $this->assertSame(2, $p->notes['annual']['months']);   // September's draft + December
        $this->assertContains('The tax before Mini HRIS (Jan-Sep 2026) covers months that have payslips here, so the yearly tax leaves it out: shorten it to the months before Mini HRIS under Payroll > Tax before Mini HRIS.',
            $p->notes['warnings']);
        $this->assertGreaterThanOrEqual(0, $p->pph21);
    }

    public function test_jp_registration_closes_a_month_before_the_birthday_itself(): void
    {
        $this->assertTrue(PayrollRules::jp(CarbonImmutable::parse('1967-03-25'), CarbonImmutable::parse('2026-02-20'), false, '2026-02')['due']);
        $this->assertFalse(PayrollRules::jp(CarbonImmutable::parse('1967-03-25'), CarbonImmutable::parse('2026-02-25'), false, '2026-03')['due']);
    }

    public function test_overtime_before_a_joiners_first_payslip_is_not_late(): void
    {
        $this->travelTo('2026-11-02 09:00');
        $e = $this->emp(['join_date' => '2026-10-31']);   // the Saturday after October's last working day
        DB::table('attendances')->insert(['employee_id' => $e->id, 'date' => '2026-10-31', 'clock_in' => '2026-10-31 07:55:00', 'clock_out' => '2026-10-31 12:05:00']);
        $r = app(OvertimeService::class)->file(['employee_id' => $e->id, 'date' => '2026-10-31', 'start_time' => '08:00', 'end_time' => '12:00',
            'break_minutes' => 0, 'reason' => 'Stocktake', 'consent' => true], $this->admin);
        app(OvertimeService::class)->approve($r, $this->admin);
        $this->lock('2026-10-01');

        $this->travelTo('2026-11-10 09:00');
        $p = $this->calc('2026-11-01', $e);
        $line = $p->lines->firstWhere('code', 'overtime_late');
        $this->assertStringEndsWith('before the first payslip', $line->basis);
        $this->assertEmpty(array_filter($p->notes['warnings'], fn (string $w) => str_contains($w, 'Pasal 61')));
    }

    public function test_the_migration_backfill_skips_overtime_approved_after_the_lock(): void
    {
        $this->travelTo('2026-12-02 09:00');
        $e = $this->emp();
        $this->attend($e, '2026-10-01', '2026-10-30');
        $before = $this->overtime($e, '2026-10-14');
        app(OvertimeService::class)->approve($before, $this->admin);
        $after = $this->overtime($e, '2026-10-15');
        $october = $this->lock('2026-10-01');
        $this->travelTo('2026-12-02 10:00');
        app(OvertimeService::class)->approve($after, $this->admin);

        $migration = require database_path('migrations/2026_11_24_090000_add_payroll_run_to_overtime_requests.php');
        $migration->down();
        $migration->up();
        $this->assertSame($october->id, $before->fresh()->payroll_run_id);
        $this->assertNull($after->fresh()->payroll_run_id);
    }
}
