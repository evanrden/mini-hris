<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use App\Services\AttendanceStats;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Batch C2: who is absent, a searchable clock-in picker, previous/next day buttons.
 * Test clock: Tuesday 10 Nov 2026, 12:00 (Mon-Fri working days).
 */
class AttendanceDayToolsTest extends TestCase
{
    use RefreshDatabase;

    private function present(Employee $e, string $date, string $in = '07:55', ?string $out = null): void
    {
        Attendance::create(['employee_id' => $e->id, 'date' => $date, 'clock_in' => "$date $in:00", 'clock_out' => $out ? "$date $out:00" : null]);
    }

    // ----- absent list -----

    public function test_absent_list_matches_the_absent_count(): void
    {
        $here = Employee::factory()->create(['name' => 'Ada Hadir', 'join_date' => '2025-01-06']);
        $away = Employee::factory()->create(['name' => 'Budi Alpa', 'join_date' => '2025-01-06']);
        Employee::factory()->create(['name' => 'Cici Belum Masuk', 'join_date' => '2026-11-16']);   // starts next week
        Employee::factory()->left('2026-11-06')->create(['name' => 'Dodi Keluar']);
        $this->present($here, '2026-11-09');

        $this->actingAs(User::factory()->create());
        $page = Livewire::test('pages::attendance.index')->set('date', '2026-11-09')
            ->assertSee('Absent (1)')
            ->assertSee('Budi Alpa')
            ->assertDontSee('Cici Belum Masuk')
            ->assertDontSee('Dodi Keluar')
            ->assertDontSee('Clock in Budi Alpa');   // a past day: no quick clock in

        $this->assertSame(['Budi Alpa'], $page->instance()->absent->pluck('name')->all());
        $this->assertSame(1, app(AttendanceStats::class)->forDay(CarbonImmutable::parse('2026-11-09'))['absent']);
        $this->assertSame([$away->id], app(AttendanceStats::class)->absentQuery(CarbonImmutable::parse('2026-11-09'))->pluck('id')->all());
    }

    public function test_today_says_not_clocked_in_yet_and_hr_can_clock_someone_in_from_the_list(): void
    {
        $e = Employee::factory()->create(['name' => 'Budi Alpa', 'join_date' => '2025-01-06']);
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::attendance.index')
            ->assertSee('Not clocked in yet (1)')
            ->call('quickClockIn', $e->id)
            ->assertDontSee('Not clocked in yet (1)');

        $this->assertSame('12:00', Attendance::where('employee_id', $e->id)->first()->clock_in->format('H:i'));
    }

    public function test_a_viewer_sees_the_list_but_cannot_clock_anyone_in(): void
    {
        $e = Employee::factory()->create(['name' => 'Budi Alpa', 'join_date' => '2025-01-06']);
        $this->actingAs(User::factory()->viewer()->create());

        Livewire::test('pages::attendance.index')
            ->assertSee('Budi Alpa')->assertDontSee('Clock in Budi Alpa')
            ->call('quickClockIn', $e->id)->assertForbidden();
        $this->assertSame(0, Attendance::count());
    }

    public function test_nobody_is_absent_on_a_day_off(): void
    {
        Employee::factory()->create(['name' => 'Budi Alpa', 'join_date' => '2025-01-06']);
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::attendance.index')->set('date', '2026-11-08')   // Sunday
            ->assertDontSee('Budi Alpa')
            ->assertSee('Weekly day off. Nobody is expected to work.');
        $this->assertNull(app(AttendanceStats::class)->absentQuery(CarbonImmutable::parse('2026-11-08')));
    }

    public function test_long_absent_lists_say_how_many_more(): void
    {
        Employee::factory()->count(63)->create(['join_date' => '2025-01-06']);
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::attendance.index')->set('date', '2026-11-09')
            ->assertSee('Absent (63)')->assertSee('and 3 more');
    }

    // ----- searchable picker -----

    public function test_typing_narrows_the_picker_and_one_match_is_chosen(): void
    {
        $budi = Employee::factory()->create(['name' => 'Budi Santoso', 'employee_number' => 'EMP-0007', 'machine_pin' => '7', 'join_date' => '2025-01-06']);
        Employee::factory()->create(['name' => 'Dewi Lestari', 'join_date' => '2025-01-06']);
        $this->actingAs(User::factory()->create());

        $page = Livewire::test('pages::attendance.index')
            ->set('pickerSearch', 'budi')
            ->assertSet('employee_id', (string) $budi->id);
        $this->assertSame(['Budi Santoso'], $page->instance()->employees->pluck('name')->all());

        $page->set('pickerSearch', 'EMP-0007')->assertSet('employee_id', (string) $budi->id)
            ->call('clockIn')
            ->assertSet('employee_id', '')->assertSet('pickerSearch', '');
        $this->assertTrue(Attendance::where('employee_id', $budi->id)->exists());
    }

    public function test_choice_is_cleared_when_the_person_no_longer_matches(): void
    {
        $budi = Employee::factory()->create(['name' => 'Budi Santoso', 'join_date' => '2025-01-06']);
        Employee::factory()->create(['name' => 'Dewi Lestari', 'join_date' => '2025-01-06']);
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::attendance.index')
            ->set('employee_id', (string) $budi->id)
            ->set('pickerSearch', 'dewi')
            ->assertNotSet('employee_id', (string) $budi->id);
    }

    public function test_picker_shows_who_is_already_in_or_done(): void
    {
        $in = Employee::factory()->create(['name' => 'Ada Masuk', 'join_date' => '2025-01-06']);
        $done = Employee::factory()->create(['name' => 'Budi Pulang', 'join_date' => '2025-01-06']);
        $this->present($in, '2026-11-10', '07:58');
        $this->present($done, '2026-11-10', '07:30', '11:45');
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::attendance.index')
            ->assertSee('Ada Masuk ('.$in->employee_number.') · in 07:58')
            ->assertSee('Budi Pulang ('.$done->employee_number.') · done 11:45');
    }

    public function test_picker_says_when_the_list_is_cut_short(): void
    {
        Employee::factory()->count(52)->create(['join_date' => '2025-01-06']);
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::attendance.index')->assertSee('Showing 50 of 52');
    }

    // ----- day buttons -----

    public function test_the_page_really_shows_the_new_day_after_a_button(): void
    {
        Employee::factory()->create(['name' => 'Budi Alpa', 'join_date' => '2025-01-06']);
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::attendance.index')
            ->assertSee('Not clocked in yet (1)')->assertSee('Clock in Budi Alpa')
            ->call('shiftDay', -1)                       // Monday 9 Nov
            ->assertSee('Monday, 09 November 2026')
            ->assertSee('Absent (1)')->assertDontSee('Not clocked in yet')
            ->assertDontSee('Clock in Budi Alpa')       // the clock-in panel is for today only
            ->assertSee('>Today<', false)
            ->call('goToday')
            ->assertSee('Not clocked in yet (1)');
    }

    public function test_previous_next_and_today_buttons(): void
    {
        $this->actingAs(User::factory()->viewer()->create());

        Livewire::test('pages::attendance.index')
            ->assertDontSee('>Today<', false)
            ->call('shiftDay', -1)->assertSet('date', '2026-11-09')
            ->call('shiftDay', -1)->assertSet('date', '2026-11-08')
            ->call('shiftDay', 1)->assertSet('date', '2026-11-09')
            ->call('goToday')->assertSet('date', '2026-11-10')
            ->call('shiftDay', 1)->assertSet('date', '2026-11-10')     // never into the future
            ->call('shiftDay', 99)->assertSet('date', '2026-11-10')
            ->call('shiftDay', -99)->assertSet('date', '2026-11-09');  // one day at a time
    }
}
