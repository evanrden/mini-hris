<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalanceEntry;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\LeaveBalances;
use App\Services\LeaveService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Fixes from code review 5 (leave), the balance batch. Each test names the finding it covers.
 * Test clock: Tuesday 10 Nov 2026.
 */
class LeaveReview5BalanceFixesTest extends TestCase
{
    use RefreshDatabase;

    private function employee(array $attributes = []): Employee
    {
        // Permanent, no probation: the random contract dates mustn't clash with a new join date.
        $e = Employee::factory()->create(['join_date' => '2024-03-01', 'gender' => 'F', 'employment_status' => 'permanent',
            'probation_end_date' => null, 'contract_end_date' => null, ...$attributes]);
        app(LeaveBalances::class)->grantDue($e, today()->toImmutable());

        return $e;
    }

    private function approved(Employee $e, string $code, string $start, ?string $end = null): LeaveRequest
    {
        $user = User::factory()->create();
        $request = app(LeaveService::class)->file(['employee_id' => $e->id, 'leave_type_id' => LeaveType::byCode($code)->id,
            'start_date' => $start, 'end_date' => $end ?? $start], $user);
        app(LeaveService::class)->approve($request, $user);

        return $request->fresh();
    }

    private function annualLeft(Employee $e, string $on = '2026-11-10'): float
    {
        return app(LeaveBalances::class)->available($e->id, LeaveType::byCode('annual')->id, $on);
    }

    /** Joined 1 Nov 2021: 5 years on 1 Nov 2026, so 12 days annual leave and 30 days long rest. */
    private function fiveYears(): Employee
    {
        return $this->employee(['join_date' => '2021-11-01']);
    }

    public function test_cancelling_annual_leave_in_a_long_rest_year_gives_nothing_back(): void
    {
        // Review 5 #1 (Pasal 118(4)): cancelling earlier annual leave made annual leave bookable again.
        $e = $this->fiveYears();
        $annual = $this->approved($e, 'annual', '2026-11-16', '2026-11-17');
        $longRest = $this->approved($e, 'long_rest', '2026-12-01', '2026-12-30');
        $this->assertSame(0.0, $this->annualLeft($e));

        app(LeaveService::class)->cancel($annual, User::factory()->create());
        $this->assertSame(0.0, $this->annualLeft($e));

        // Cancelling the long rest frees the whole year again: 12 days, nothing lost.
        app(LeaveService::class)->cancel($longRest, User::factory()->create());
        $this->assertSame(12.0, $this->annualLeft($e));
        $this->assertSame(30.0, app(LeaveBalances::class)->available($e->id, LeaveType::byCode('long_rest')->id, '2026-11-10'));
    }

    public function test_long_rest_forfeits_only_that_years_annual_grant(): void
    {
        // Review 5 #3: every valid annual grant and HR's added days were forfeited.
        $e = $this->fiveYears();
        app(LeaveBalances::class)->adjust($e, LeaveType::byCode('annual'), 3, 'Extra days for the stock count', User::factory()->create());

        $this->approved($e, 'long_rest', '2026-12-01', '2026-12-30');

        $this->assertSame(3.0, $this->annualLeft($e));
    }

    public function test_never_expiring_leave_isnt_back_filled_for_every_past_year(): void
    {
        // Review 5 #3: with HRIS_LEAVE_EXPIRY_MONTHS=0 a 2010 joiner got 16 grants (192 days).
        config(['hris.leave_expiry_months' => 0]);
        $e = $this->employee(['join_date' => '2010-01-15']);

        $this->assertSame(1, LeaveBalanceEntry::where('kind', 'grant')->count());
        $this->assertSame(12.0, $this->annualLeft($e));

        // Once tracked, no year is skipped, even if nothing ran for a long time.
        $this->travelTo('2028-02-01 09:00');
        app(LeaveBalances::class)->grantDue($e, today()->toImmutable());
        $this->assertSame(['2026-01-15', '2027-01-15', '2028-01-15'],
            LeaveBalanceEntry::where('kind', 'grant')->orderBy('date')->get()->map(fn ($g) => $g->date->toDateString())->all());
    }

    public function test_correcting_the_join_date_moves_the_leave_instead_of_doubling_it(): void
    {
        // Review 5 #2: 12 days became 24.
        $e = $this->employee(['join_date' => '2024-03-01']);
        $this->approved($e, 'annual', '2026-11-16', '2026-11-17');
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::employees.index')->call('edit', $e->id)
            ->set('join_date', '2024-05-01')->set('probation_end_date', '')->call('save')->assertHasNoErrors();

        $grant = LeaveBalanceEntry::where('kind', 'grant')->sole();
        $this->assertSame(['2026-05-01', '2027-05-01'], [$grant->date->toDateString(), $grant->expires_on->toDateString()]);
        $this->assertSame(10.0, $this->annualLeft($e));   // the 2 days taken stay taken
    }

    public function test_a_join_date_that_would_remove_used_leave_is_refused(): void
    {
        $e = $this->employee(['join_date' => '2024-03-01']);
        $this->approved($e, 'annual', '2026-11-16');
        $this->actingAs(User::factory()->create());

        // Joining Dec 2025 means no annual leave until Dec 2026, but a day was already taken.
        $page = Livewire::test('pages::employees.index')->call('edit', $e->id)
            ->set('join_date', '2025-12-01')->set('probation_end_date', '')->call('save');
        $this->assertSame(['Year 2 annual leave (given on 01 Mar 2026) has already been used and wouldn\'t exist with these dates. Cancel that leave first.'],
            $page->errors()->get('join_date'));

        $this->assertSame('2024-03-01', $e->fresh()->join_date->toDateString());
        $this->assertSame('2026-03-01', LeaveBalanceEntry::where('kind', 'grant')->sole()->date->toDateString());
    }

    public function test_an_earlier_join_date_gives_the_leave_that_is_now_due(): void
    {
        $e = $this->employee(['join_date' => '2026-01-05']);   // no leave yet
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::employees.index')->call('edit', $e->id)
            ->set('join_date', '2025-06-02')->set('probation_end_date', '')->call('save')->assertHasNoErrors();

        $this->assertSame(12.0, $this->annualLeft($e));
    }

    public function test_the_last_working_day_must_cover_approved_or_waiting_leave(): void
    {
        // Review 5 #5: leave after the last working day stayed charged (wrong payout).
        $e = $this->employee();
        $this->approved($e, 'annual', '2026-11-23', '2026-11-27');
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::employees.index')->call('edit', $e->id)
            ->set('end_date', '2026-11-20')->call('save')
            ->assertHasErrors(['end_date' => 'The last working day must cover leave already approved or waiting (until 27 Nov 2026). Cancel or change that leave first.']);

        Livewire::test('pages::employees.index')->call('edit', $e->id)
            ->set('end_date', '2026-11-27')->call('save')->assertHasNoErrors();
    }

    public function test_a_new_holiday_inside_leave_is_counted_again(): void
    {
        // Review 5 #6 / e2e #1: a company holiday inside approved leave stayed charged.
        $e = $this->employee();
        $leave = $this->approved($e, 'annual', '2026-11-23', '2026-11-27');   // Mon-Fri, 5 days
        $other = $this->employee();
        $waiting = app(LeaveService::class)->file(['employee_id' => $other->id, 'leave_type_id' => LeaveType::byCode('annual')->id,
            'start_date' => '2026-11-25', 'end_date' => '2026-11-26'], User::factory()->create());
        $half = $this->employee();
        $halfDay = app(LeaveService::class)->file(['employee_id' => $half->id, 'leave_type_id' => LeaveType::byCode('annual')->id,
            'start_date' => '2026-11-25', 'end_date' => '2026-11-25', 'half_day' => true], User::factory()->create());
        $this->assertSame(7.0, $this->annualLeft($e));

        $this->actingAs(User::factory()->create());
        $page = Livewire::test('pages::holidays.index')
            ->set('newDate', '2026-11-25')->set('newName', 'Hari Jadi PT Contoh')->call('add')->assertHasNoErrors();

        $this->assertSame([4.0, 8.0], [$leave->fresh()->days, $this->annualLeft($e)]);
        $this->assertSame(1.0, $waiting->fresh()->days);
        $this->assertSame(LeaveRequest::CANCELLED, $halfDay->fresh()->status);

        // Removing it counts the day again.
        $page->call('remove', Holiday::where('date', '2026-11-25')->value('id'));
        $this->assertSame([5.0, 7.0], [$leave->fresh()->days, $this->annualLeft($e)]);
        $this->assertSame(2.0, $waiting->fresh()->days);
    }

    public function test_a_removed_holiday_that_needs_more_days_than_left_is_reported(): void
    {
        $e = $this->employee();
        Holiday::create(['date' => '2026-11-25', 'name' => 'Hari Jadi PT Contoh', 'type' => Holiday::COMPANY]);
        $leave = $this->approved($e, 'annual', '2026-11-16', '2026-11-27');   // 10 working days with the holiday... minus 1
        $this->approved($e, 'annual', '2026-12-01', '2026-12-03');            // 9 + 3 = all 12 days
        $this->assertSame(0.0, $this->annualLeft($e));

        $this->actingAs(User::factory()->create());
        Livewire::test('pages::holidays.index')->call('remove', Holiday::where('date', '2026-11-25')->value('id'));

        $this->assertSame(9.0, $leave->fresh()->days);   // kept as it was
        $this->assertSame(0.0, $this->annualLeft($e));
    }

    public function test_approval_charges_the_days_as_counted_now(): void
    {
        // Review 5 e2e #1: approve() checked the new count but charged the old one.
        $e = $this->employee();
        $user = User::factory()->create();
        $request = app(LeaveService::class)->file(['employee_id' => $e->id, 'leave_type_id' => LeaveType::byCode('annual')->id,
            'start_date' => '2026-11-23', 'end_date' => '2026-11-25'], $user);
        Holiday::create(['date' => '2026-11-24', 'name' => 'Hari Jadi PT Contoh', 'type' => Holiday::COMPANY]);   // e.g. from the seeder

        app(LeaveService::class)->approve($request, $user);

        $this->assertSame(2.0, $request->fresh()->days);
        $this->assertSame(10.0, $this->annualLeft($e));
    }

    public function test_the_leave_page_gives_due_leave_without_a_scheduler(): void
    {
        // Found in review 5: nothing runs the scheduler on a laptop, so anniversaries got nothing.
        $e = Employee::factory()->create(['join_date' => '2025-11-10']);   // 1 year today
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::leave.index');

        $this->assertSame(12.0, $this->annualLeft($e));
        $this->assertTrue(Cache::has('leave-grants-ran:2026-11-10'));
    }

    public function test_filing_on_an_anniversary_sees_the_new_days(): void
    {
        $e = Employee::factory()->create(['join_date' => '2025-11-10', 'gender' => 'F']);

        $request = app(LeaveService::class)->file(['employee_id' => $e->id, 'leave_type_id' => LeaveType::byCode('annual')->id,
            'start_date' => '2026-11-16', 'end_date' => '2026-11-16'], User::factory()->create());

        $this->assertSame(1.0, $request->days);
    }

    public function test_a_correction_cant_eat_into_days_waiting_for_approval(): void
    {
        // Review 5 e2e #9: a -4 correction with 12 days waiting left a request unapprovable.
        $e = $this->employee();
        app(LeaveService::class)->file(['employee_id' => $e->id, 'leave_type_id' => LeaveType::byCode('annual')->id,
            'start_date' => '2026-11-16', 'end_date' => '2026-11-20'], User::factory()->create());

        try {
            app(LeaveBalances::class)->adjust($e, LeaveType::byCode('annual'), -10, 'Correction', User::factory()->create());
            $this->fail('The correction should be refused.');
        } catch (\RuntimeException $ex) {
            $this->assertSame('5 days are waiting for approval and only 2 would be left for them. Reject or cancel one of those requests first, or take away at most 7.', $ex->getMessage());
        }
        $this->assertSame(12.0, $this->annualLeft($e));

        app(LeaveBalances::class)->adjust($e, LeaveType::byCode('annual'), -7, 'Correction', User::factory()->create());
        $this->assertSame(5.0, $this->annualLeft($e));

        $this->expectExceptionMessage("The balance can't go below zero: only 5 left.");
        app(LeaveBalances::class)->adjust($e, LeaveType::byCode('annual'), -6, 'Correction', User::factory()->create());
    }

    public function test_the_correction_message_shows_on_the_page(): void
    {
        $e = $this->employee();
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::leave.index')->set('tab', 'balances')
            ->call('openAdjust', $e->id)->set('adjustDays', '-13')->set('adjustNote', 'Typo')->call('saveAdjust')
            ->assertSee("The balance can't go below zero: only 12 left.");
    }

    public function test_a_partly_given_back_request_is_not_refunded_twice(): void
    {
        $e = $this->employee();
        $leave = $this->approved($e, 'annual', '2026-11-23', '2026-11-27');
        app(LeaveService::class)->recountDay(CarbonImmutable::parse('2026-11-25'), User::factory()->create(), 'test');
        $this->assertSame(7.0, $this->annualLeft($e));   // nothing changed: no holiday yet

        Holiday::create(['date' => '2026-11-25', 'name' => 'Hari Jadi PT Contoh', 'type' => Holiday::COMPANY]);
        app(LeaveService::class)->recountDay(CarbonImmutable::parse('2026-11-25'), User::factory()->create(), 'test');
        app(LeaveService::class)->cancel($leave->fresh(), User::factory()->create());

        $this->assertSame(12.0, $this->annualLeft($e));
    }

    public function test_validation_errors_are_still_validation_errors(): void
    {
        $this->expectException(ValidationException::class);
        app(LeaveService::class)->file(['employee_id' => $this->employee()->id, 'leave_type_id' => LeaveType::byCode('annual')->id,
            'start_date' => '2026-11-16', 'end_date' => '2026-11-15'], User::factory()->create());
    }
}
