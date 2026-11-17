<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\AttendanceStats;
use App\Services\LeaveBalances;
use App\Services\LeaveCalendar;
use App\Services\LeaveService;
use App\Services\MonthlyRecap;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Fixes from code review 5 (leave), attendance and leave on the same day.
 * Test clock: Tuesday 10 Nov 2026.
 */
class LeaveReview5AttendanceFixesTest extends TestCase
{
    use RefreshDatabase;

    private function employee(array $attributes = []): Employee
    {
        $e = Employee::factory()->create(['join_date' => '2024-03-01', 'gender' => 'F', ...$attributes]);
        app(LeaveBalances::class)->grantDue($e, today()->toImmutable());

        return $e;
    }

    private function approved(Employee $e, string $start, ?string $end = null, bool $half = false, string $code = 'annual'): LeaveRequest
    {
        $user = User::factory()->create();
        $request = app(LeaveService::class)->file(['employee_id' => $e->id, 'leave_type_id' => LeaveType::byCode($code)->id,
            'start_date' => $start, 'end_date' => $end ?? $start, 'half_day' => $half], $user);
        app(LeaveService::class)->approve($request, $user);

        return $request->fresh();
    }

    private function present(Employee $e, string $date, string $in = '08:00', ?string $out = '17:00'): void
    {
        Attendance::create(['employee_id' => $e->id, 'date' => $date, 'clock_in' => "{$date} {$in}:00",
            'clock_out' => $out ? "{$date} {$out}:00" : null]);
    }

    private function recapRow(Employee $e): array
    {
        return collect(app(MonthlyRecap::class)->forMonth(CarbonImmutable::parse('2026-11-01'))['rows'])->firstWhere('employee.id', $e->id);
    }

    public function test_leave_cant_be_filed_for_a_day_they_worked(): void
    {
        // Review 5 e2e #2: leave approved for a day already worked; the recap said H, the balance lost a day.
        $e = $this->employee(['name' => 'Rina Rajin']);
        $this->present($e, '2026-11-04');

        try {
            $this->approved($e, '2026-11-02', '2026-11-06');
            $this->fail('Should be refused.');
        } catch (ValidationException $ex) {
            $this->assertSame("Rina Rajin came in to work on 04 Nov 2026. Leave can't cover a day they worked: change the dates, or ask for half a day.",
                $ex->errors()['start'][0]);
        }

        // Half a day is fine: they worked the other half.
        $this->approved($e, '2026-11-04', null, half: true);
        $this->assertSame(11.5, app(LeaveBalances::class)->available($e->id, LeaveType::byCode('annual')->id, '2026-11-10'));
    }

    public function test_a_weekend_scan_inside_working_day_leave_is_no_clash(): void
    {
        $e = $this->employee();
        $this->present($e, '2026-11-07');   // Saturday
        $this->assertSame(6.0, $this->approved($e, '2026-11-02', '2026-11-09')->days);   // Mon 2 - Mon 9: 6 working days
    }

    public function test_approval_rechecks_attendance_added_after_filing(): void
    {
        $e = $this->employee();
        $user = User::factory()->create();
        $request = app(LeaveService::class)->file(['employee_id' => $e->id, 'leave_type_id' => LeaveType::byCode('annual')->id,
            'start_date' => '2026-11-02', 'end_date' => '2026-11-03'], $user);
        $this->present($e, '2026-11-03');   // e.g. an import of the machine scans

        $this->expectException(ValidationException::class);
        app(LeaveService::class)->approve($request, $user);
    }

    public function test_hr_cant_clock_in_someone_on_approved_leave_today(): void
    {
        // Review 5 e2e #2: HR could clock someone in on an approved leave day with no warning.
        $e = $this->employee(['name' => 'Sari Cuti']);
        $this->approved($e, '2026-11-10');
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::attendance.index')->set('employee_id', (string) $e->id)->call('clockIn')
            ->assertHasErrors('employee_id')->assertSee('Sari Cuti is on approved leave today.');
        $this->assertSame(0, Attendance::count());

        // Half a day of leave: they can still come in for the other half.
        $half = $this->employee();
        $this->approved($half, '2026-11-10', null, half: true);
        Livewire::test('pages::attendance.index')->set('employee_id', (string) $half->id)->call('clockIn')->assertHasNoErrors();
        $this->assertSame(1, Attendance::count());
    }

    public function test_the_attendance_list_flags_work_on_a_leave_day(): void
    {
        $e = $this->employee();
        $this->approved($e, '2026-11-05');
        $this->present($e, '2026-11-05');   // imported scan after the approval
        $half = $this->employee();
        $this->approved($half, '2026-11-05', null, half: true);
        $this->present($half, '2026-11-05', '12:45');
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::attendance.index')->set('date', '2026-11-05')
            ->assertSee('Also on approved leave')->assertSee('Half-day leave')->assertDontSee('Late 2');

        $this->assertSame([['employee_id' => $e->id, 'name' => $e->name, 'date' => '2026-11-05']],
            app(LeaveCalendar::class)->worked(null, '2026-11-01', '2026-11-30'));
    }

    public function test_half_day_leave_without_coming_in_is_half_absent(): void
    {
        // Review 5 #10 / e2e #3: the recap showed C (a full leave day) and the no-show was hidden.
        $e = $this->employee();
        $this->approved($e, '2026-11-09', null, half: true);
        foreach (['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06'] as $d) {
            $this->present($e, $d);
        }

        $row = $this->recapRow($e);
        $this->assertSame('½A', $row['codes'][9]);
        $this->assertSame([5, 0.5, 0.5, 6], [$row['present'], $row['absent'], $row['leave'], $row['work_days']]);
        $this->assertSame(91, $row['rate']);   // 5 / (6 - 0.5)

        // On the day itself they're expected for the other half: absent, not "on leave".
        $stats = app(AttendanceStats::class)->forDay(CarbonImmutable::parse('2026-11-09'));
        $this->assertSame(0, $stats['on_leave']);
        $this->assertContains($e->id, app(AttendanceStats::class)->absentQuery(CarbonImmutable::parse('2026-11-09'))->pluck('id')->all());
    }

    public function test_half_day_leave_and_worked_the_other_half_adds_up(): void
    {
        $e = $this->employee();
        $this->approved($e, '2026-11-09', null, half: true);
        $this->present($e, '2026-11-09', '12:30');
        foreach (['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06'] as $d) {
            $this->present($e, $d);
        }

        $row = $this->recapRow($e);
        $this->assertSame('½C', $row['codes'][9]);
        $this->assertSame([5.5, 0.5, 0, 6], [$row['present'], $row['leave'], $row['absent'], $row['work_days']]);
        $this->assertSame(100, $row['rate']);
    }

    public function test_half_day_leave_doesnt_break_an_absent_streak(): void
    {
        $e = $this->employee(['name' => 'Kenes Hilang']);
        $this->approved($e, '2026-11-05', null, half: true);   // Thu; nothing attended Wed-Mon

        $streak = collect(app(AttendanceStats::class)->absentStreaks())->firstWhere('employee.id', $e->id);
        $this->assertNotNull($streak);
        $this->assertGreaterThanOrEqual(5, $streak['days']);
    }

    public function test_an_import_says_who_worked_on_an_approved_leave_day(): void
    {
        $e = $this->employee(['employee_number' => 'EMP-0001', 'name' => 'Tono Datang']);
        $this->approved($e, '2026-11-09');
        $this->actingAs(User::factory()->create());
        $upload = UploadedFile::fake()->createWithContent('mesin.csv', "Employee number,Date,Clock in,Clock out\nEMP-0001,2026-11-09,07:40,17:00\nEMP-0001,2026-11-06,07:40,17:00\n");

        Livewire::test('pages::attendance.index')->set('file', $upload)->call('analyzeImport')->call('confirmImport')
            ->assertDispatched('toast-show', fn (string $event, array $params) => str_contains(json_encode($params), 'Tono Datang (09 Nov)'));

        $this->assertSame(2, Attendance::count());   // scans are facts: saved anyway
    }

    public function test_the_recap_page_and_export_explain_half_days(): void
    {
        $e = $this->employee();
        $this->approved($e, '2026-11-09', null, half: true);
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::attendance.recap')->set('month', '2026-11')->set('showDays', true)
            ->assertSee('½A')->assertSee('half a day of leave, absent the other half');
    }
}
