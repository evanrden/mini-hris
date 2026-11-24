<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\PayrollService;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Review 6, batch D: a month is locked only once it's over, and a joiner with no working day
 * in the month starts on the next month's payroll. Test clock: Tue 10 Nov 2026.
 */
class PayrollMonthEndTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => Role::Admin]);
    }

    private function employee(array $attributes = []): Employee
    {
        return Employee::factory()->create(['join_date' => '2025-01-06', 'end_date' => null, 'employment_status' => 'permanent',
            'probation_end_date' => null, 'contract_end_date' => null, 'gender' => 'M', 'ptkp_status' => 'TK/0',
            'base_salary' => 9_000_000, 'fixed_allowance' => 0, ...$attributes]);
    }

    private function attend(Employee $e, string $from, string $to): void
    {
        $rows = [];
        for ($d = CarbonImmutable::parse($from); $d->toDateString() <= $to; $d = $d->addDay()) {
            if (WorkTime::isWorkingDay($d) && $e->isEmployedOn($d)) {
                $date = $d->toDateString();
                $rows[] = ['employee_id' => $e->id, 'date' => $date, 'clock_in' => "{$date} 07:55:00", 'clock_out' => "{$date} 17:05:00"];
            }
        }
        DB::table('attendances')->insert($rows);
    }

    private function service(): PayrollService
    {
        return app(PayrollService::class);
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

    public function test_a_month_is_locked_only_after_its_last_working_day(): void
    {
        $this->employee();
        $october = CarbonImmutable::parse('2026-10-01');   // last working day: Friday 30 October

        $this->travelTo('2026-10-30 18:00');
        $this->assertSame('October 2026 can be locked from 31 Oct 2026, after its last working day (30 Oct), so every absent day is counted.',
            $this->message(fn () => $this->service()->lock($this->service()->runFor($october), $this->admin)));

        $this->travelTo('2026-10-31 08:00');
        $this->assertSame(PayrollRun::LOCKED, $this->service()->lock($this->service()->runFor($october), $this->admin)->status);
    }

    public function test_a_future_month_cannot_be_locked(): void
    {
        $this->employee();
        $run = $this->service()->calculate(CarbonImmutable::parse('2027-01-01'), $this->admin);
        $this->assertStringContainsString('January 2027 can be locked from 30 Jan 2027',
            $this->message(fn () => $this->service()->lock($run, $this->admin)));
        $this->assertSame(PayrollRun::DRAFT, $run->fresh()->status);
    }

    public function test_the_pay_date_is_in_the_month_or_after_and_not_in_the_future(): void
    {
        $this->employee();
        $run = $this->service()->lock($this->service()->runFor(CarbonImmutable::parse('2026-10-01')), $this->admin);

        foreach (['2026-09-30', '2026-11-11'] as $date) {
            $this->assertSame('Enter the day the money went out: from 1 Oct 2026 up to today.',
                $this->message(fn () => $this->service()->markPaid($run, $this->admin, $date)), $date);
        }
        $this->assertSame(PayrollRun::PAID, $this->service()->markPaid($run, $this->admin, '2026-11-10')->status);
    }

    public function test_a_joiner_after_the_last_working_day_starts_on_next_months_payroll(): void
    {
        $this->travelTo('2026-12-01 09:00');
        $e = $this->employee(['join_date' => '2026-10-31']);   // a Saturday, after the last working day
        $this->attend($e, '2026-11-01', '2026-11-30');

        $october = $this->service()->lock($this->service()->runFor(CarbonImmutable::parse('2026-10-01')), $this->admin);
        $this->assertSame(0, $october->payslips()->count());   // no pay due, and no BPJS for a month without a working day

        $november = $this->service()->lock($this->service()->runFor(CarbonImmutable::parse('2026-11-01')), $this->admin);
        $this->assertSame(9_000_000, $november->payslips()->with('lines')->first()->line('basic'));

        // December's yearly tax expects November and December only.
        $december = $this->service()->calculate(CarbonImmutable::parse('2026-12-01'), $this->admin)->payslips()->first();
        $this->assertSame(2, $december->notes['annual']['months']);
        $this->assertEmpty(array_filter($december->notes['warnings'], fn (string $w) => str_contains($w, 'not in the yearly tax')));
    }

    public function test_a_joiner_on_the_last_working_day_is_paid_for_it(): void
    {
        $e = $this->employee(['join_date' => '2026-10-30']);
        $p = $this->service()->calculate(CarbonImmutable::parse('2026-10-01'), $this->admin)->payslips()->with('lines')->first();
        $this->assertSame($e->id, $p->employee_id);
        $this->assertSame(['working' => 22, 'employed' => 1], array_intersect_key($p->notes['days'], ['working' => 1, 'employed' => 1]));
    }
}
