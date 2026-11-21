<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Services\MonthlyRecap;
use App\Services\OvertimeService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/**
 * The overtime page, the month report and its Excel export, and overtime in the attendance
 * page, the monthly recap and the dashboard. Test clock: Tuesday 10 Nov 2026.
 */
class OvertimePageTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    /** Basic 12,000,000 + fixed 1,000,000: 2.5 weekday hours pay Rp 338,150 (docs/research/15). */
    private function employee(array $attributes = []): Employee
    {
        return Employee::factory()->create(['join_date' => '2024-01-02', 'employment_status' => 'permanent', 'name' => 'Rudi Lembur',
            'employee_number' => 'EMP-0101', 'base_salary' => 12_000_000, 'fixed_allowance' => 1_000_000, ...$attributes]);
    }

    private function approved(Employee $e, string $date = '2026-11-09', string $start = '17:00', string $end = '19:30'): OvertimeRequest
    {
        $user = User::factory()->create(['name' => 'Bu HR']);
        $request = app(OvertimeService::class)->file(['employee_id' => $e->id, 'date' => $date, 'start_time' => $start, 'end_time' => $end,
            'break_minutes' => 0, 'reason' => 'Month-end stock count', 'consent' => true], $user);
        app(OvertimeService::class)->approve($request, $user, 'Needed for the audit');

        return $request->fresh();
    }

    private function clocked(Employee $e, string $date = '2026-11-09', string $in = '07:55', string $out = '19:40'): void
    {
        Attendance::create(['employee_id' => $e->id, 'date' => $date, 'clock_in' => "{$date} {$in}:00", 'clock_out' => "{$date} {$out}:00"]);
    }

    /** @return list<list<mixed>> */
    private function readXlsx(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        return $rows;
    }

    public function test_hr_files_overtime_with_a_live_preview(): void
    {
        $e = $this->employee();
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::overtime.index')
            ->call('openNew')->assertSet('date', '2026-11-10')->assertSet('start', '17:00')
            ->set('pickerSearch', 'EMP-0101')->assertSet('employee_id', (string) $e->id)
            ->set('date', '2026-11-09')->set('start', '17:00')->set('end', '19:30')
            ->assertSee('Working day')->assertSee('1 h × 1.5 + 1.5 h × 2 = 4.5 rate hours')->assertSee('about Rp 338.150')
            ->set('reason', 'Month-end stock count')->set('consent', true)
            ->call('save')->assertHasNoErrors();

        $request = OvertimeRequest::sole();
        $this->assertSame([OvertimeRequest::PENDING, 150, '17:00', '19:30'], [$request->status, $request->planned_minutes, $request->start_time, $request->end_time]);
        $this->assertNotNull($request->consent_at);
    }

    public function test_the_preview_shows_problems_and_warnings(): void
    {
        $e = $this->employee();
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::overtime.index')->call('openNew')->set('employee_id', (string) $e->id)
            ->set('date', '2026-11-09')->set('start', '16:00')->set('end', '18:00')
            ->assertSee('On a working day, overtime is before 08:00 or after 17:00 (office hours).')
            ->set('start', '17:00')->set('end', '21:00')
            ->assertSee('provide food and drink of at least 1,400 kcal')
            ->set('date', '2026-11-14')->set('start', '08:00')->set('end', '18:00')
            ->assertSee('Weekly day off')->assertSee('8 h × 2 + 1 h × 3 + 1 h × 4 = 23 rate hours')
            ->call('save')->assertHasErrors('reason');   // the reason is required
    }

    public function test_interns_are_not_offered(): void
    {
        $this->employee();
        $this->employee(['employment_status' => 'intern', 'name' => 'Intan Magang', 'employee_number' => 'EMP-0102', 'contract_end_date' => '2027-01-31']);
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::overtime.index')->call('openNew')
            ->assertSee('Rudi Lembur (EMP-0101)')->assertDontSee('Intan Magang (EMP-0102)');
    }

    public function test_agreement_then_approval_from_the_list(): void
    {
        $e = $this->employee();
        $request = app(OvertimeService::class)->file(['employee_id' => $e->id, 'date' => '2026-11-09', 'start_time' => '17:00',
            'end_time' => '19:00', 'reason' => 'Audit', 'consent' => false], User::factory()->create());
        $this->actingAs(User::factory()->create());

        $page = Livewire::test('pages::overtime.index')->assertSee('Employee\'s agreement not recorded', false)->assertSee('They agreed')
            ->call('approve', $request->id);
        $this->assertSame(OvertimeRequest::PENDING, $request->fresh()->status);   // refused without consent

        $page->call('recordConsent', $request->id)->call('approve', $request->id);
        $this->assertSame(OvertimeRequest::APPROVED, $request->fresh()->status);
    }

    public function test_reject_and_cancel_from_the_list(): void
    {
        $e = $this->employee();
        $waiting = app(OvertimeService::class)->file(['employee_id' => $e->id, 'date' => '2026-11-10', 'start_time' => '17:00',
            'end_time' => '19:00', 'reason' => 'Audit', 'consent' => true], User::factory()->create());
        $approved = $this->approved($e);
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::overtime.index')
            ->call('openReject', $waiting->id)->set('decisionNote', 'Done already')->call('reject')->assertHasNoErrors()
            ->set('status', 'all')->call('cancel', $approved->id);

        $this->assertSame([OvertimeRequest::REJECTED, OvertimeRequest::CANCELLED], [$waiting->fresh()->status, $approved->fresh()->status]);
    }

    public function test_paid_hours_and_pay_in_the_list(): void
    {
        $e = $this->employee();
        $this->approved($e);
        $this->clocked($e);   // out at 19:40, approved until 19:30
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::overtime.index')->set('status', 'approved')
            ->assertSee('2.5 h')->assertSee('Rp 338.150')->assertSee('Approved by Bu HR')->assertSee('Needed for the audit');
    }

    public function test_viewers_see_hours_but_never_money_or_notes(): void
    {
        $e = $this->employee();
        $request = $this->approved($e);
        $this->clocked($e);
        $this->actingAs(User::factory()->viewer()->create());

        Livewire::test('pages::overtime.index')->set('status', 'approved')
            ->assertSee('Rudi Lembur')->assertSee('2.5 h')
            ->assertDontSee('Rp ')->assertDontSee('Needed for the audit')->assertDontSee('New overtime')
            ->set('tab', 'report')->assertSee('Paid hours')->assertDontSee('Overtime pay')->assertDontSee('Rp ');

        Livewire::test('pages::overtime.index')->call('cancel', $request->id)->assertForbidden();
        Livewire::test('pages::overtime.index')->call('openNew')->assertForbidden();
        $this->get(route('overtime.export', ['month' => '2026-11']))->assertForbidden();
        $this->assertSame(OvertimeRequest::APPROVED, $request->fresh()->status);
    }

    public function test_the_month_report_and_its_excel_export(): void
    {
        $e = $this->employee();
        $this->approved($e);
        $this->clocked($e);
        $this->approved($e, '2026-11-07', '08:00', '18:30');   // a Saturday, 10.5 h planned
        $this->clocked($e, '2026-11-07', '08:00', '18:00');     // 10 h clocked: 23 rate hours
        app(OvertimeService::class)->file(['employee_id' => $e->id, 'date' => '2026-11-10', 'start_time' => '17:00',
            'end_time' => '18:00', 'reason' => 'Not approved yet', 'consent' => true], User::factory()->create());   // not in the report
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::overtime.index')->set('tab', 'report')->set('month', '2026-11')
            ->assertSee('12.5 h')->assertSee('27.5')->assertSee('Rp 2.066.474');   // 338,150 + 1,728,324

        $response = $this->get(route('overtime.export', ['month' => '2026-11']));
        $response->assertOk()->assertDownload('overtime-2026-11.xlsx');
        $this->tempFiles[] = $path = $response->getFile()->getPathname();
        $rows = $this->readXlsx($path);

        $this->assertSame('Overtime November 2026 (approved)', $rows[0][0]);
        $saturday = collect($rows)->first(fn ($r) => ($r[3] ?? null) === '2026-11-07');
        $this->assertSame(['Weekly day off', 10.5, 10, 10, '8 h x 2 + 1 h x 3 + 1 h x 4', 23, 1_728_324], [$saturday[4], $saturday[6], $saturday[7], $saturday[8], $saturday[9], $saturday[10], $saturday[12]]);
        $total = collect($rows)->first(fn ($r) => ($r[0] ?? null) === 'Total');
        $this->assertSame([2, 12.5, 27.5, 2_066_474], [$total[2], $total[3], $total[4], $total[5]]);

        $this->get(route('overtime.export', ['month' => 'nope']))->assertRedirect()->assertSessionHas('export_error');
    }

    public function test_overtime_shows_in_attendance_recap_and_dashboard(): void
    {
        $e = $this->employee();
        $this->approved($e);
        $this->clocked($e);
        app(OvertimeService::class)->file(['employee_id' => $e->id, 'date' => '2026-11-10', 'start_time' => '17:00',
            'end_time' => '18:00', 'reason' => 'Audit', 'consent' => true], User::factory()->create());
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::attendance.index')->set('date', '2026-11-09')->assertSee('Overtime 2.5 h');

        $row = collect(app(MonthlyRecap::class)->forMonth(CarbonImmutable::parse('2026-11-01'))['rows'])->firstWhere('employee.id', $e->id);
        $this->assertSame(2.5, $row['overtime']);
        Livewire::test('pages::attendance.recap')->set('month', '2026-11')->assertSee('Overtime (h)');

        $response = $this->get(route('attendance.recap.export', ['month' => '2026-11']));
        $this->tempFiles[] = $path = $response->getFile()->getPathname();
        $rows = $this->readXlsx($path);
        $col = array_search('Overtime (h)', $rows[1], true);
        $this->assertNotFalse($col);
        $this->assertSame(2.5, collect($rows)->first(fn ($r) => ($r[1] ?? null) === 'Rudi Lembur')[$col]);

        Livewire::test('pages::dashboard')->assertSee('overtime request waiting for approval');
        $this->get(route('overtime.index'))->assertOk()->assertSee('Overtime');
    }
}
