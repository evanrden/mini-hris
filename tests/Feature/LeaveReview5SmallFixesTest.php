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
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Fixes from code review 5 (leave), the small batch. Each test names the finding it covers.
 * Test clock: Tuesday 10 Nov 2026.
 */
class LeaveReview5SmallFixesTest extends TestCase
{
    use RefreshDatabase;

    private function employee(array $attributes = []): Employee
    {
        $e = Employee::factory()->create(['join_date' => '2024-03-01', 'gender' => 'F', ...$attributes]);
        app(LeaveBalances::class)->grantDue($e, today()->toImmutable());

        return $e;
    }

    private function file(Employee $e, string $code, string $start, ?string $end = null, array $extra = []): LeaveRequest
    {
        return app(LeaveService::class)->file(['employee_id' => $e->id, 'leave_type_id' => LeaveType::byCode($code)->id,
            'start_date' => $start, 'end_date' => $end ?? $start, ...$extra], User::factory()->create());
    }

    public function test_an_employee_with_leave_history_is_deactivated_not_deleted(): void
    {
        // Review 5 #4: deleting cascaded away the leave history and left the letters on disk.
        $e = $this->employee(['name' => 'Ratna Sari']);
        $this->file($e, 'sick', '2026-11-09');
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::employees.index')->call('confirmDelete', $e->id)
            ->assertSee('0 attendance records, 0 scans, 1 leave and 0 overtime requests')
            ->call('delete');

        $this->assertNotNull($e->fresh());
        $this->assertSame('2026-11-10', $e->fresh()->end_date->toDateString());
        $this->assertSame(1, LeaveRequest::count());
    }

    public function test_the_database_also_refuses_to_delete_an_employee_with_leave(): void
    {
        $e = $this->employee();
        $this->file($e, 'sick', '2026-11-09');

        $this->expectException(QueryException::class);
        DB::table('employees')->where('id', $e->id)->delete();
    }

    public function test_an_employee_without_any_history_can_still_be_deleted(): void
    {
        $e = $this->employee();   // grants only, no requests
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::employees.index')->call('confirmDelete', $e->id)->call('delete');

        $this->assertNull($e->fresh());
        $this->assertSame(0, LeaveBalanceEntry::count());
    }

    public function test_deleting_a_request_deletes_its_letter(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('leave/letter.pdf', 'x');
        $request = $this->file($this->employee(), 'sick', '2026-11-09', null, ['attachment_path' => 'leave/letter.pdf', 'attachment_name' => 'letter.pdf']);

        $request->delete();

        Storage::disk('local')->assertMissing('leave/letter.pdf');
    }

    public function test_viewers_dont_see_hr_notes(): void
    {
        // Review 5 #7: the rejection note can describe someone's health.
        $e = $this->employee(['name' => 'Wulan Sakit']);
        $request = $this->file($e, 'sick', '2026-11-09');
        app(LeaveService::class)->reject($request, User::factory()->create(['name' => 'Ibu HR']), 'Letter says migraine, not covered');

        $this->actingAs(User::factory()->viewer()->create());
        Livewire::test('pages::leave.index')->set('status', 'all')
            ->assertSee('Wulan Sakit')->assertSee('Rejected by Ibu HR')->assertDontSee('migraine');

        $this->actingAs(User::factory()->create());
        Livewire::test('pages::leave.index')->set('status', 'all')->assertSee('migraine');
    }

    public function test_attachment_urls_dont_reveal_which_requests_exist(): void
    {
        // Review 5 e2e #5: /leave/abc/attachment was a 500 on PostgreSQL, and a viewer got 403
        // for an existing request but 404 for a missing one.
        $request = $this->file($this->employee(), 'sick', '2026-11-09');

        $this->actingAs(User::factory()->viewer()->create());
        $this->get("/leave/{$request->id}/attachment")->assertForbidden();
        $this->get('/leave/99999/attachment')->assertForbidden();
        $this->get('/leave/abc/attachment')->assertNotFound();

        $this->actingAs(User::factory()->create());
        $this->get('/leave/99999/attachment')->assertNotFound();
        $this->get("/leave/{$request->id}/attachment")->assertNotFound();   // no letter attached
    }

    public function test_cancelling_keeps_who_approved_it(): void
    {
        // Review 5 e2e #4: the canceller overwrote the approval record.
        $e = $this->employee();
        $approver = User::factory()->create(['name' => 'Pak Approver']);
        $canceller = User::factory()->create(['name' => 'Bu Canceller']);
        $request = $this->file($e, 'annual', '2026-11-16');
        app(LeaveService::class)->approve($request, $approver, 'OK');
        app(LeaveService::class)->cancel($request->fresh(), $canceller);

        $request->refresh();
        $this->assertSame([$approver->id, 'OK', $canceller->id], [$request->decided_by, $request->decision_note, $request->cancelled_by]);
        $this->assertNotNull($request->cancelled_at);

        $this->actingAs($canceller);
        Livewire::test('pages::leave.index')->set('status', 'all')
            ->assertSee('Approved by Pak Approver')->assertSee('Cancelled by Bu Canceller');
    }

    public function test_balances_tab_shows_waiting_long_rest_under_long_rest(): void
    {
        // Review 5 #8: a waiting long rest showed as "30 waiting" under annual leave.
        $this->travelTo('2026-12-02 09:00');
        $e = $this->employee(['join_date' => '2021-12-01']);
        $this->file($e, 'long_rest', '2026-12-07', '2027-01-05');

        $overview = app(LeaveBalances::class)->overview([$e->id], today()->toDateString())[$e->id];
        $this->assertSame([12.0, 0.0, 30.0, 30.0], [$overview['annual'], $overview['pending'], $overview['long_rest'], $overview['long_rest_pending']]);
    }

    public function test_29_february_joiners_get_leave_on_time_and_without_a_gap(): void
    {
        // Review 5 #9 / e2e #7: the command skipped them on 28 Feb. e2e #8: 0 days on 28 Feb 2028.
        $e = Employee::factory()->create(['join_date' => '2024-02-29']);

        $this->travelTo('2025-02-28 00:30');
        $this->artisan('hris:grant-leave')->expectsOutput('Gave 1 new grant.');
        $this->assertSame('2025-02-28', LeaveBalanceEntry::sole()->date->toDateString());

        $this->travelTo('2028-02-28 09:00');
        app(LeaveBalances::class)->grantDue($e, today()->toImmutable());
        $this->assertSame(12.0, app(LeaveBalances::class)->available($e->id, LeaveType::byCode('annual')->id, '2028-02-28'));
        $this->assertSame('2028-02-29', LeaveBalanceEntry::where('date', '2027-02-28')->value('expires_on')?->toDateString());
    }

    public function test_maternity_months_end_on_the_month_end_for_late_starts(): void
    {
        // Review 5 #11: 30 Nov + 3 months asked for a letter one day early.
        $e = $this->employee();
        $this->assertSame(91.0, $this->file($e, 'maternity', '2026-11-30', '2027-02-28')->days);   // no letter needed

        $other = $this->employee();
        $this->file($other, 'maternity', '2026-08-31', '2026-11-30');                              // 31 Aug: to 30 Nov
        $mid = $this->employee();
        $this->file($mid, 'maternity', '2026-11-10', '2027-02-09');                                // mid-month: unchanged

        $this->expectException(ValidationException::class);
        $this->file($this->employee(), 'maternity', '2026-11-10', '2027-02-10');
    }

    public function test_a_grant_can_exist_only_once(): void
    {
        // Review 5 #12: two overlapping grant runs could both insert the same grant.
        $e = $this->employee();
        $grant = LeaveBalanceEntry::sole();
        $this->assertSame("{$e->id}:".LeaveType::byCode('annual')->id.':2026-03-01', $grant->grant_key);

        $this->expectException(UniqueConstraintViolationException::class);
        LeaveBalanceEntry::create([...$grant->only(['employee_id', 'leave_type_id', 'kind', 'grant_key', 'days', 'note']),
            'date' => $grant->date, 'expires_on' => $grant->expires_on]);
    }

    public function test_the_nightly_grant_run_cant_overlap_itself(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'hris:grant-leave'));

        $this->assertNotNull($event);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_an_unexpected_error_leaves_no_uploaded_file(): void
    {
        Storage::fake('local');
        $e = $this->employee();
        $this->actingAs(User::factory()->create());
        $this->mock(LeaveService::class, function ($mock) {
            $mock->shouldReceive('check')->andReturn(['days' => 1.0, 'errors' => []]);
            $mock->shouldReceive('file')->andThrow(new \RuntimeException('database went away'));
        });

        try {
            Livewire::test('pages::leave.index')
                ->call('openNew')->set('employee_id', (string) $e->id)
                ->set('leave_type_id', (string) LeaveType::byCode('sick')->id)
                ->set('start', '2026-11-09')->set('end', '2026-11-09')
                ->set('attachment', UploadedFile::fake()->create('letter.pdf', 20, 'application/pdf'))
                ->call('save');
        } catch (\RuntimeException) {
        }

        $this->assertSame([], Storage::disk('local')->allFiles('leave'));
    }

    public function test_the_migration_kept_old_cancellations(): void
    {
        $this->assertTrue(Schema::hasColumns('leave_requests', ['cancelled_by', 'cancelled_at']));
        $this->assertTrue(Schema::hasColumn('leave_balance_entries', 'grant_key'));
        $this->assertSame(CarbonImmutable::class, get_class(today()));
    }
}
