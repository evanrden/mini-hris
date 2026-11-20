<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Services\LeaveBalances;
use App\Services\LeaveService;
use App\Services\OvertimeCalculator;
use App\Services\OvertimeService;
use App\Support\OvertimeRules;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Overtime rules (docs/research/15). Test clock: Tuesday 10 Nov 2026; office 08:00-17:00,
 * Monday-Friday unless a test changes it.
 */
class OvertimeRulesTest extends TestCase
{
    use RefreshDatabase;

    /** Basic 12,000,000 + fixed allowance 1,000,000: hourly 13,000,000 / 173 = 75,144.51 (the research example). */
    private function employee(array $attributes = []): Employee
    {
        return Employee::factory()->create(['join_date' => '2024-01-02', 'employment_status' => 'permanent',
            'base_salary' => 12_000_000, 'fixed_allowance' => 1_000_000, 'gender' => 'F', ...$attributes]);
    }

    private function service(): OvertimeService
    {
        return app(OvertimeService::class);
    }

    private function file(Employee $e, string $date, string $start, string $end, int $break = 0, bool $consent = true): OvertimeRequest
    {
        return $this->service()->file(['employee_id' => $e->id, 'date' => $date, 'start_time' => $start, 'end_time' => $end,
            'break_minutes' => $break, 'reason' => 'Stock count', 'consent' => $consent], User::factory()->create());
    }

    private function approved(Employee $e, string $date, string $start, string $end, int $break = 0): OvertimeRequest
    {
        $request = $this->file($e, $date, $start, $end, $break);
        $this->service()->approve($request, User::factory()->create());

        return $request->fresh();
    }

    private function present(Employee $e, string $date, string $in, ?string $out): void
    {
        Attendance::create(['employee_id' => $e->id, 'date' => $date, 'clock_in' => "{$date} {$in}:00", 'clock_out' => $out ? "{$date} {$out}:00" : null]);
    }

    /** @return array<string, mixed> */
    private function pay(OvertimeRequest $request): array
    {
        return app(OvertimeCalculator::class)->forRequests(OvertimeRequest::with('employee')->whereKey($request->id)->get())[$request->id];
    }

    /** @return array<string, string> */
    private function errors(Employee $e, string $date, string $start, string $end, int $break = 0): array
    {
        return $this->service()->check($e, $date, $start, $end, $break)['errors'];
    }

    // ----- the pay tables -----

    public function test_the_three_worked_examples_from_the_research(): void
    {
        $hourly = OvertimeRules::hourlyWage($this->employee());
        $this->assertEqualsWithDelta(75_144.5087, $hourly, 0.0001);

        // Weekday 2.5 h: 1 x 1.5 + 1.5 x 2 = 4.5 units.
        $this->assertSame(4.5, OvertimeRules::units(150, OvertimeRules::WORKDAY));
        $this->assertSame(338_150, OvertimeRules::amount(4.5, $hourly));
        // Rest day of a 5-day week, 10 h: 8 x 2 + 3 + 4 = 23.
        $this->assertSame(23.0, OvertimeRules::units(600, OvertimeRules::REST_5));
        $this->assertSame(1_728_324, OvertimeRules::amount(23.0, $hourly));
        // Holiday on the shortest day of a 6-day week, 8 h: 5 x 2 + 3 + 2 x 4 = 21.
        $this->assertSame(21.0, OvertimeRules::units(480, OvertimeRules::SHORT_6));
        $this->assertSame(1_578_035, OvertimeRules::amount(21.0, $hourly));
    }

    public function test_every_band_edge_of_every_table(): void
    {
        $cases = [
            [OvertimeRules::WORKDAY, 60, 1.5], [OvertimeRules::WORKDAY, 90, 2.5], [OvertimeRules::WORKDAY, 240, 7.5],
            [OvertimeRules::REST_5, 480, 16.0], [OvertimeRules::REST_5, 540, 19.0], [OvertimeRules::REST_5, 720, 31.0],
            [OvertimeRules::REST_6, 420, 14.0], [OvertimeRules::REST_6, 480, 17.0], [OvertimeRules::REST_6, 660, 29.0],
            [OvertimeRules::SHORT_6, 300, 10.0], [OvertimeRules::SHORT_6, 360, 13.0], [OvertimeRules::SHORT_6, 540, 25.0],
        ];
        foreach ($cases as [$table, $minutes, $units]) {
            $this->assertSame($units, OvertimeRules::units($minutes, $table), "{$table} {$minutes} min");
        }
        $this->assertSame([240, 720, 660, 540], array_map(fn ($t) => OvertimeRules::maxMinutes($t),
            [OvertimeRules::WORKDAY, OvertimeRules::REST_5, OvertimeRules::REST_6, OvertimeRules::SHORT_6]));
        // Part of an hour is paid by the minute inside its band.
        $this->assertSame([['multiplier' => 1.5, 'minutes' => 60], ['multiplier' => 2.0, 'minutes' => 30]], OvertimeRules::bands(90, OvertimeRules::WORKDAY));
    }

    public function test_rounding_only_ever_goes_up(): void
    {
        $this->assertSame(20, OvertimeRules::round(20));
        config(['hris.overtime_round_up' => 30]);
        $this->assertSame([0, 30, 30, 60], [OvertimeRules::round(0), OvertimeRules::round(1), OvertimeRules::round(30), OvertimeRules::round(31)]);
    }

    public function test_the_minimum_wage_floors_the_hourly_wage(): void
    {
        $e = $this->employee(['base_salary' => 4_000_000, 'fixed_allowance' => 0]);
        $this->assertEqualsWithDelta(4_000_000 / 173, OvertimeRules::hourlyWage($e), 0.001);

        config(['hris.min_wage' => 5_729_876]);
        $this->assertEqualsWithDelta(5_729_876 / 173, OvertimeRules::hourlyWage($e), 0.001);
    }

    public function test_the_day_decides_the_table(): void
    {
        $this->assertSame(['workday', 'workday'], [OvertimeRules::day('2026-11-10')['kind'], OvertimeRules::day('2026-11-10')['table']]);
        $this->assertSame(['rest_day', 'rest_5', 'Weekly day off'], array_values(array_slice(OvertimeRules::day('2026-11-14'), 0, 3)));

        $christmas = OvertimeRules::day('2026-12-25');
        $this->assertSame(['holiday', 'rest_5', false], [$christmas['kind'], $christmas['table'], $christmas['cuti_bersama']]);
        $this->assertTrue(OvertimeRules::day('2026-12-24')['cuti_bersama']);

        // 6-day week with Saturday as the short day.
        config(['hris.work_days' => '1-6', 'hris.short_day' => 6]);
        Holiday::create(['date' => '2026-11-21', 'name' => 'Hari Jadi PT Contoh', 'type' => Holiday::COMPANY]);   // a Saturday
        $this->assertSame('workday', OvertimeRules::day('2026-11-14')['kind']);
        $this->assertSame('rest_6', OvertimeRules::day('2026-11-15')['table']);       // Sunday
        $this->assertSame('short_6', OvertimeRules::day('2026-11-21')['table']);      // holiday on the short day
        $this->assertSame('rest_6', OvertimeRules::day('2026-12-25')['table']);       // holiday on a Friday
    }

    // ----- what is paid -----

    public function test_paid_is_the_smaller_of_approved_and_clocked(): void
    {
        $e = $this->employee();
        $evening = $this->approved($e, '2026-11-09', '17:00', '19:30');

        $this->present($e, '2026-11-09', '07:55', '19:45');   // stayed longer than approved
        $pay = $this->pay($evening);
        $this->assertSame([150, 165, 150, 338_150], [$pay['planned'], $pay['actual'], $pay['paid'], $pay['amount']]);

        Attendance::query()->update(['clock_out' => '2026-11-09 18:30:00']);   // left earlier
        $this->assertSame(90, $this->pay($evening)['paid']);
    }

    public function test_morning_overtime_counts_before_the_office_opens(): void
    {
        $e = $this->employee();
        $morning = $this->approved($e, '2026-11-09', '06:00', '08:00');
        $this->present($e, '2026-11-09', '06:30', '17:10');   // the 10 minutes after 17:00 are not this request

        $this->assertSame([90, 90], [$this->pay($morning)['actual'], $this->pay($morning)['paid']]);
    }

    public function test_a_rest_day_pays_the_rest_day_table_minus_the_break(): void
    {
        $e = $this->employee();
        $saturday = $this->approved($e, '2026-11-14', '08:00', '18:30', 30);   // 10 h planned
        $this->present($e, '2026-11-14', '08:00', '18:30');

        $pay = $this->pay($saturday);
        $this->assertSame([600, 600, 23.0, 1_728_324], [$pay['actual'], $pay['paid'], $pay['units'], $pay['amount']]);
    }

    public function test_nothing_is_paid_without_attendance_or_approval(): void
    {
        $e = $this->employee();
        $noAttendance = $this->approved($e, '2026-11-09', '17:00', '19:00');
        $this->assertSame([0, ['No attendance that day']], [$this->pay($noAttendance)['paid'], $this->pay($noAttendance)['notes']]);

        $this->present($e, '2026-11-10', '08:00', null);
        $waiting = $this->file($e, '2026-11-10', '17:00', '19:00');
        $this->assertSame(0, $this->pay($waiting)['paid']);
        $this->service()->approve($waiting, User::factory()->create());
        $this->assertSame(['No clock out'], $this->pay($waiting->fresh())['notes']);
    }

    // ----- the checks -----

    public function test_interns_cant_work_overtime(): void
    {
        $intern = $this->employee(['employment_status' => 'intern', 'contract_end_date' => '2027-01-31']);

        $this->assertStringStartsWith('Interns can\'t work overtime', $this->errors($intern, '2026-11-09', '17:00', '18:00')['employee_id']);
    }

    public function test_weekday_overtime_is_outside_office_hours_and_at_most_4_hours(): void
    {
        $e = $this->employee();

        $this->assertSame('On a working day, overtime is before 08:00 or after 17:00 (office hours).', $this->errors($e, '2026-11-09', '16:00', '18:00')['start']);
        $this->assertSame('At most 4 hours of overtime on a working day (UU 27/2026 Pasal 116(1)c).', $this->errors($e, '2026-11-09', '17:00', '21:30')['end']);
        $this->assertSame([], $this->errors($e, '2026-11-09', '17:00', '21:30', 30));   // 4 h after the break
        $this->assertSame([], $this->errors($e, '2026-11-09', '17:00', '21:00'));
    }

    public function test_at_most_18_hours_on_working_days_in_a_week(): void
    {
        $e = $this->employee();
        foreach (['2026-11-09', '2026-11-10', '2026-11-11', '2026-11-12'] as $d) {
            $this->file($e, $d, '17:00', '21:00');   // 16 h, waiting for approval
        }

        $this->assertSame('At most 18 hours of overtime on working days in a week (Pasal 116(1)c): 16 h already in the week of 09 Nov.',
            $this->errors($e, '2026-11-13', '17:00', '19:30')['end']);
        $this->assertSame([], $this->errors($e, '2026-11-13', '17:00', '19:00'));
        $this->assertSame([], $this->errors($e, '2026-11-16', '17:00', '21:00'));   // next week

        // Rest days don't count toward the cap (PP 35 Ps 26(2)), but a total over 18 h is flagged.
        $saturday = $this->service()->check($e, '2026-11-14', '08:00', '12:00');
        $this->assertSame([], $saturday['errors']);
        $this->assertStringStartsWith('More than 18 hours of overtime in the week of 09 Nov', $saturday['warnings'][0]);
    }

    public function test_a_rest_day_stops_where_the_pay_table_ends(): void
    {
        $e = $this->employee();

        $this->assertSame([], $this->errors($e, '2026-11-14', '07:00', '19:00'));   // 12 h on a 5-day week
        $this->assertSame('At most 12 hours on this day: the pay table in UU 27/2026 Pasal 125 ends there.', $this->errors($e, '2026-11-14', '07:00', '19:30')['end']);

        config(['hris.work_days' => '1-6']);
        $this->assertSame('At most 11 hours on this day: the pay table in UU 27/2026 Pasal 125 ends there.', $this->errors($e, '2026-11-15', '07:00', '19:00')['end']);
    }

    public function test_leave_employment_and_other_requests_block_the_day(): void
    {
        $e = $this->employee(['name' => 'Dewi Lembur']);
        app(LeaveBalances::class)->grantDue($e, today()->toImmutable());
        $user = User::factory()->create();
        $leave = app(LeaveService::class)->file(['employee_id' => $e->id, 'leave_type_id' => LeaveType::byCode('annual')->id,
            'start_date' => '2026-11-16', 'end_date' => '2026-11-16'], $user);
        app(LeaveService::class)->approve($leave, $user);

        $this->assertSame('Dewi Lembur is on approved leave that day. Cancel or shorten the leave first.', $this->errors($e, '2026-11-16', '17:00', '19:00')['date']);

        $this->file($e, '2026-11-17', '17:00', '19:00');
        $this->assertSame('Dewi Lembur already has overtime that day (17:00–19:00, waiting for approval).', $this->errors($e, '2026-11-17', '19:00', '20:00')['date']);

        $this->assertStringStartsWith('Dewi Lembur isn\'t employed on that day', $this->errors($e, '2023-12-01', '17:00', '19:00')['date']);
        $this->assertSame('The end time must be after the start time (overtime past midnight isn\'t supported yet).', $this->errors($e, '2026-11-18', '22:00', '01:00')['end']);
        $this->assertSame('The break must be shorter than the overtime.', $this->errors($e, '2026-11-18', '17:00', '18:00', 60)['break']);
        $this->assertSame('Enter the times as HH:MM, e.g. 17:00.', $this->errors($e, '2026-11-18', '5pm', '18:00')['start']);
    }

    public function test_hr_is_told_about_meals_cuti_bersama_and_half_days(): void
    {
        $e = $this->employee();

        $this->assertStringStartsWith('Overtime of 4 hours or more: provide food and drink of at least 1,400 kcal', $this->service()->check($e, '2026-11-09', '17:00', '21:00')['warnings'][0]);
        $this->assertSame([], $this->service()->check($e, '2026-11-09', '17:00', '20:59')['warnings']);
        $this->assertContains('Cuti bersama: paid like a holiday (Kemnaker guidance of 16 Nov 2026).', $this->service()->check($e, '2026-12-24', '08:00', '10:00')['warnings']);
    }

    // ----- the flow -----

    public function test_approval_needs_the_employees_agreement(): void
    {
        $e = $this->employee(['name' => 'Bayu Siap']);
        $request = $this->file($e, '2026-11-09', '17:00', '19:00', consent: false);

        try {
            $this->service()->approve($request, User::factory()->create());
            $this->fail('Approved without consent.');
        } catch (ValidationException $ex) {
            $this->assertSame('Can\'t approve: record that Bayu Siap agreed to the overtime first (UU 27/2026 Pasal 116(1)a).', $ex->errors()['request'][0]);
        }

        $hr = User::factory()->create();
        $this->service()->recordConsent($request, $hr);
        $this->service()->approve($request, $hr, 'OK');
        $this->assertSame([OvertimeRequest::APPROVED, $hr->id, $hr->id], [$request->fresh()->status, $request->fresh()->consent_by, $request->fresh()->decided_by]);
    }

    public function test_approval_checks_again_and_decisions_are_final(): void
    {
        $e = $this->employee();
        foreach (['2026-11-09', '2026-11-10', '2026-11-11', '2026-11-12'] as $d) {
            $this->approved($e, $d, '17:00', '21:00');   // 16 h approved
        }
        // Filed in another week, then moved by HR in the database (or filed before the others).
        $late = $this->file($e, '2026-11-16', '17:00', '20:00');
        DB::table('overtime_requests')->where('id', $late->id)->update(['date' => '2026-11-13']);

        $this->expectException(ValidationException::class);
        $this->service()->approve($late->fresh(), User::factory()->create());
    }

    public function test_reject_and_cancel(): void
    {
        $e = $this->employee();
        $user = User::factory()->create(['name' => 'Pak HR']);
        $rejected = $this->file($e, '2026-11-09', '17:00', '19:00');
        $this->service()->reject($rejected, $user, 'Not needed');
        $this->assertSame([OvertimeRequest::REJECTED, 'Not needed'], [$rejected->fresh()->status, $rejected->fresh()->decision_note]);

        $approved = $this->approved($e, '2026-11-10', '17:00', '19:00');
        $this->service()->cancel($approved, $user);
        $approved->refresh();
        $this->assertSame([OvertimeRequest::CANCELLED, $user->id], [$approved->status, $approved->cancelled_by]);
        $this->assertNotNull($approved->decided_by);   // who approved stays

        // The day is free again.
        $this->assertSame([], $this->errors($e, '2026-11-10', '17:00', '19:00'));
        $this->expectException(ValidationException::class);
        $this->service()->cancel($approved, $user);
    }

    public function test_an_employee_with_overtime_is_never_deleted(): void
    {
        $e = $this->employee();
        $this->file($e, '2026-11-09', '17:00', '19:00');

        $this->expectException(QueryException::class);
        DB::table('employees')->where('id', $e->id)->delete();
    }

    public function test_hr_sets_the_fixed_allowance_on_the_employee(): void
    {
        $e = $this->employee(['fixed_allowance' => 0, 'probation_end_date' => null, 'contract_end_date' => null]);
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::employees.index')->call('edit', $e->id)->assertSet('fixed_allowance', '0')
            ->set('fixed_allowance', '750000')->call('save')->assertHasNoErrors();

        $this->assertSame(750_000, $e->fresh()->fixed_allowance);
    }
}
