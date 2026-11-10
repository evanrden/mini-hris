<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\AttendanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_guests_cannot_see_attendance(): void
    {
        auth()->logout();
        $this->get(route('attendance.index'))->assertRedirect(route('login'));
    }

    public function test_clock_in_on_time(): void
    {
        $this->travelTo(today()->setTime(7, 55));
        $e = Employee::factory()->create();

        Livewire::test('pages::attendance.index')
            ->set('employee_id', (string) $e->id)
            ->call('clockIn');

        $row = Attendance::first();
        $this->assertSame($e->id, $row->employee_id);
        $this->assertSame('07:55', $row->clock_in->format('H:i'));
        $this->assertFalse($row->isLate());
    }

    public function test_clock_in_after_eight_is_late(): void
    {
        $this->travelTo(today()->setTime(8, 20));
        $e = Employee::factory()->create();

        Livewire::test('pages::attendance.index')
            ->set('employee_id', (string) $e->id)
            ->call('clockIn');

        $row = Attendance::first();
        $this->assertTrue($row->isLate());
        $this->assertSame(20, $row->minutesLate());
    }

    public function test_exactly_eight_is_not_late(): void
    {
        $this->travelTo(today()->setTime(8, 0));
        $e = Employee::factory()->create();

        Livewire::test('pages::attendance.index')->set('employee_id', (string) $e->id)->call('clockIn');

        $this->assertFalse(Attendance::first()->isLate());
    }

    public function test_cannot_clock_in_twice_in_one_day(): void
    {
        $e = Employee::factory()->create();

        Livewire::test('pages::attendance.index')->set('employee_id', (string) $e->id)->call('clockIn');
        Livewire::test('pages::attendance.index')->set('employee_id', (string) $e->id)->call('clockIn');

        $this->assertSame(1, Attendance::count());
    }

    public function test_clock_out_records_hours_worked(): void
    {
        $e = Employee::factory()->create();
        $this->travelTo(today()->setTime(8, 0));
        Livewire::test('pages::attendance.index')->set('employee_id', (string) $e->id)->call('clockIn');

        $this->travelTo(today()->setTime(17, 30));
        Livewire::test('pages::attendance.index')->set('employee_id', (string) $e->id)->call('clockOut');

        $row = Attendance::first();
        $this->assertSame('17:30', $row->clock_out->format('H:i'));
        $this->assertSame(9.5, $row->hoursWorked());
    }

    public function test_cannot_clock_out_without_clocking_in(): void
    {
        $e = Employee::factory()->create();

        Livewire::test('pages::attendance.index')->set('employee_id', (string) $e->id)->call('clockOut');

        $this->assertSame(0, Attendance::count());
    }

    public function test_an_employee_must_be_chosen(): void
    {
        Livewire::test('pages::attendance.index')->call('clockIn')->assertHasErrors('employee_id');
    }

    public function test_page_shows_the_day_and_counts(): void
    {
        $this->travelTo(today()->setTime(10, 0));
        $onTime = Employee::factory()->create(['name' => 'Rina Pratiwi', 'is_active' => true]);
        $late = Employee::factory()->create(['name' => 'Agus Salim', 'is_active' => true]);
        Employee::factory()->create(['is_active' => true]);   // absent

        Attendance::factory()->create(['employee_id' => $onTime->id, 'clock_in' => today()->setTime(7, 45), 'clock_out' => null]);
        Attendance::factory()->create(['employee_id' => $late->id, 'clock_in' => today()->setTime(8, 30), 'clock_out' => null]);

        Livewire::test('pages::attendance.index')
            ->assertSee('Rina Pratiwi')
            ->assertSee('Late 30 min')
            ->assertSet('stats.present', 2)
            ->assertSet('stats.late', 1)
            ->assertSet('stats.absent', 1);
    }

    public function test_seeder_fills_several_days_and_can_run_twice(): void
    {
        Employee::factory()->count(5)->create(['is_active' => true]);

        $this->seed(AttendanceSeeder::class);
        $this->seed(AttendanceSeeder::class);   // must not hit the unique rule

        $days = Attendance::query()->distinct()->count('date');
        $this->assertGreaterThan(10, $days);
        $this->assertSame('Y-m-d', strlen(Attendance::first()->getRawOriginal('date')) === 10 ? 'Y-m-d' : 'other');
    }

    public function test_past_days_are_view_only(): void
    {
        Livewire::test('pages::attendance.index')
            ->set('date', today()->subDays(3)->toDateString())
            ->assertDontSee('Clock in</');
    }
}
