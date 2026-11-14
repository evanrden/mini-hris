<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_see_employees(): void
    {
        $this->get(route('employees.index'))->assertRedirect(route('login'));
    }

    public function test_employee_list_shows_employees(): void
    {
        $this->actingAs(User::factory()->create());
        $e = Employee::factory()->create(['name' => 'Siti Rahmawati']);

        $this->get(route('employees.index'))->assertOk()->assertSee('Siti Rahmawati')->assertSee($e->employee_number);
    }

    public function test_search_filters_the_list(): void
    {
        $this->actingAs(User::factory()->create());
        Employee::factory()->create(['name' => 'Budi Santoso']);
        Employee::factory()->create(['name' => 'Dewi Lestari']);

        Livewire::test('pages::employees.index')
            ->set('search', 'Budi')
            ->assertSee('Budi Santoso')
            ->assertDontSee('Dewi Lestari');
    }

    public function test_department_filter_works(): void
    {
        $this->actingAs(User::factory()->create());
        $hr = Department::factory()->create();
        $it = Department::factory()->create();
        Employee::factory()->create(['name' => 'In HR', 'department_id' => $hr->id]);
        Employee::factory()->create(['name' => 'In IT', 'department_id' => $it->id]);

        Livewire::test('pages::employees.index')
            ->set('department', (string) $hr->id)
            ->assertSee('In HR')
            ->assertDontSee('In IT');
    }

    public function test_an_employee_can_be_added(): void
    {
        $this->actingAs(User::factory()->create());
        $dept = Department::factory()->create();

        Livewire::test('pages::employees.index')
            ->call('create')
            ->assertSet('employee_number', 'EMP-0001')
            ->set('name', 'Andi Wijaya')
            ->set('email', 'andi@mini-hris.test')
            ->set('phone', '081234567890')
            ->set('department_id', (string) $dept->id)
            ->set('position', 'Payroll Officer')
            ->set('employment_status', 'contract')
            ->set('join_date', '2026-01-05')
            ->set('contract_end_date', '2027-01-04')
            ->set('base_salary', '7500000')
            ->set('ptkp_status', 'K/1')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('employees', [
            'employee_number' => 'EMP-0001',
            'name' => 'Andi Wijaya',
            'base_salary' => 7500000,
            'ptkp_status' => 'K/1',
        ]);
    }

    public function test_validation_rejects_bad_input(): void
    {
        $this->actingAs(User::factory()->create());
        Employee::factory()->create(['email' => 'taken@mini-hris.test']);

        Livewire::test('pages::employees.index')
            ->call('create')
            ->set('name', '')
            ->set('email', 'taken@mini-hris.test')
            ->set('phone', '12345')
            ->set('base_salary', '-5')
            ->set('join_date', now()->addYears(2)->toDateString())   // new hires may start up to a year ahead, not more
            ->call('save')
            ->assertHasErrors(['name', 'email', 'phone', 'department_id', 'base_salary', 'join_date']);
    }

    public function test_an_employee_can_be_edited_and_deleted(): void
    {
        $this->actingAs(User::factory()->create());
        $e = Employee::factory()->create(['position' => 'Staff']);

        Livewire::test('pages::employees.index')
            ->call('edit', $e->id)
            ->assertSet('name', $e->name)
            ->set('position', 'Supervisor')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Supervisor', $e->fresh()->position);

        Livewire::test('pages::employees.index')
            ->call('confirmDelete', $e->id)
            ->call('delete');

        $this->assertModelMissing($e);
    }

    public function test_a_department_with_employees_cannot_be_deleted(): void
    {
        $this->actingAs(User::factory()->create());
        $dept = Department::factory()->create();
        Employee::factory()->create(['department_id' => $dept->id]);
        $empty = Department::factory()->create();

        Livewire::test('pages::departments.index')
            ->call('delete', $dept->id)
            ->call('delete', $empty->id);

        $this->assertModelExists($dept);
        $this->assertModelMissing($empty);
    }

    public function test_a_department_can_be_added(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::departments.index')
            ->call('create')
            ->set('code', 'mkt')
            ->set('name', 'Marketing')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('departments', ['code' => 'MKT', 'name' => 'Marketing']);
    }
}
