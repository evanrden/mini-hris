<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\LeaveService;
use App\Services\OvertimeCalculator;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review 6, batch A: fixes found in the overtime and payroll review. Test clock: Tue 10 Nov 2026.
 */
class PayrollReview6SafeFixesTest extends TestCase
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

    public function test_a_month_without_a_run_cannot_be_skipped_when_locking(): void
    {
        $this->travelTo('2027-01-04 09:00');
        $this->employee();
        $this->service()->lock($this->service()->runFor(CarbonImmutable::parse('2026-10-01')), $this->admin);
        $december = $this->service()->calculate(CarbonImmutable::parse('2026-12-01'), $this->admin);

        $this->assertSame('Lock November 2026 first (calculate it): months are locked in order, because the yearly tax adds them up.',
            $this->message(fn () => $this->service()->lock($december, $this->admin)));
        $this->assertSame(PayrollRun::DRAFT, $december->fresh()->status);
    }

    public function test_the_first_month_of_payroll_in_a_year_can_be_locked(): void
    {
        $this->employee();
        $run = $this->service()->lock($this->service()->runFor(CarbonImmutable::parse('2026-10-01')), $this->admin);
        $this->assertSame(PayrollRun::LOCKED, $run->status);
    }

    public function test_an_unknown_jp_cap_is_a_message_not_a_server_error(): void
    {
        $this->employee();
        $this->assertStringContainsString('pension (JP) wage cap from March 2027 isn\'t in Mini HRIS yet',
            $this->message(fn () => $this->service()->calculate(CarbonImmutable::parse('2027-03-01'), $this->admin)));
        $this->assertSame(0, PayrollRun::count());   // no empty run left behind

        $this->actingAs($this->admin);
        Livewire::test('pages::payroll.index')->set('month', '2027-03')->call('calculate')->assertOk()
            ->call('lock')->assertOk();
        $this->assertSame(0, PayrollRun::count());
    }

    public function test_a_mistyped_jkk_class_is_refused(): void
    {
        config(['hris.jkk_class' => 'veryhigh']);
        $this->employee();
        $this->assertStringContainsString('HRIS_JKK_CLASS "veryhigh" isn\'t a JKK risk class',
            $this->message(fn () => $this->service()->calculate(CarbonImmutable::parse('2026-11-01'), $this->admin)));
    }

    public function test_long_sickness_is_a_share_of_the_month_whatever_its_working_days(): void
    {
        $e = $this->employee();
        LeaveRequest::create(['employee_id' => $e->id, 'leave_type_id' => LeaveType::byCode('sick')->id, 'start_date' => '2026-06-01',
            'end_date' => '2026-11-30', 'half_day' => false, 'days' => 1, 'reason' => 'Test', 'status' => LeaveRequest::APPROVED]);

        // October 2026 has 22 working days, November 21: months 5-8 are paid 75% either way.
        foreach (['2026-10-01', '2026-11-01'] as $month) {
            $p = $this->service()->calculate(CarbonImmutable::parse($month), $this->admin)->payslips()->with('lines')->first();
            $this->assertSame(2_250_000, $p->line('sick_pay', 'deduction'), $month);
        }
    }

    public function test_leave_is_refused_over_a_day_with_overtime_ordered(): void
    {
        $e = $this->employee();
        OvertimeRequest::create(['employee_id' => $e->id, 'date' => '2026-11-12', 'start_time' => '17:00', 'end_time' => '19:00',
            'break_minutes' => 0, 'planned_minutes' => 120, 'reason' => 'Stock count', 'status' => OvertimeRequest::APPROVED, 'consent_at' => now()]);

        $message = $this->message(fn () => app(LeaveService::class)->file(['employee_id' => $e->id,
            'leave_type_id' => LeaveType::byCode('annual')->id, 'start_date' => '2026-11-11', 'end_date' => '2026-11-13'], $this->admin));
        $this->assertSame($e->name.' has overtime ordered on 12 Nov 2026. Cancel the overtime first, or ask for half a day.', $message);
    }

    public function test_rounding_up_overtime_never_pays_more_than_was_approved(): void
    {
        config(['hris.overtime_round_up' => 30]);
        $e = $this->employee();
        Attendance::create(['employee_id' => $e->id, 'date' => '2026-11-09', 'clock_in' => '2026-11-09 07:55:00', 'clock_out' => '2026-11-09 19:00:00']);
        $r = OvertimeRequest::create(['employee_id' => $e->id, 'date' => '2026-11-09', 'start_time' => '17:00', 'end_time' => '18:50',
            'break_minutes' => 0, 'planned_minutes' => 110, 'reason' => 'Stock count', 'status' => OvertimeRequest::APPROVED, 'consent_at' => now()]);

        $this->assertSame(110, app(OvertimeCalculator::class)->forRequests(collect([$r]))[$r->id]['paid']);
    }

    public function test_the_page_says_the_tax_total_is_after_refunds(): void
    {
        $this->employee();
        $this->service()->calculate(CarbonImmutable::parse('2026-11-01'), $this->admin);
        $this->actingAs($this->admin);
        Livewire::test('pages::payroll.index')->assertSee('PPh 21 (after refunds)');
    }
}
