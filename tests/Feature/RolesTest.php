<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Roles (batch B): admin and HR manage data and see salaries; a viewer can only look.
 * Every check is on the server, so hiding a button is never the only protection.
 */
class RolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 10)->setTime(12, 0));
    }

    private function viewer(): User
    {
        $user = User::factory()->viewer()->create();
        $this->actingAs($user);

        return $user;
    }

    public function test_viewers_see_no_salaries_and_no_edit_buttons(): void
    {
        Employee::factory()->create(['name' => 'Rina Pratiwi', 'base_salary' => 12345000]);
        $this->viewer();

        $this->get(route('employees.index'))
            ->assertOk()
            ->assertSee('Rina Pratiwi')
            ->assertDontSee('12.345.000')
            ->assertDontSee('Base salary')
            ->assertDontSee('Add employee')
            ->assertSee('signed in as a viewer');

        $this->get(route('departments.index'))->assertOk()->assertDontSee('Add department');
        $this->get(route('attendance.index'))->assertOk()->assertDontSee('Clock in</')->assertDontSee('>Import<', false);
    }

    public function test_hr_sees_salaries_and_no_read_only_banner(): void
    {
        Employee::factory()->create(['base_salary' => 12345000]);
        $this->actingAs(User::factory()->create());   // factory default: HR

        $this->get(route('employees.index'))->assertSee('12.345.000')->assertSee('Add employee')->assertDontSee('signed in as a viewer');
    }

    public function test_viewers_cannot_sort_by_salary(): void
    {
        Employee::factory()->create(['employee_number' => 'EMP-0001', 'base_salary' => 9000000]);
        Employee::factory()->create(['employee_number' => 'EMP-0002', 'base_salary' => 3000000]);
        $this->viewer();

        Livewire::test('pages::employees.index')
            ->call('sort', 'base_salary')
            ->assertSet('sortBy', 'employee_number')
            ->set('sortBy', 'base_salary')            // forced from the browser
            ->assertSeeInOrder(['EMP-0001', 'EMP-0002']);   // still in number order, not by pay
    }

    public function test_viewers_cannot_change_employees(): void
    {
        $e = Employee::factory()->create();
        $this->viewer();

        Livewire::test('pages::employees.index')->call('create')->assertForbidden();
        Livewire::test('pages::employees.index')->call('edit', $e->id)->assertForbidden();
        Livewire::test('pages::employees.index')->call('save')->assertForbidden();
        Livewire::test('pages::employees.index')->call('confirmDelete', $e->id)->assertForbidden();
        Livewire::test('pages::employees.index')->call('delete')->assertForbidden();

        $this->assertModelExists($e);
    }

    public function test_viewers_cannot_change_departments(): void
    {
        $d = Department::factory()->create();
        $this->viewer();

        Livewire::test('pages::departments.index')->call('create')->assertForbidden();
        Livewire::test('pages::departments.index')->call('save')->assertForbidden();
        Livewire::test('pages::departments.index')->call('delete', $d->id)->assertForbidden();

        $this->assertModelExists($d);
    }

    public function test_viewers_cannot_clock_people_in_or_import(): void
    {
        $e = Employee::factory()->create(['join_date' => '2025-01-01']);
        $this->viewer();

        Livewire::test('pages::attendance.index')->set('employee_id', (string) $e->id)->call('clockIn')->assertForbidden();
        Livewire::test('pages::attendance.index')->set('employee_id', (string) $e->id)->call('clockOut')->assertForbidden();
        Livewire::test('pages::attendance.index')->call('openImport')->assertForbidden();
        Livewire::test('pages::attendance.index')->call('analyzeImport')->assertForbidden();
        Livewire::test('pages::attendance.index')   // even uploading a file is refused
            ->call('_startUpload', 'file', [['name' => 'a.csv', 'size' => 100, 'type' => 'text/csv']], false)
            ->assertForbidden();

        $this->assertSame(0, Attendance::count());
    }

    public function test_viewers_can_still_export(): void
    {
        $this->viewer();

        $response = $this->get(route('attendance.export', ['from' => '2026-11-09']));

        $response->assertOk();
        @unlink($response->baseResponse->getFile()->getPathname());
    }

    public function test_new_users_default_to_viewer(): void
    {
        $user = User::create(['name' => 'X', 'email' => 'x@example.test', 'password' => 'password']);

        $this->assertSame(Role::Viewer, $user->fresh()->role);
    }

    // ----- php artisan hris:user -----

    public function test_command_creates_a_verified_hr_user(): void
    {
        $this->artisan('hris:user', ['email' => 'Dewi@Company.co.id', '--name' => 'Dewi Lestari', '--role' => 'hr'])
            ->expectsQuestion('Password (at least 8 characters)', 'rahasia-hr-2026')
            ->expectsOutputToContain('Created dewi@company.co.id (HR)')
            ->assertSuccessful();

        $user = User::where('email', 'dewi@company.co.id')->first();
        $this->assertSame(Role::Hr, $user->role);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('rahasia-hr-2026', $user->password));
    }

    public function test_command_changes_the_role_of_an_existing_user(): void
    {
        $user = User::factory()->viewer()->create(['email' => 'boss@company.co.id']);

        $this->artisan('hris:user', ['email' => 'boss@company.co.id', '--role' => 'admin'])->assertSuccessful();

        $this->assertSame(Role::Admin, $user->fresh()->role);
    }

    public function test_command_rejects_a_bad_role_or_short_password(): void
    {
        $this->artisan('hris:user', ['email' => 'a@company.co.id', '--name' => 'A', '--role' => 'boss'])->assertFailed();

        $this->artisan('hris:user', ['email' => 'a@company.co.id', '--name' => 'A', '--role' => 'hr'])
            ->expectsQuestion('Password (at least 8 characters)', 'short')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }
}
