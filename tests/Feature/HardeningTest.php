<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/** Tests for the fixes from the code review after step 3 (docs/research/04-code-review-steps-1-3.md). */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    // ----- accounts -----

    public function test_public_registration_is_closed(): void
    {
        auth()->logout();
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'X', 'email' => 'x@x.test', 'password' => 'password', 'password_confirmation' => 'password'])->assertNotFound();
        $this->get(route('login'))->assertOk()->assertSee('Ask your HR administrator');
    }

    // ----- Livewire tampering -----

    public function test_editing_id_cannot_be_set_from_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $victim = Employee::factory()->create();

        Livewire::test('pages::employees.index')->call('create')->set('editingId', $victim->id);
    }

    public function test_department_editing_id_is_locked_too(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test('pages::departments.index')->set('editingId', Department::factory()->create()->id);
    }

    public function test_junk_sort_values_are_ignored(): void
    {
        Employee::factory()->count(3)->create();

        Livewire::test('pages::employees.index')
            ->set('sortBy', 'phone')
            ->set('sortDirection', 'asc, id')
            ->assertOk()
            ->call('sort', 'ptkp_status')
            ->assertSet('sortBy', 'phone')   // unknown column: sort() ignored it
            ->assertOk();
    }

    // ----- employee input -----

    public function test_input_is_cleaned_before_saving(): void
    {
        $dept = Department::factory()->create();

        Livewire::test('pages::employees.index')
            ->call('create')
            ->set('employee_number', ' emp-0777 ')
            ->set('name', '  Andi Wijaya ')
            ->set('email', ' Andi@Mini-HRIS.Test ')
            ->set('phone', '+62 812-3456-7890')
            ->set('department_id', (string) $dept->id)
            ->set('position', 'Staff')
            ->set('join_date', '2026-01-05')
            ->set('base_salary', '7000000')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('employees', [
            'employee_number' => 'EMP-0777',
            'name' => 'Andi Wijaya',
            'email' => 'andi@mini-hris.test',
            'phone' => '081234567890',
        ]);
    }

    public function test_empty_phone_is_stored_as_null(): void
    {
        $e = Employee::factory()->create(['phone' => '0811111111']);

        Livewire::test('pages::employees.index')->call('edit', $e->id)->set('phone', '')->call('save')->assertHasNoErrors();

        $this->assertNull($e->fresh()->phone);
    }

    public function test_email_duplicates_are_caught_regardless_of_case(): void
    {
        Employee::factory()->create(['email' => 'budi@mini-hris.test']);

        Livewire::test('pages::employees.index')
            ->call('create')
            ->set('email', 'BUDI@mini-hris.test')
            ->call('save')
            ->assertHasErrors(['email' => 'unique']);
    }

    public function test_names_that_look_like_formulas_are_rejected(): void
    {
        Livewire::test('pages::employees.index')
            ->call('create')
            ->set('name', '=HYPERLINK("http://evil.test")')
            ->set('position', '+cmd')
            ->call('save')
            ->assertHasErrors(['name', 'position']);

        Livewire::test('pages::departments.index')
            ->call('create')->set('code', 'X')->set('name', '@SUM(A1)')->call('save')
            ->assertHasErrors('name');
    }

    public function test_next_number_counts_numerically_past_9999(): void
    {
        Employee::factory()->create(['employee_number' => 'EMP-9999']);
        Employee::factory()->create(['employee_number' => 'EMP-10000']);

        $this->assertSame('EMP-10001', Employee::nextNumber());
    }

    public function test_search_treats_percent_and_underscore_literally(): void
    {
        Employee::factory()->create(['name' => 'Budi Santoso']);
        Employee::factory()->create(['name' => '100% Real']);

        $this->assertSame(['100% Real'], Employee::search('%')->pluck('name')->all());
        $this->assertSame(0, Employee::search('_udi')->count());
    }

    // ----- deleting keeps history -----

    public function test_an_employee_with_attendance_is_deactivated_not_deleted(): void
    {
        $e = Employee::factory()->create();
        Attendance::factory()->create(['employee_id' => $e->id]);

        Livewire::test('pages::employees.index')
            ->call('confirmDelete', $e->id)
            ->assertSee('Deactivate')
            ->call('delete');

        $e->refresh();
        $this->assertSame(today()->toDateString(), $e->end_date->toDateString(), 'today becomes the last working day');
        $this->assertTrue($e->isCurrent(), 'still employed until the end of today');
        $this->assertSame(1, $e->attendances()->count(), 'history must be kept');

        $this->travel(1)->days();
        $this->assertFalse($e->fresh()->isCurrent());
    }

    public function test_an_employee_without_history_can_still_be_deleted(): void
    {
        $e = Employee::factory()->create();

        Livewire::test('pages::employees.index')->call('confirmDelete', $e->id)->call('delete');

        $this->assertModelMissing($e);
    }

    public function test_a_past_last_working_day_makes_the_employee_a_former_employee(): void
    {
        $e = Employee::factory()->create(['join_date' => '2024-01-01']);

        Livewire::test('pages::employees.index')
            ->call('edit', $e->id)
            ->set('end_date', today()->subDays(3)->toDateString())
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse($e->fresh()->isCurrent());
        $this->assertSame(0, Employee::employedOn(today())->count());
    }

    public function test_last_working_day_cannot_be_before_join_date(): void
    {
        $e = Employee::factory()->create(['join_date' => '2025-06-01']);

        Livewire::test('pages::employees.index')->call('edit', $e->id)->set('end_date', '2025-01-01')->call('save')
            ->assertHasErrors('end_date');
    }

    public function test_former_employees_are_hidden_unless_asked_for(): void
    {
        Employee::factory()->create(['name' => 'Still Here']);
        Employee::factory()->left()->create(['name' => 'Already Left']);

        Livewire::test('pages::employees.index')
            ->assertSee('Still Here')->assertDontSee('Already Left')
            ->set('showFormer', true)
            ->assertSee('Already Left');
    }

    public function test_deleting_the_last_row_on_a_page_goes_back_a_page(): void
    {
        Employee::factory()->count(11)->sequence(fn ($s) => ['employee_number' => sprintf('EMP-%04d', $s->index + 1)])->create();
        $last = Employee::where('employee_number', 'EMP-0011')->first();

        Livewire::test('pages::employees.index')
            ->call('gotoPage', 2)
            ->call('confirmDelete', $last->id)
            ->call('delete')
            ->assertSee('EMP-0001');   // back on page 1, not an empty page 2
    }

    // ----- attendance -----

    public function test_late_tolerance(): void
    {
        config(['hris.late_tolerance_minutes' => 10]);
        $e = Employee::factory()->create();

        $onTime = Attendance::factory()->make(['employee_id' => $e->id, 'clock_in' => today()->setTime(8, 10)]);
        $late = Attendance::factory()->make(['employee_id' => $e->id, 'clock_in' => today()->setTime(8, 11)]);

        $this->assertFalse($onTime->isLate());
        $this->assertTrue($late->isLate());
        $this->assertSame(11, $late->minutesLate(), 'late minutes count from 08:00, not from the tolerance');
    }

    public function test_seconds_do_not_make_someone_late(): void
    {
        $a = Attendance::factory()->make(['clock_in' => today()->setTime(8, 0, 30)]);

        $this->assertFalse($a->isLate());
        $this->assertSame(0, $a->minutesLate());
    }

    public function test_bad_or_future_date_in_the_url_falls_back_to_today(): void
    {
        $this->get(route('attendance.index', ['date' => 'foo']))->assertOk();
        $this->get(route('attendance.index', ['date' => '2099-01-01']))->assertOk();

        Livewire::withQueryParams(['date' => 'foo'])->test('pages::attendance.index')->assertSet('date', today()->toDateString());
        Livewire::withQueryParams(['date' => '2099-01-01'])->test('pages::attendance.index')->assertSet('date', today()->toDateString());
        Livewire::test('pages::attendance.index')->set('date', '2026-02-31')->assertSet('date', today()->toDateString());
    }

    public function test_people_who_are_not_employed_today_cannot_clock_in(): void
    {
        $former = Employee::factory()->left()->create();
        $notYet = Employee::factory()->create(['join_date' => today()->addWeek()]);
        $left = Employee::factory()->create(['join_date' => '2024-01-01', 'end_date' => today()->subDay()]);

        foreach ([$former, $notYet, $left] as $e) {
            Livewire::test('pages::attendance.index')->set('employee_id', (string) $e->id)->call('clockIn')->assertHasErrors('employee_id');
        }

        $this->assertSame(0, Attendance::count());
    }

    public function test_absent_count_skips_people_not_employed_that_day(): void
    {
        $this->travelTo(today()->setTime(10, 0));
        $day = today()->subDays(7)->toDateString();

        Employee::factory()->create(['join_date' => '2024-01-01']);                             // employed, absent
        Employee::factory()->create(['join_date' => today()->subDay()]);                        // joined after that day
        Employee::factory()->left(today()->subDays(10)->toDateString())->create();              // left before that day
        Employee::factory()->create(['join_date' => '2024-01-01', 'end_date' => today()->subDays(3)]);   // left later: still absent that day

        Livewire::test('pages::attendance.index')->set('date', $day)->assertSet('stats.absent', 2);
    }

    public function test_a_clock_in_that_already_exists_does_not_crash(): void
    {
        // Simulates the race: another tab saved a clock-in a moment earlier.
        $e = Employee::factory()->create();
        Attendance::factory()->create(['employee_id' => $e->id, 'date' => today()->toDateString(), 'clock_in' => today()->setTime(7, 30)]);

        Livewire::test('pages::attendance.index')->set('employee_id', (string) $e->id)->call('clockIn')->assertOk();

        $this->assertSame(1, Attendance::count());
        $this->assertSame('07:30', Attendance::first()->clock_in->format('H:i'));
    }

    public function test_clocking_out_again_later_moves_the_clock_out(): void
    {
        $e = Employee::factory()->create();
        Attendance::factory()->create(['employee_id' => $e->id, 'date' => today()->toDateString(), 'clock_in' => today()->setTime(7, 30), 'clock_out' => null]);

        $this->travelTo(today()->setTime(17, 0));
        Livewire::test('pages::attendance.index')->set('employee_id', (string) $e->id)->call('clockOut');
        $this->travelTo(today()->setTime(18, 0));
        Livewire::test('pages::attendance.index')->set('employee_id', (string) $e->id)->call('clockOut');

        // The last clock out counts (like the fingerprint machine), so a mistake can be fixed.
        $this->assertSame('18:00', Attendance::first()->clock_out->format('H:i'));
    }

    // ----- departments -----

    public function test_department_code_must_be_unique_when_editing(): void
    {
        Department::factory()->create(['code' => 'HR']);
        $it = Department::factory()->create(['code' => 'IT']);

        Livewire::test('pages::departments.index')->call('edit', $it->id)->set('code', 'hr')->call('save')
            ->assertHasErrors(['code' => 'unique']);
    }

    public function test_department_list_has_an_empty_state(): void
    {
        Livewire::test('pages::departments.index')->assertSee('No departments yet');
    }
}
