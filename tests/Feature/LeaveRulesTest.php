<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LeaveBalanceEntry;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\LeaveBalances;
use App\Services\LeaveService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

/**
 * Step 5a, part 1: the leave rules (UU 27/2026, UU 4/2024; docs/research/14).
 * Test clock: Tuesday 10 Nov 2026.
 */
class LeaveRulesTest extends TestCase
{
    use RefreshDatabase;

    private function service(): LeaveService
    {
        return app(LeaveService::class);
    }

    private function balances(): LeaveBalances
    {
        return app(LeaveBalances::class);
    }

    private function type(string $code): LeaveType
    {
        return LeaveType::byCode($code);
    }

    private function d(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date);
    }

    /** An employee who joined on $join, with their leave grants given up to today. */
    private function employee(string $join = '2024-03-01', array $attributes = []): Employee
    {
        $e = Employee::factory()->create(['join_date' => $join, 'gender' => 'F', ...$attributes]);
        $this->balances()->grantDue($e, today()->toImmutable());

        return $e;
    }

    private function file(Employee $e, string $code, string $start, ?string $end = null, array $extra = []): LeaveRequest
    {
        return $this->service()->file([
            'employee_id' => $e->id, 'leave_type_id' => $this->type($code)->id,
            'start_date' => $start, 'end_date' => $end ?? $start, ...$extra,
        ], User::factory()->create());
    }

    private function errorsOf(callable $fn): array
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Expected a validation error.');
    }

    private function available(Employee $e, string $code = 'annual', ?string $on = null): float
    {
        return $this->balances()->available($e->id, $this->type($code)->id, $on ?? today()->toDateString());
    }

    public function test_the_legal_leave_types_are_loaded_with_their_numbers(): void
    {
        $this->assertSame(15, LeaveType::count());
        $this->assertSame(3, $this->type('marriage')->max_days);              // Ps 149(4)a
        $this->assertSame(2, $this->type('menstrual')->max_days);             // Ps 120
        $this->assertSame('F', $this->type('menstrual')->gender);
        $this->assertSame(5, $this->type('paternity')->max_days);             // Ps 124: 2 + up to 3
        $this->assertSame('M', $this->type('paternity')->gender);
        $this->assertSame(1, $this->type('household_death')->max_days);       // Ps 149(4)g
        $this->assertSame(0, $this->type('unpaid')->paid_percent);
        $this->assertTrue($this->type('sick')->requires_attachment);
        $this->assertTrue($this->type('long_rest')->countsCalendarDays());
        $this->assertTrue($this->type('annual')->uses_balance);
    }

    public function test_working_days_skip_weekends_holidays_and_cuti_bersama(): void
    {
        // Mon 21 Dec to Mon 28 Dec 2026: 24 Dec cuti bersama, 25 Dec Christmas, 26-27 weekend.
        $this->assertSame(4.0, $this->service()->countDays($this->type('annual'), $this->d('2026-12-21'), $this->d('2026-12-28')));
        // Long rest counts calendar days.
        $this->assertSame(8.0, $this->service()->countDays($this->type('long_rest'), $this->d('2026-12-21'), $this->d('2026-12-28')));
        $this->assertSame(0.5, $this->service()->countDays($this->type('annual'), $this->d('2026-11-11'), $this->d('2026-11-11'), true));
        $this->assertSame(0.0, $this->service()->countDays($this->type('annual'), $this->d('2026-11-14'), $this->d('2026-11-15')));
    }

    public function test_twelve_days_on_each_work_anniversary_and_never_twice(): void
    {
        $e = Employee::factory()->create(['join_date' => '2024-03-01']);

        // Anniversary 1 Mar 2025 expired on 1 Mar 2026; 1 Mar 2026 is valid until 1 Mar 2027.
        $this->assertSame(1, $this->balances()->grantDue($e, today()->toImmutable()));
        $this->assertSame(0, $this->balances()->grantDue($e, today()->toImmutable()));

        $grant = LeaveBalanceEntry::sole();
        $this->assertSame('2026-03-01', $grant->date->toDateString());
        $this->assertSame('2027-03-01', $grant->expires_on->toDateString());
        $this->assertSame(12.0, $this->available($e));
        $this->assertSame(0.0, $this->available($e, 'annual', '2027-03-01'));   // expired
    }

    public function test_no_annual_leave_in_the_first_12_months(): void
    {
        $e = $this->employee('2026-01-05');

        $this->assertSame(0.0, $this->available($e));
        $errors = $this->errorsOf(fn () => $this->file($e, 'annual', '2026-11-16'));
        $this->assertSame('Annual leave starts after 12 months of work: from 05 Jan 2027 (Pasal 118(5)).', $errors['end'][0]);
    }

    public function test_probation_counts_towards_the_12_months(): void
    {
        // Joined (on probation) 1 Nov 2025: 12 months are up on 1 Nov 2026 (Pasal 92(6)).
        $e = $this->employee('2025-11-01', ['probation_end_date' => '2026-01-31']);

        $this->assertSame(12.0, $this->available($e));
    }

    public function test_long_rest_after_5_years_from_28_october_2026(): void
    {
        $this->travelTo('2026-12-02 09:00');
        $e = $this->employee('2021-12-01');
        $this->assertSame(30.0, $this->available($e, 'long_rest'));

        // A 5-year anniversary before the law (1 Mar 2026): not given by default...
        $early = $this->employee('2021-03-01');
        $this->assertSame(0.0, $this->available($early, 'long_rest'));
        $errors = $this->errorsOf(fn () => $this->file($early, 'long_rest', '2026-12-07', '2026-12-11'));
        $this->assertStringContainsString('next on 01 Mar 2031', $errors['end'][0]);

        // ...unless the company chooses the generous reading.
        config(['hris.long_rest_from' => null]);
        $this->balances()->grantDue($early, today()->toImmutable());
        $this->assertSame(30.0, $this->available($early, 'long_rest'));
    }

    public function test_approving_takes_the_days_and_cancelling_gives_them_back(): void
    {
        $e = $this->employee();
        $request = $this->file($e, 'annual', '2026-11-16', '2026-11-20');   // Mon-Fri
        $this->assertSame(5.0, $request->days);
        $this->assertSame(12.0, $this->available($e));                      // nothing taken while waiting

        $this->service()->approve($request, User::factory()->create());
        $this->assertSame(7.0, $this->available($e));
        $this->assertSame(LeaveRequest::APPROVED, $request->fresh()->status);

        $this->service()->cancel($request->fresh(), User::factory()->create());
        $this->assertSame(12.0, $this->available($e));
        $this->assertSame(LeaveRequest::CANCELLED, $request->fresh()->status);
    }

    public function test_days_come_from_the_grant_that_expires_first(): void
    {
        config(['hris.leave_expiry_months' => 18]);
        $this->travelTo('2026-03-02 09:00');
        $e = $this->employee('2024-03-01');                                  // grants 1 Mar 2025 (to Sep 2026) and 1 Mar 2026
        $this->assertSame(24.0, $this->available($e));

        $request = $this->file($e, 'annual', '2026-03-09', '2026-03-10');
        $this->service()->approve($request, User::factory()->create());

        $use = LeaveBalanceEntry::where('kind', 'use')->sole();
        $this->assertSame('2025-03-01', LeaveBalanceEntry::find($use->grant_id)->date->toDateString());
        $this->assertSame(10.0, $this->available($e, 'annual', '2026-03-11') - 12.0);
    }

    public function test_waiting_requests_hold_their_days(): void
    {
        $e = $this->employee();
        $this->file($e, 'annual', '2026-11-16', '2026-11-25');               // 8 working days

        $errors = $this->errorsOf(fn () => $this->file($e, 'annual', '2026-12-01', '2026-12-07'));   // 5
        $this->assertSame('Only 4 days left (8 more waiting for approval), this request needs 5.', $errors['end'][0]);
    }

    public function test_overlapping_requests_are_refused(): void
    {
        $e = $this->employee();
        $this->file($e, 'annual', '2026-11-16', '2026-11-18');

        $errors = $this->errorsOf(fn () => $this->file($e, 'sick', '2026-11-18'));
        $this->assertStringStartsWith('Overlaps with Annual leave (cuti tahunan), 16 Nov to 18 Nov 2026', $errors['start'][0]);
    }

    public function test_gender_limits_and_missing_gender(): void
    {
        $man = $this->employee('2024-03-01', ['gender' => 'M']);
        $this->assertSame('Maternity leave (cuti melahirkan) is for women only.',
            $this->errorsOf(fn () => $this->file($man, 'maternity', '2026-11-16', '2027-02-15'))['type'][0]);

        $unknown = $this->employee('2024-03-01', ['gender' => null]);
        $this->assertStringContainsString('gender on the employee record first',
            $this->errorsOf(fn () => $this->file($unknown, 'paternity', '2026-11-16'))['type'][0]);
    }

    public function test_paid_family_leave_has_its_legal_maximum(): void
    {
        $e = $this->employee();
        $this->assertSame('Own wedding is at most 3 working days (UU 27/2026 Ps 149(4)a).',
            $this->errorsOf(fn () => $this->file($e, 'marriage', '2026-11-16', '2026-11-19'))['end'][0]);

        $this->assertSame(3.0, $this->file($e, 'marriage', '2026-11-16', '2026-11-18')->days);
    }

    public function test_maternity_is_3_months_plus_3_more_with_a_doctors_letter(): void
    {
        $e = $this->employee();

        $three = $this->file($e, 'maternity', '2026-11-16', '2027-02-15');
        $this->assertSame(92.0, $three->days);
        $this->service()->cancel($three, User::factory()->create());

        $errors = $this->errorsOf(fn () => $this->file($e, 'maternity', '2026-11-16', '2027-03-15'));
        $this->assertStringContainsString("needs a doctor's letter", $errors['attachment'][0]);

        $this->file($e, 'maternity', '2026-11-16', '2027-03-15', ['attachment_path' => 'leave/x.pdf', 'attachment_name' => 'surat.pdf']);

        $this->assertStringContainsString('at most 6 months',
            $this->errorsOf(fn () => $this->file($e, 'maternity', '2027-06-01', '2027-12-15'))['end'][0]);
    }

    public function test_half_days(): void
    {
        $e = $this->employee();
        $this->assertSame(0.5, $this->file($e, 'annual', '2026-11-16', null, ['half_day' => true])->days);

        $this->assertSame("Sick (sakit) can't be taken as a half day.",
            $this->errorsOf(fn () => $this->file($e, 'sick', '2026-11-17', null, ['half_day' => true]))['halfDay'][0]);
        $this->assertSame('A half day is a single day.',
            $this->errorsOf(fn () => $this->file($e, 'annual', '2026-11-18', '2026-11-19', ['half_day' => true]))['halfDay'][0]);
    }

    public function test_leave_must_fall_inside_the_employment(): void
    {
        $e = $this->employee('2024-03-01', ['end_date' => '2026-11-30']);

        $this->assertStringContainsString('joined on 01 Mar 2024', $this->errorsOf(fn () => $this->file($e, 'sick', '2024-02-28'))['start'][0]);
        $this->assertStringContainsString('last working day is 30 Nov 2026',
            $this->errorsOf(fn () => $this->file($e, 'annual', '2026-11-30', '2026-12-01'))['end'][0]);
        $this->assertSame('No working days in those dates (weekends and holidays don\'t count).',
            $this->errorsOf(fn () => $this->file($e, 'annual', '2026-11-14', '2026-11-15'))['end'][0]);
    }

    public function test_taking_long_rest_forfeits_that_years_annual_leave_and_cancel_restores_it(): void
    {
        $this->travelTo('2026-12-02 09:00');
        $e = $this->employee('2021-12-01');                                  // 30 long rest + 12 annual
        $this->assertSame(12.0, $this->available($e));

        $rest = $this->file($e, 'long_rest', '2026-12-07', '2027-01-05');    // 30 calendar days
        $this->assertSame(30.0, $rest->days);
        $this->service()->approve($rest, User::factory()->create());

        $this->assertSame(0.0, $this->available($e, 'long_rest'));
        $this->assertSame(0.0, $this->available($e));                        // Pasal 118(4)
        $this->assertSame('Long rest taken: no annual leave this year (Pasal 118(4))', LeaveBalanceEntry::where('kind', 'forfeit')->value('note'));

        $this->service()->cancel($rest->fresh(), User::factory()->create());
        $this->assertSame(30.0, $this->available($e, 'long_rest'));
        $this->assertSame(12.0, $this->available($e));
    }

    public function test_approval_checks_the_balance_again(): void
    {
        $e = $this->employee();
        $request = $this->file($e, 'annual', '2026-11-16', '2026-11-20');
        // The balance changed after filing (a correction now refuses to eat into waiting days,
        // so this writes to the ledger directly, like data from before that check).
        $grant = LeaveBalanceEntry::where('kind', LeaveBalanceEntry::GRANT)->sole();
        LeaveBalanceEntry::create(['employee_id' => $e->id, 'leave_type_id' => $grant->leave_type_id, 'grant_id' => $grant->id,
            'kind' => LeaveBalanceEntry::ADJUST, 'days' => -10, 'date' => today(), 'note' => 'Correction']);

        $errors = $this->errorsOf(fn () => $this->service()->approve($request, User::factory()->create()));
        $this->assertStringStartsWith("Can't approve: Only 2 days left", $errors['request'][0]);
        $this->assertSame(LeaveRequest::PENDING, $request->fresh()->status);
        $this->assertSame(2.0, $this->available($e));
    }

    public function test_a_decided_request_cant_be_decided_again(): void
    {
        $e = $this->employee();
        $user = User::factory()->create();
        $request = $this->file($e, 'sick', '2026-11-16');

        $this->service()->reject($request, $user, 'No letter');
        $this->assertSame('No letter', $request->fresh()->decision_note);
        $this->assertSame('This request was already rejected.', $this->errorsOf(fn () => $this->service()->approve($request, $user))['request'][0]);
        $this->assertSame('This request was already rejected.', $this->errorsOf(fn () => $this->service()->cancel($request, $user))['request'][0]);
        $this->assertSame('Only a request waiting for approval can be rejected.', $this->errorsOf(fn () => $this->service()->reject($request, $user))['request'][0]);
    }

    public function test_hr_adjustments_add_with_expiry_and_never_go_below_zero(): void
    {
        $e = $this->employee();
        $hr = User::factory()->create();

        $this->balances()->adjust($e, $this->type('annual'), 2, 'Long-service bonus', $hr);
        $this->assertSame(14.0, $this->available($e));

        $this->expectException(RuntimeException::class);
        $this->balances()->adjust($e, $this->type('annual'), -15, 'Too much', $hr);
    }

    public function test_no_grants_after_the_last_working_day(): void
    {
        $e = $this->employee('2024-12-01', ['end_date' => '2025-11-30']);

        $this->assertSame(0, LeaveBalanceEntry::where('employee_id', $e->id)->count());
    }

    public function test_the_balance_on_the_last_day_is_what_gets_paid_out(): void
    {
        // Pasal 232(4): unused days that haven't expired are paid when someone leaves.
        $e = $this->employee('2024-03-01', ['end_date' => '2026-12-31']);
        $this->service()->approve($this->file($e, 'annual', '2026-11-16', '2026-11-18'), User::factory()->create());

        $this->assertSame(9.0, $this->available($e, 'annual', '2026-12-31'));
    }

    public function test_the_daily_command(): void
    {
        $this->employee('2024-03-01');                    // already granted by the helper
        Employee::factory()->create(['join_date' => '2025-11-10', 'gender' => 'M']);   // first anniversary today

        $this->artisan('hris:grant-leave')->expectsOutput('Gave 1 new grant.')->assertSuccessful();
        $this->artisan('hris:grant-leave')->expectsOutput('Nothing due today.')->assertSuccessful();
    }
}
