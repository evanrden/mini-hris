<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Services\AttendanceClock;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Small fixes after the PostgreSQL switch: the low findings of the end-to-end check (L1, L4,
 * L5, L7, L9, L10, L11, L12) and the two text slips seen in the browser.
 *
 * The clock is fixed at Tuesday 2026-11-10 12:00 unless a test moves it.
 */
class SmallFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function employee(array $attributes = []): Employee
    {
        return Employee::factory()->create($attributes + ['employee_number' => 'EMP-0001', 'join_date' => '2025-01-01']);
    }

    // ----- text slips -----

    public function test_counts_use_singular_and_plural(): void
    {
        $this->employee();
        $this->get(route('employees.index'))->assertSee('1 current employee found');

        Employee::factory()->create(['employee_number' => 'EMP-0002']);
        $this->get(route('employees.index'))->assertSee('2 current employees found');
    }

    public function test_import_result_says_row_for_one_row(): void
    {
        $this->employee();
        $csv = "Employee number,Date,Clock in\nEMP-0001,2026-11-09,07:45\nEMP-9999,2026-11-09,07:50\n";

        Livewire::test('pages::attendance.index')
            ->call('openImport')
            ->set('file', UploadedFile::fake()->createWithContent('a.csv', $csv))
            ->call('analyzeImport')
            ->call('confirmImport')
            ->assertSee('1 row with errors skipped');
    }

    // ----- L4: the department delete message -----

    public function test_department_delete_explains_current_and_former_staff(): void
    {
        $dept = Department::factory()->create(['name' => 'Finance']);
        $e = $this->employee(['department_id' => $dept->id]);

        Livewire::test('pages::departments.index')->call('delete', $dept->id)
            ->assertDispatched('toast-show', fn ($name, $params) => str_contains($params['slots']['text'], 'still has 1 current employee.'));

        $e->update(['end_date' => '2026-10-31']);
        Livewire::test('pages::departments.index')->call('delete', $dept->id)
            ->assertDispatched('toast-show', fn ($name, $params) => str_contains($params['slots']['text'], 'still has 1 former employee on record'));

        $this->assertModelExists($dept);
    }

    // ----- L5: an early clock out can be corrected by clocking out again -----

    public function test_clocking_out_again_later_replaces_the_early_clock_out(): void
    {
        $e = $this->employee();
        $clock = app(AttendanceClock::class);
        $this->travelTo(now()->setTime(8, 0));
        $clock->clockIn($e);

        $this->travelTo(now()->setTime(8, 20));   // pressed by mistake
        $clock->clockOut($e);

        $this->travelTo(now()->setTime(17, 0));
        [$status, $day, $previous] = $clock->clockOut($e);

        $this->assertSame('ok', $status);
        $this->assertSame('08:20', $previous);
        $this->assertSame('17:00', $day->clock_out->format('H:i'));
        $this->assertSame(3, $day->punches()->count(), 'the early clock out stays as raw history');
    }

    public function test_the_page_says_the_clock_out_was_changed(): void
    {
        $e = $this->employee();
        $this->travelTo(now()->setTime(8, 0));
        app(AttendanceClock::class)->clockIn($e);
        $this->travelTo(now()->setTime(8, 20));
        app(AttendanceClock::class)->clockOut($e);

        $this->travelTo(now()->setTime(17, 0));
        Livewire::test('pages::attendance.index')
            ->set('employee_id', (string) $e->id)
            ->call('clockOut')
            ->assertDispatched('toast-show', fn ($name, $params) => str_contains($params['slots']['text'], 'changed from 08:20 to 17:00'));
    }

    // ----- L7, L9: demo data -----

    public function test_demo_data_follows_the_working_days_and_can_be_seeded_twice(): void
    {
        config(['hris.work_days' => '1-6']);
        DB::table('users')->delete();

        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class])->assertSuccessful();
        $saturdays = Attendance::all()->filter(fn (Attendance $a) => $a->date->isSaturday())->count();
        $this->assertGreaterThan(0, $saturdays, 'a 6-day company has attendance on Saturdays');
        $this->assertSame(0, Attendance::all()->filter(fn (Attendance $a) => $a->date->isSunday())->count());

        $employees = Employee::count();
        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class])
            ->expectsOutputToContain('already there')
            ->assertSuccessful();
        $this->assertSame($employees, Employee::count());
    }

    // ----- L10, L11, L12 -----

    public function test_settings_with_a_trailing_slash_goes_to_the_profile(): void
    {
        $location = $this->get('/settings/')->assertRedirect()->headers->get('Location');

        $this->assertStringEndsWith('/settings/profile', $location);
        $this->assertStringNotContainsString('settings/settings', $location);
    }

    public function test_filter_dropdowns_have_a_name_for_screen_readers(): void
    {
        $this->get(route('employees.index'))
            ->assertSee('aria-label="Filter by department"', false)
            ->assertSee('aria-label="Filter by employment status"', false);
    }

    public function test_export_errors_are_in_plain_words(): void
    {
        $this->get(route('attendance.export', ['from' => '2026-11-09', 'to' => '2026-11-01']))
            ->assertSessionHas('export_error', 'The end date must be on or after the start date.');

        $this->get(route('attendance.export', ['from' => '2026-12-01']))
            ->assertSessionHas('export_error', "The start date can't be in the future.");
    }

    // ----- L1: employee dates -----

    public function test_employee_dates_are_stored_as_plain_dates(): void
    {
        $e = $this->employee(['end_date' => '2026-12-31']);

        $row = DB::table('employees')->where('id', $e->id)->first(['join_date', 'end_date']);
        $this->assertSame(['2025-01-01', '2026-12-31'], [substr((string) $row->join_date, 0, 19), substr((string) $row->end_date, 0, 19)]);
        $this->assertSame('2025-01-01', $e->fresh()->join_date->toDateString());

        $e->update(['end_date' => null]);
        $this->assertNull($e->fresh()->end_date);
    }
}
