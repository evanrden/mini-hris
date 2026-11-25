<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\User;
use App\Services\AttendanceStats;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Database\Seeders\HolidaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Step 4: the holiday calendar (SKB 3 Menteri national holidays + cuti bersama, company days).
 * The migration loads the official calendar, so every test database has it.
 */
class HolidayCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_official_2026_and_2027_calendars_are_loaded(): void
    {
        $count = fn (int $year, string $type) => Holiday::where('type', $type)->whereBetween('date', ["$year-01-01", "$year-12-31"])->count();

        // Numbers stated in the SKBs themselves.
        $this->assertSame(17, $count(2026, Holiday::NATIONAL));
        $this->assertSame(8, $count(2026, Holiday::CUTI_BERSAMA));
        $this->assertSame(18, $count(2027, Holiday::NATIONAL));
        $this->assertSame(8, $count(2027, Holiday::CUTI_BERSAMA));
        $this->assertSame('Proklamasi Kemerdekaan', Holiday::where('date', '2026-08-17')->value('name'));
    }

    public function test_the_seeder_can_run_again_and_keeps_company_holidays(): void
    {
        Holiday::create(['date' => '2026-11-20', 'name' => 'HUT Perusahaan', 'type' => Holiday::COMPANY]);
        $before = Holiday::count();

        $this->seed(HolidaySeeder::class);

        $this->assertSame($before, Holiday::count());
        $this->assertSame('HUT Perusahaan', Holiday::where('date', '2026-11-20')->value('name'));
    }

    public function test_holidays_and_cuti_bersama_are_not_working_days(): void
    {
        $this->assertFalse(WorkTime::isWorkingDay('2026-08-17'));   // Monday, national holiday
        $this->assertFalse(WorkTime::isWorkingDay('2026-12-24'));   // Thursday, cuti bersama
        $this->assertTrue(WorkTime::isWorkingDay('2026-12-23'));    // a normal Wednesday
        $this->assertSame('National holiday: Proklamasi Kemerdekaan', WorkTime::dayOffReason('2026-08-17'));
        $this->assertSame('Cuti bersama: Kelahiran Yesus Kristus', WorkTime::dayOffReason('2026-12-24'));
        $this->assertSame('Weekly day off', WorkTime::dayOffReason('2026-11-08'));
        $this->assertNull(WorkTime::dayOffReason('2026-11-10'));
    }

    public function test_a_company_that_works_through_cuti_bersama(): void
    {
        config(['hris.cuti_bersama_off' => false]);

        $this->assertTrue(WorkTime::isWorkingDay('2026-12-24'));    // cuti bersama: a working day here
        $this->assertFalse(WorkTime::isWorkingDay('2026-12-25'));   // the national holiday still isn't
    }

    public function test_nobody_is_absent_or_late_on_a_holiday(): void
    {
        $e = Employee::factory()->create(['join_date' => '2025-01-06']);
        Employee::factory()->create(['join_date' => '2025-01-06']);
        // Someone came in at 10:00 on 17 August (e.g. a security guard): overtime, not "late".
        Attendance::create(['employee_id' => $e->id, 'date' => '2026-08-17', 'clock_in' => '2026-08-17 10:00:00']);

        $stats = app(AttendanceStats::class)->forDay(CarbonImmutable::parse('2026-08-17'));
        $this->assertSame(0, $stats['absent']);
        $this->assertSame(0, $stats['late']);
        $this->assertFalse($stats['is_working_day']);
        $this->assertSame(0, Attendance::first()->minutesLate());

        $this->actingAs(User::factory()->create());
        Livewire::test('pages::attendance.index')->set('date', '2026-08-17')
            ->assertSee('National holiday: Proklamasi Kemerdekaan')
            ->assertSee('Absent (day off)')
            ->assertDontSee('On the payroll this working day');   // no absent list
    }

    public function test_hr_can_add_and_remove_a_company_holiday_and_it_counts_at_once(): void
    {
        Employee::factory()->create(['join_date' => '2025-01-06']);
        $this->actingAs(User::factory()->create());

        $page = Livewire::test('pages::holidays.index')
            ->set('newDate', '2026-11-20')->set('newName', 'Hari Jadi PT Contoh')
            ->call('add')->assertHasNoErrors()
            ->assertSee('Hari Jadi PT Contoh');

        $this->assertFalse(WorkTime::isWorkingDay('2026-11-20'));   // the cached calendar was refreshed
        $this->assertSame(0, app(AttendanceStats::class)->forDay(CarbonImmutable::parse('2026-11-20'))['absent']);

        $page->call('remove', Holiday::where('date', '2026-11-20')->value('id'))->assertDontSee('Hari Jadi PT Contoh');
        $this->assertTrue(WorkTime::isWorkingDay('2026-11-20'));
    }

    public function test_company_holiday_validation(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::holidays.index')
            ->set('newDate', '2026-08-17')->set('newName', 'Duplicate')->call('add')->assertHasErrors(['newDate' => 'unique'])
            ->set('newDate', '17/08/2026')->call('add')->assertHasErrors(['newDate'])
            ->set('newDate', '2026-11-20')->set('newName', '=HYPERLINK("x")')->call('add')->assertHasErrors(['newName'])
            ->set('newName', '')->call('add')->assertHasErrors(['newName' => 'required']);
    }

    public function test_the_official_calendar_cannot_be_removed(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::holidays.index')
            ->call('remove', Holiday::where('date', '2026-08-17')->value('id'))
            ->assertNotFound();
        $this->assertTrue(Holiday::where('date', '2026-08-17')->exists());
    }

    public function test_a_viewer_can_see_the_calendar_but_not_change_it(): void
    {
        $this->actingAs(User::factory()->viewer()->create());

        $this->get(route('holidays.index'))->assertOk()
            ->assertSee('Proklamasi Kemerdekaan')
            ->assertDontSee('Add a company holiday');

        Livewire::test('pages::holidays.index')
            ->set('newDate', '2026-11-20')->set('newName', 'Sneaky')->call('add')->assertForbidden();
        $this->assertFalse(Holiday::where('date', '2026-11-20')->exists());
    }

    public function test_year_navigation_and_summary(): void
    {
        $this->actingAs(User::factory()->viewer()->create());

        Livewire::test('pages::holidays.index')
            ->assertSet('year', '2026')
            ->assertSee('17 national holidays, 8 cuti bersama, 0 company holidays')
            ->assertSee('SKB 3 Menteri No. 1497/2025')
            ->call('shiftYear', 1)->assertSet('year', '2027')->assertSee('Isra Mikraj Nabi Muhammad SAW')
            ->call('shiftYear', 1)->assertSet('year', '2028')->assertSee('No official calendar for 2028 yet')
            ->set('year', 99999)->assertSet('year', '2026')
            ->set('year', 'abc')->assertSet('year', '2026');   // a crafted update, not a URL
    }
}
