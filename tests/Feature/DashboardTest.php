<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_dashboard_shows_todays_numbers_and_headcount(): void
    {
        $this->actingAs(User::factory()->create());
        $this->travelTo(today()->setTime(10, 0));

        $dept = Department::factory()->create(['name' => 'Plantation Operations']);
        $late = Employee::factory()->create(['department_id' => $dept->id, 'name' => 'Agus Late']);
        Employee::factory()->create(['department_id' => $dept->id]);
        Attendance::factory()->create(['employee_id' => $late->id, 'date' => today()->toDateString(), 'clock_in' => today()->setTime(8, 20)]);

        Livewire::test('pages::dashboard')
            ->assertSet('today.employed', 2)
            ->assertSet('today.present', 1)
            ->assertSet('today.late', 1)
            ->assertSet('today.absent', 1)
            ->assertSee('Plantation Operations')
            ->assertSee('Agus Late');
    }
}
