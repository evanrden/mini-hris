<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\AttendanceSpreadsheet;
use App\Services\LeaveService;
use App\Services\OvertimeCalculator;
use App\Services\OvertimeService;
use App\Services\PayrollService;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review 6, batch B (part 1): a locked or paid month stays as it was paid, and overtime approved
 * after its month was locked is paid in the next open month (docs/research/17).
 * Test clock: Tue 10 Nov 2026 (October can be locked, November not yet).
 */
class PayrollLockedMonthsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Employee $e;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => Role::Admin]);
        $this->e = Employee::factory()->create(['join_date' => '2025-01-06', 'end_date' => null, 'employment_status' => 'permanent',
            'probation_end_date' => null, 'contract_end_date' => null, 'gender' => 'F', 'ptkp_status' => 'TK/0',
            'base_salary' => 9_000_000, 'fixed_allowance' => 0]);
        $this->attend('2026-10-01', '2026-11-30');
    }

    private function attend(string $from, string $to): void
    {
        $rows = [];
        for ($d = CarbonImmutable::parse($from); $d->toDateString() <= $to; $d = $d->addDay()) {
            if (WorkTime::isWorkingDay($d)) {
                $date = $d->toDateString();
                $rows[] = ['employee_id' => $this->e->id, 'date' => $date, 'clock_in' => "{$date} 07:55:00", 'clock_out' => "{$date} 19:05:00"];
            }
        }
        DB::table('attendances')->insert($rows);
    }

    private function overtime(string $date, bool $approve = true): OvertimeRequest
    {
        $r = app(OvertimeService::class)->file(['employee_id' => $this->e->id, 'date' => $date, 'start_time' => '17:00', 'end_time' => '19:00',
            'break_minutes' => 0, 'reason' => 'Stock count', 'consent' => true], $this->admin);
        if ($approve) {
            app(OvertimeService::class)->approve($r, $this->admin);
        }

        return $r->fresh();
    }

    private function service(): PayrollService
    {
        return app(PayrollService::class);
    }

    private function lock(string $month): PayrollRun
    {
        return $this->service()->lock($this->service()->runFor(CarbonImmutable::parse($month)), $this->admin);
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

    public function test_overtime_approved_after_its_month_was_locked_is_paid_in_the_next_open_month(): void
    {
        $october = $this->lock('2026-10-01');
        $check = app(OvertimeService::class)->check($this->e, '2026-10-20', '17:00', '19:00');
        $this->assertContains('October 2026\'s payroll is locked: this overtime is paid with the next open month, as \'Overtime from October 2026\'.', $check['warnings']);

        $late = $this->overtime('2026-10-20');
        $amount = app(OvertimeCalculator::class)->forRequests(collect([$late]))[$late->id]['amount'];
        $this->assertGreaterThan(0, $amount);
        $this->assertSame(0, $october->payslips()->with('lines')->first()->line('overtime_late'));

        $november = $this->service()->calculate(CarbonImmutable::parse('2026-11-01'), $this->admin)->payslips()->with('lines')->first();
        $line = $november->lines->firstWhere('code', 'overtime_late');
        $this->assertSame(['Overtime from October 2026', $amount, true], [$line->label, $line->amount, $line->taxable]);
        $this->assertContains('Overtime from October 2026 is paid after its payday: from the 4th day late a fine of 5% a day is due, then 1% a day more, up to 50%, and the overtime is still owed (PP 36/2021 Pasal 61). Add it as other income if it applies.',
            $november->notes['warnings']);
        $this->assertSame(0, $november->line('overtime'));

        // Locking November marks it paid there; December doesn't pay it again; unlocking undoes the mark.
        $this->travelTo('2026-12-01 09:00');
        $run = $this->lock('2026-11-01');
        $this->assertSame($run->id, $late->fresh()->payroll_run_id);
        $this->assertSame(0, $this->service()->calculate(CarbonImmutable::parse('2026-12-01'), $this->admin)->payslips()->with('lines')->first()->line('overtime_late'));
        $this->actingAs($this->admin);
        Livewire::test('pages::overtime.index')->set('status', 'all')->assertSee('On the November 2026 payroll');
        $this->service()->unlock($run, $this->admin, 'Wrong bonus');
        $this->assertNull($late->fresh()->payroll_run_id);
        Livewire::test('pages::overtime.index')->set('status', 'all')->assertSee('Approved after October was locked: paid with the next open month');
    }

    public function test_an_earlier_open_month_pays_late_overtime_first(): void
    {
        $this->travelTo('2026-12-01 09:00');
        $this->lock('2026-10-01');
        $this->overtime('2026-10-20');
        $this->service()->calculate(CarbonImmutable::parse('2026-11-01'), $this->admin);   // November: still a draft

        $december = $this->service()->calculate(CarbonImmutable::parse('2026-12-01'), $this->admin)->payslips()->with('lines')->first();
        $this->assertSame(0, $december->line('overtime_late'));
    }

    public function test_overtime_paid_by_a_locked_run_cannot_be_cancelled(): void
    {
        $r = $this->overtime('2026-10-20');
        $october = $this->lock('2026-10-01');
        $this->assertSame($october->id, $r->fresh()->payroll_run_id);
        $this->assertGreaterThan(0, $october->payslips()->with('lines')->first()->line('overtime'));

        $this->assertSame('This overtime is on October 2026\'s payroll, which is locked, so it can\'t be cancelled. An admin can unlock that month first.',
            $this->message(fn () => app(OvertimeService::class)->cancel($r, $this->admin)));
        $this->service()->markPaid($october, $this->admin, '2026-10-30');
        $this->assertStringContainsString('which is paid, so it can\'t be cancelled. Correct the pay with an item in the next month.',
            $this->message(fn () => app(OvertimeService::class)->cancel($r->fresh(), $this->admin)));

        // Not paid twice: November has no late line for it.
        $this->assertSame(0, $this->service()->calculate(CarbonImmutable::parse('2026-11-01'), $this->admin)->payslips()->with('lines')->first()->line('overtime_late'));
    }

    public function test_leave_in_a_locked_month_is_refused(): void
    {
        $leave = LeaveRequest::create(['employee_id' => $this->e->id, 'leave_type_id' => LeaveType::byCode('unpaid')->id, 'start_date' => '2026-10-29',
            'end_date' => '2026-11-03', 'half_day' => false, 'days' => 4, 'reason' => 'Family', 'status' => LeaveRequest::APPROVED]);
        $this->lock('2026-10-01');
        $refusal = 'October 2026\'s payroll is locked, so leave in that month can\'t change any more. An admin can unlock it first.';

        $this->assertSame($refusal, $this->message(fn () => app(LeaveService::class)->file(['employee_id' => $this->e->id,
            'leave_type_id' => LeaveType::byCode('annual')->id, 'start_date' => '2026-10-28', 'end_date' => '2026-10-28'], $this->admin)));
        $this->assertSame($refusal, $this->message(fn () => app(LeaveService::class)->cancel($leave, $this->admin)));
        $this->assertSame(LeaveRequest::APPROVED, $leave->fresh()->status);

        // December is open (and not worked yet): leave there is fine.
        app(LeaveService::class)->file(['employee_id' => $this->e->id, 'leave_type_id' => LeaveType::byCode('annual')->id,
            'start_date' => '2026-12-03', 'end_date' => '2026-12-03'], $this->admin);
    }

    public function test_attendance_for_a_locked_month_is_not_imported(): void
    {
        $this->lock('2026-10-01');
        $path = tempnam(sys_get_temp_dir(), 'hris').'.csv';
        file_put_contents($path, "Employee number,Date,Clock in,Clock out\n{$this->e->employee_number},2026-10-30,08:30,17:05\n{$this->e->employee_number},2026-11-09,08:30,17:05\n");
        try {
            $analysis = app(AttendanceSpreadsheet::class)->analyze($path);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $analysis['replace']);
        $this->assertSame([2 => 'October 2026\'s payroll is locked, so attendance in that month can\'t change any more. An admin can unlock it first.'],
            array_column($analysis['errors'], 'message', 'row'));
    }

    public function test_fingerprint_scans_for_a_locked_month_are_not_imported(): void
    {
        $this->e->update(['machine_pin' => '7']);
        $this->lock('2026-10-01');
        $path = tempnam(sys_get_temp_dir(), 'hris').'.txt';
        file_put_contents($path, "7\t2026-10-30 08:30:00\t0\t1\t0\t0\t0\n7\t2026-10-30 17:10:00\t0\t1\t0\t0\t0\n7\t2026-11-09 07:40:00\t0\t1\t0\t0\t0\n");
        try {
            $analysis = app(AttendanceSpreadsheet::class)->analyze($path);
        } finally {
            @unlink($path);
        }

        $messages = array_column($analysis['errors'], 'message');
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('on 2026-10-30: October 2026\'s payroll is locked, so attendance in that month can\'t change any more.', $messages[0]);
    }

    public function test_the_migration_marks_overtime_in_months_paid_before_it_as_paid(): void
    {
        $migration = require database_path('migrations/2026_11_24_090000_add_payroll_run_to_overtime_requests.php');
        $october = $this->lock('2026-10-01');
        $inOctober = $this->overtime('2026-10-20');
        $inNovember = $this->overtime('2026-11-09');
        $migration->down();
        $migration->up();

        $this->assertSame($october->id, $inOctober->fresh()->payroll_run_id);
        $this->assertNull($inNovember->fresh()->payroll_run_id);
    }

    public function test_holidays_in_a_locked_month_cannot_change(): void
    {
        $this->lock('2026-10-01');
        $holiday = Holiday::create(['date' => '2026-10-02', 'name' => 'Ulang Tahun Kebun', 'type' => Holiday::COMPANY]);
        $this->actingAs($this->admin);

        Livewire::test('pages::holidays.index')->set('newDate', '2026-10-09')->set('newName', 'Hari Jadi Kantor')->call('add')
            ->assertHasErrors('newDate');
        Livewire::test('pages::holidays.index')->call('remove', $holiday->id);
        $this->assertSame(['2026-10-02'], Holiday::where('type', Holiday::COMPANY)->pluck('date')->map(fn ($d) => $d->toDateString())->all());
    }
}
