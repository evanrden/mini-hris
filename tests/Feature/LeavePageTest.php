<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\AttendanceStats;
use App\Services\LeaveBalances;
use App\Services\LeaveService;
use App\Services\MonthlyRecap;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Step 5a, part 2: the leave page, and leave in attendance, the recap and the dashboard.
 * Test clock: Tuesday 10 Nov 2026.
 */
class LeavePageTest extends TestCase
{
    use RefreshDatabase;

    private function employee(array $attributes = []): Employee
    {
        $e = Employee::factory()->create(['join_date' => '2024-03-01', 'gender' => 'F', ...$attributes]);
        app(LeaveBalances::class)->grantDue($e, today()->toImmutable());

        return $e;
    }

    private function type(string $code): LeaveType
    {
        return LeaveType::byCode($code);
    }

    /** A request filed and approved through the service. */
    private function approved(Employee $e, string $code, string $start, ?string $end = null): LeaveRequest
    {
        $hr = User::factory()->create();
        $request = app(LeaveService::class)->file(['employee_id' => $e->id, 'leave_type_id' => $this->type($code)->id,
            'start_date' => $start, 'end_date' => $end ?? $start], $hr);
        app(LeaveService::class)->approve($request, $hr);

        return $request->fresh();
    }

    private function present(Employee $e, string $date, string $in = '07:55'): void
    {
        Attendance::create(['employee_id' => $e->id, 'date' => $date, 'clock_in' => "$date $in:00", 'clock_out' => "$date 17:05:00"]);
    }

    public function test_hr_files_a_request_and_sees_the_days_and_balance_first(): void
    {
        $e = $this->employee(['name' => 'Sari Wulandari']);
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::leave.index')
            ->call('openNew')
            ->set('pickerSearch', $e->employee_number)->assertSet('employee_id', (string) $e->id)
            ->set('leave_type_id', (string) $this->type('annual')->id)
            ->set('start', '2026-11-16')->set('end', '2026-11-20')
            ->assertSeeText('5 working days (weekends and holidays')
            ->assertSeeText('Balance: 12')->assertSeeText('7 after this')
            ->set('reason', 'Pulang kampung')
            ->call('save')->assertHasNoErrors()
            ->assertSee('Sari Wulandari')->assertSee('Waiting for approval');

        $request = LeaveRequest::sole();
        $this->assertSame([LeaveRequest::PENDING, 5.0, 'Pulang kampung'], [$request->status, $request->days, $request->reason]);
    }

    public function test_a_hidden_half_day_tick_never_blocks_saving(): void
    {
        // Found in the browser: tick "Half day" on one day, widen the dates (the box disappears),
        // and saving failed with "A half day is a single day".
        $e = $this->employee();
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::leave.index')
            ->call('openNew')->set('employee_id', (string) $e->id)
            ->set('leave_type_id', (string) $this->type('annual')->id)
            ->set('start', '2026-11-23')->set('end', '2026-11-23')
            ->set('halfDay', true)->assertSet('halfDay', true)
            ->set('end', '2026-11-27')->assertSet('halfDay', false)
            ->call('save')->assertHasNoErrors();

        $this->assertSame([5.0, false], [LeaveRequest::sole()->days, LeaveRequest::sole()->half_day]);

        // Switching to a type without half days clears it too.
        Livewire::test('pages::leave.index')
            ->call('openNew')->set('employee_id', (string) $e->id)
            ->set('leave_type_id', (string) $this->type('annual')->id)
            ->set('start', '2026-11-30')->set('end', '2026-11-30')->set('halfDay', true)
            ->set('leave_type_id', (string) $this->type('sick')->id)->assertSet('halfDay', false);
    }

    public function test_compact_date_ranges_in_the_list(): void
    {
        $e = $this->employee();
        $this->approved($e, 'annual', '2026-11-23', '2026-11-27');
        $this->approved($e, 'annual', '2026-11-30', '2026-12-01');
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::leave.index')->set('status', 'approved')
            ->assertSee('23–27 Nov 2026')->assertSee('30 Nov – 1 Dec 2026');
    }

    public function test_the_page_shows_the_legal_problems_before_saving(): void
    {
        $e = $this->employee(['join_date' => '2026-06-01']);
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::leave.index')
            ->call('openNew')->set('employee_id', (string) $e->id)
            ->set('leave_type_id', (string) $this->type('annual')->id)
            ->set('start', '2026-11-16')->set('end', '2026-11-16')
            ->assertSee('Annual leave starts after 12 months of work: from 01 Jun 2027')
            ->call('save')
            ->assertHasErrors(['end']);
        $this->assertSame(0, LeaveRequest::count());
    }

    public function test_approve_reject_and_cancel_from_the_page(): void
    {
        $e = $this->employee();
        $hr = User::factory()->create();
        $service = app(LeaveService::class);
        $first = $service->file(['employee_id' => $e->id, 'leave_type_id' => $this->type('annual')->id, 'start_date' => '2026-11-16', 'end_date' => '2026-11-17'], $hr);
        $second = $service->file(['employee_id' => $e->id, 'leave_type_id' => $this->type('annual')->id, 'start_date' => '2026-11-23', 'end_date' => '2026-11-23'], $hr);
        $this->actingAs($hr);

        $page = Livewire::test('pages::leave.index')
            ->call('approve', $first->id)
            ->call('openReject', $second->id)->call('reject')->assertHasErrors(['decisionNote' => 'required'])
            ->set('decisionNote', 'Stock count that day')->call('reject')->assertHasNoErrors();

        $this->assertSame(LeaveRequest::APPROVED, $first->fresh()->status);
        $this->assertSame('Stock count that day', $second->fresh()->decision_note);
        $this->assertSame(10.0, app(LeaveBalances::class)->available($e->id, $this->type('annual')->id, today()->toDateString()));

        $page->call('cancel', $first->id);
        $this->assertSame(LeaveRequest::CANCELLED, $first->fresh()->status);
        $this->assertSame(12.0, app(LeaveBalances::class)->available($e->id, $this->type('annual')->id, today()->toDateString()));
    }

    public function test_a_doctors_letter_is_private_and_only_hr_can_open_it(): void
    {
        Storage::fake('local');
        $e = $this->employee();
        $hr = User::factory()->create();
        $this->actingAs($hr);

        Livewire::test('pages::leave.index')
            ->call('openNew')->set('employee_id', (string) $e->id)
            ->set('leave_type_id', (string) $this->type('sick')->id)
            ->set('start', '2026-11-09')->set('end', '2026-11-09')
            ->set('attachment', UploadedFile::fake()->create('surat-dokter.pdf', 120, 'application/pdf'))
            ->call('save')->assertHasNoErrors();

        $request = LeaveRequest::sole();
        Storage::disk('local')->assertExists($request->attachment_path);
        $this->assertStringStartsWith('leave/', $request->attachment_path);

        $this->get(route('leave.attachment', $request))->assertOk()->assertDownload('surat-dokter.pdf');
        $this->actingAs(User::factory()->viewer()->create())->get(route('leave.attachment', $request))->assertForbidden();
    }

    public function test_a_refused_request_leaves_no_file_behind(): void
    {
        Storage::fake('local');
        $e = $this->employee();
        $this->approved($e, 'annual', '2026-11-09');
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::leave.index')
            ->call('openNew')->set('employee_id', (string) $e->id)
            ->set('leave_type_id', (string) $this->type('sick')->id)
            ->set('start', '2026-11-09')->set('end', '2026-11-09')
            ->set('attachment', UploadedFile::fake()->create('letter.pdf', 50, 'application/pdf'))
            ->call('save')->assertHasErrors(['start']);

        $this->assertSame([], Storage::disk('local')->allFiles('leave'));
    }

    public function test_the_letter_can_be_added_later(): void
    {
        Storage::fake('local');
        $e = $this->employee();
        $sick = $this->approved($e, 'sick', '2026-11-09');
        $this->assertTrue($sick->missingLetter());
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::leave.index')->set('status', 'approved')
            ->assertSee("No doctor's letter: unpaid until added", false)
            ->call('openLetter', $sick->id)
            ->set('letter', UploadedFile::fake()->create('scan.exe', 10))->call('saveLetter')->assertHasErrors(['letter'])
            ->set('letter', UploadedFile::fake()->image('surat.jpg'))->call('saveLetter')->assertHasNoErrors()
            ->assertDontSee("No doctor's letter: unpaid until added", false);

        $this->assertFalse($sick->fresh()->missingLetter());
    }

    public function test_viewers_see_the_list_but_not_reasons_and_cannot_change_anything(): void
    {
        $e = $this->employee(['name' => 'Rina Kusuma']);
        app(LeaveService::class)->file(['employee_id' => $e->id, 'leave_type_id' => $this->type('sick')->id,
            'start_date' => '2026-11-09', 'end_date' => '2026-11-09', 'reason' => 'Demam berdarah'], User::factory()->create());
        $request = LeaveRequest::sole();
        $this->actingAs(User::factory()->viewer()->create());

        $this->get(route('leave.index'))->assertOk()
            ->assertSee('Rina Kusuma')->assertDontSee('Demam berdarah')->assertDontSee('New request')
            ->assertDontSee('wire:click="approve(', false)->assertDontSee('wire:click="cancel(', false);

        Livewire::test('pages::leave.index')->call('approve', $request->id)->assertForbidden();
        Livewire::test('pages::leave.index')->call('openNew')->assertForbidden();
        Livewire::test('pages::leave.index')->call('cancel', $request->id)->assertForbidden();
        Livewire::test('pages::leave.index')->call('openAdjust', $e->id)->assertForbidden();
        Livewire::test('pages::leave.index')->call('_startUpload', 'attachment', [['name' => 'x.pdf', 'size' => 10, 'type' => 'application/pdf']], false)->assertForbidden();
        $this->assertSame(LeaveRequest::PENDING, $request->fresh()->status);
    }

    public function test_balances_tab_and_corrections(): void
    {
        $old = $this->employee(['name' => 'Agus Hidayat']);
        $this->employee(['name' => 'Nina Baru', 'join_date' => '2026-06-01']);
        $this->actingAs(User::factory()->create());

        $page = Livewire::test('pages::leave.index')->set('tab', 'balances')
            ->assertSee('Agus Hidayat')->assertSee('01 Mar 2027')   // expiry of the 12 days
            ->assertSee('from 01 Jun 2027');                         // the new joiner

        $page->call('openAdjust', $old->id)->set('adjustDays', '0.3')->set('adjustNote', 'x')->call('saveAdjust')->assertHasErrors(['adjustDays'])
            ->set('adjustDays', '-20')->call('saveAdjust')->assertHasErrors(['adjustDays'])
            ->set('adjustDays', '1.5')->set('adjustNote', '')->call('saveAdjust')->assertHasErrors(['adjustNote'])
            ->set('adjustNote', 'Bonus for the audit')->call('saveAdjust')->assertHasNoErrors();

        $this->assertSame(13.5, app(LeaveBalances::class)->available($old->id, $this->type('annual')->id, today()->toDateString()));
    }

    public function test_odd_url_values_fall_back_to_the_defaults(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::withQueryParams(['tab' => 'x', 'status' => 'nope', 'type' => 'abc'])->test('pages::leave.index')
            ->assertSet('tab', 'requests')->assertSet('status', 'pending')->assertSet('type', '');
    }

    public function test_approved_leave_is_never_absent_in_the_recap(): void
    {
        $e = $this->employee();
        // Week of Mon 2 Nov: present Mon, sick Tue, annual Wed-Thu, nothing on Fri (absent).
        $this->present($e, '2026-11-02');
        $this->approved($e, 'sick', '2026-11-03');
        $this->approved($e, 'annual', '2026-11-04', '2026-11-05');
        $this->approved($e, 'unpaid', '2026-11-09');

        $r = app(MonthlyRecap::class)->forMonth(CarbonImmutable::parse('2026-11-01'));
        $row = collect($r['rows'])->firstWhere('employee.id', $e->id);

        $this->assertSame(['-', 'H', 'S', 'C', 'C', 'A', '-', '-', 'I'], array_values(array_slice($row['codes'], 0, 9, true)));
        $this->assertSame([6, 1, 1, 2, 1, 1], [$row['work_days'], $row['present'], $row['absent'], $row['leave'], $row['sick'], $row['permit']]);
        $this->assertSame(50, $row['rate']);   // 1 present of 2 expected days (6 - 4 on leave)
        $this->assertSame([2, 1, 1], [$r['totals']['leave'], $r['totals']['sick'], $r['totals']['permit']]);
    }

    public function test_half_day_leave_in_the_morning_is_not_late(): void
    {
        $e = $this->employee();
        $this->approved($e, 'annual', '2026-11-09');
        LeaveRequest::query()->update(['half_day' => true, 'days' => 0.5]);
        $this->present($e, '2026-11-09', '12:30');

        $row = collect(app(MonthlyRecap::class)->forMonth(CarbonImmutable::parse('2026-11-01'))['rows'])->firstWhere('employee.id', $e->id);
        $this->assertSame('½C', $row['codes'][9]);   // half leave, worked the other half (review 5)
        $this->assertSame(0, $row['late_count']);
        $this->assertSame(0, app(AttendanceStats::class)->forDay(CarbonImmutable::parse('2026-11-09'))['late']);
    }

    public function test_attendance_and_dashboard_count_leave_separately(): void
    {
        $onLeave = $this->employee(['name' => 'Dewi Cuti']);
        $absent = $this->employee(['name' => 'Bambang Alpa']);
        $this->approved($onLeave, 'annual', '2026-11-10');
        $this->actingAs(User::factory()->create());

        $stats = app(AttendanceStats::class)->forDay(today());
        $this->assertSame([1, 1], [$stats['absent'], $stats['on_leave']]);
        $this->assertSame(['Bambang Alpa'], app(AttendanceStats::class)->absentQuery(today())->pluck('name')->all());

        Livewire::test('pages::attendance.index')->assertSee('1 on approved leave');
        Livewire::test('pages::dashboard')->assertSee('On leave today');
    }

    public function test_hr_is_warned_about_absent_days_in_a_row(): void
    {
        // Working days before today (Tue 10 Nov): Mon 9, Fri 6, Thu 5, Wed 4, Tue 3, Mon 2.
        $gone = $this->employee(['name' => 'Joko Hilang']);
        $sick = $this->employee(['name' => 'Tono Sakit']);
        $back = $this->employee(['name' => 'Wati Masuk']);
        $this->present($gone, '2026-11-02');                       // then 5 working days missing
        $this->approved($sick, 'sick', '2026-11-03', '2026-11-09'); // missing too, but on sick leave
        $this->present($sick, '2026-11-02');
        $this->present($back, '2026-11-09');

        $streaks = app(AttendanceStats::class)->absentStreaks(3);
        $this->assertSame([['Joko Hilang', 5, '2026-11-03']], array_map(fn ($s) => [$s['employee']->name, $s['days'], $s['since']], $streaks));

        $this->actingAs(User::factory()->create());
        Livewire::test('pages::dashboard')
            ->assertSee('Absent several working days in a row, without leave')
            ->assertSeeText('5 days since 03 Nov')
            ->assertSee('UU 27/2026 Pasal 243');
    }

    public function test_the_sidebar_shows_how_many_requests_wait(): void
    {
        $e = $this->employee();
        app(LeaveService::class)->file(['employee_id' => $e->id, 'leave_type_id' => $this->type('sick')->id,
            'start_date' => '2026-11-09', 'end_date' => '2026-11-09'], User::factory()->create());

        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertSeeText('1 leave request waiting for approval');
        $this->actingAs(User::factory()->viewer()->create())->get(route('dashboard'))->assertOk()->assertDontSee('waiting for approval');
    }
}
