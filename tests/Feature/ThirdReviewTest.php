<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\User;
use App\Services\AttendanceClock;
use App\Services\AttendanceSpreadsheet;
use App\Support\WorkTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Fixes from the third review (after batch B): findings F1-F15 of the code review and the
 * two issues found in the browser test.
 *
 * The clock is fixed at Tuesday 2026-11-10 12:00 unless a test moves it.
 */
class ThirdReviewTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->travelTo(now()->setDate(2026, 11, 10)->setTime(12, 0));
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function sheet(): AttendanceSpreadsheet
    {
        return app(AttendanceSpreadsheet::class);
    }

    private function clock(): AttendanceClock
    {
        return app(AttendanceClock::class);
    }

    private function file(string $content, string $ext = 'txt'): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('hris-r3-', true).'.'.$ext;
        file_put_contents($path, $content);

        return $this->tempFiles[] = $path;
    }

    private function employee(string $number = 'EMP-0001', ?string $pin = '1'): Employee
    {
        return Employee::factory()->create(['employee_number' => $number, 'machine_pin' => $pin, 'join_date' => '2025-01-01']);
    }

    private function dayRow(string $line): string
    {
        return $this->file("Employee number,Date,Clock in,Clock out\n{$line}\n", 'csv');
    }

    /** @param list<string> $times "Y-m-d H:i:s" */
    private function attlog(string $pin, array $times): string
    {
        return $this->file(implode('', array_map(fn ($t) => "{$pin}\t{$t}\t0\t1\t0\t0\t0\n", $times)));
    }

    /** @return array{0: ?string, 1: ?string} clock in and out as H:i */
    private function times(Employee $e, string $date): array
    {
        $day = Attendance::where('employee_id', $e->id)->where('date', $date)->firstOrFail();

        return [$day->clock_in?->format('H:i'), $day->clock_out?->format('H:i')];
    }

    // ----- F1: HR's typed correction stays -----

    public function test_a_typed_correction_survives_a_later_clock_out_in_the_app(): void
    {
        $e = $this->employee();
        $this->travelTo(now()->setTime(7, 50));
        $this->clock()->clockIn($e);

        $this->travelTo(now()->setTime(10, 0));
        $this->sheet()->import($this->dayRow('EMP-0001,2026-11-10,07:30,'));
        $this->assertSame(['07:30', null], $this->times($e, '2026-11-10'));

        $this->travelTo(now()->setTime(17, 0));
        [$status] = $this->clock()->clockOut($e);

        $this->assertSame('ok', $status);
        $this->assertSame(['07:30', '17:00'], $this->times($e, '2026-11-10'), 'the corrected 07:30 must stay');
    }

    public function test_a_typed_correction_survives_a_later_machine_upload(): void
    {
        $e = $this->employee();
        $this->sheet()->import($this->dayRow('EMP-0001,2026-11-09,07:30,17:00'));

        $this->sheet()->import($this->attlog('1', ['2026-11-09 07:10:00', '2026-11-09 18:00:00']));

        $this->assertSame(['07:30', '17:00'], $this->times($e, '2026-11-09'));
        $this->assertSame(4, AttendancePunch::where('employee_id', $e->id)->count(), 'the machine scans are still kept as raw data');
    }

    public function test_a_new_correction_replaces_the_earlier_one(): void
    {
        $e = $this->employee();
        $this->sheet()->import($this->dayRow('EMP-0001,2026-11-09,07:30,17:00'));
        $this->sheet()->import($this->dayRow('EMP-0001,2026-11-09,08:15,16:45'));

        $this->assertSame(['08:15', '16:45'], $this->times($e, '2026-11-09'));
        $this->assertSame(2, AttendancePunch::where('employee_id', $e->id)->where('source', 'manual')->count());
    }

    public function test_an_old_day_without_scans_keeps_its_clock_in_at_clock_out(): void
    {
        $e = $this->employee();
        // A day saved before scans were kept: a clock in, but no punch for it.
        Attendance::create(['employee_id' => $e->id, 'date' => '2026-11-10', 'clock_in' => '2026-11-10 07:40:00']);

        $this->travelTo(now()->setTime(17, 0));
        $this->clock()->clockOut($e);

        $this->assertSame(['07:40', '17:00'], $this->times($e, '2026-11-10'));
    }

    // ----- F5 + F7: "keep existing" really keeps -----

    public function test_keep_existing_does_not_touch_the_kept_row(): void
    {
        $e = $this->employee();
        $this->travelTo(now()->setTime(7, 50));
        $this->clock()->clockIn($e);
        $before = Attendance::firstOrFail()->updated_at->toDateTimeString();

        $this->travelTo(now()->setTime(10, 0));
        $result = $this->sheet()->import($this->attlog('1', ['2026-11-10 07:20:00']), skipExisting: true);

        $this->assertSame(1, $result['skipped']);
        $this->assertSame(['07:50', null], $this->times($e, '2026-11-10'));
        $this->assertSame($before, Attendance::firstOrFail()->updated_at->toDateTimeString(), 'a kept row is not touched at all');
        $this->assertSame(2, AttendancePunch::count(), 'the machine scan is still saved as raw data');
    }

    public function test_keep_existing_ignores_a_typed_row_completely(): void
    {
        $e = $this->employee();
        $this->sheet()->import($this->attlog('1', ['2026-11-09 07:45:00', '2026-11-09 17:00:00']));

        $this->sheet()->import($this->dayRow('EMP-0001,2026-11-09,07:00,18:00'), skipExisting: true);

        $this->assertSame(['07:45', '17:00'], $this->times($e, '2026-11-09'));
        $this->assertSame(0, AttendancePunch::where('source', 'manual')->count());
    }

    // ----- F6: a clock out in the same second as a machine scan -----

    public function test_a_clock_out_in_the_same_second_as_a_machine_scan_still_clocks_out(): void
    {
        $e = $this->employee();
        $this->travelTo(now()->setTime(8, 0));
        $this->clock()->clockIn($e);

        $this->travelTo(now()->setTime(8, 20));
        $this->sheet()->import($this->attlog('1', ['2026-11-10 08:20:00']));
        [$status] = $this->clock()->clockOut($e);

        $this->assertSame('ok', $status);
        $this->assertSame(['08:00', '08:20'], $this->times($e, '2026-11-10'));

        $this->travelTo(now()->setTime(8, 20, 30));
        $this->assertSame('ok', $this->clock()->clockOut($e)[0], 'clocking out again is allowed, the last one counts');
    }

    public function test_a_clock_out_typed_by_hr_cannot_be_changed_from_the_clock_out_button(): void
    {
        $e = $this->employee();
        $this->sheet()->import($this->dayRow('EMP-0001,2026-11-10,07:30,11:00'));

        $this->travelTo(now()->setTime(17, 0));
        [$status] = $this->clock()->clockOut($e);

        $this->assertSame('already', $status);
        $this->assertSame(['07:30', '11:00'], $this->times($e, '2026-11-10'));
    }

    // ----- F4, F8, F9: working-time settings -----

    public function test_nobody_is_late_on_a_day_off(): void
    {
        // Sunday 2026-11-15, a 5-day company: overtime, not lateness.
        $this->assertSame(0, WorkTime::lateMinutes('2026-11-15', '2026-11-15 09:00:00'));
        $this->assertSame(60, WorkTime::lateMinutes('2026-11-16', '2026-11-16 09:00:00'));

        config(['hris.work_days' => '1-7']);
        $this->assertSame(60, WorkTime::lateMinutes('2026-11-15', '2026-11-15 09:00:00'));
    }

    public function test_work_days_accept_ranges_and_ignore_junk(): void
    {
        $cases = ['1-5' => [1, 2, 3, 4, 5], '1-6' => [1, 2, 3, 4, 5, 6], '1, 3, x, 9' => [1, 3], 'mon,tue' => [1, 2, 3, 4, 5], '' => [1, 2, 3, 4, 5], '6,1-2' => [1, 2, 6]];

        foreach ($cases as $raw => $expected) {
            config(['hris.work_days' => $raw]);
            $this->assertSame($expected, WorkTime::workDays(), "HRIS_WORK_DAYS={$raw}");
        }
    }

    public function test_the_start_time_accepts_common_forms_and_rejects_nonsense(): void
    {
        foreach (['08:00' => '08:00', '8:00' => '08:00', '08.30' => '08:30', '07:45:00' => '07:45'] as $raw => $expected) {
            config(['hris.work_start' => $raw]);
            $this->assertSame($expected, WorkTime::startTime());
        }

        config(['hris.work_start' => 'garbage']);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('HRIS_WORK_START must be a time like 08:00');
        WorkTime::lateMinutes('2026-11-10', '2026-11-10 09:00:00');
    }

    // ----- F2: uploads are for HR only -----

    public function test_viewers_cannot_upload_files(): void
    {
        $this->actingAs(User::factory()->viewer()->create());

        Livewire::test('pages::attendance.index')
            ->call('_startUpload', 'file', [['name' => 'a.csv', 'size' => 100, 'type' => 'text/csv']], false)
            ->assertForbidden();

        Livewire::test('pages::attendance.index')
            ->call('_finishUpload', 'file', ['fake-path'], false)
            ->assertForbidden();
    }

    public function test_hr_can_still_start_an_upload(): void
    {
        Livewire::test('pages::attendance.index')
            ->call('_startUpload', 'file', [['name' => 'a.csv', 'size' => 100, 'type' => 'text/csv']], false)
            ->assertDispatched('upload:generatedSignedUrl');
    }

    public function test_temporary_uploads_are_capped_at_5_mb(): void
    {
        $this->assertSame(['required', 'file', 'max:5120'], config('livewire.temporary_file_upload.rules'));
    }

    // ----- F10, F11, F12, F13: roles and accounts -----

    public function test_an_unknown_role_in_the_database_means_viewer_not_a_crash(): void
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['role' => 'manager']);
        $user = User::findOrFail($user->id);

        $this->assertSame(Role::Viewer, $user->role);
        $this->actingAs($user)->get(route('employees.index'))->assertOk()->assertSee('signed in as a viewer');
    }

    public function test_the_role_migration_makes_only_the_first_existing_user_admin(): void
    {
        $migration = require database_path('migrations/2026_11_12_090000_add_role_to_users.php');
        $migration->down();
        DB::table('users')->delete();
        foreach (['first@x.test', 'second@x.test'] as $email) {
            DB::table('users')->insert(['name' => $email, 'email' => $email, 'password' => 'x']);
        }

        $migration->up();

        $this->assertSame(['first@x.test' => 'admin', 'second@x.test' => 'viewer'], DB::table('users')->orderBy('id')->pluck('role', 'email')->all());
    }

    public function test_hris_user_will_not_remove_the_last_admin(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'boss@company.co.id']);

        $this->artisan('hris:user', ['email' => 'boss@company.co.id', '--role' => 'viewer'])
            ->expectsOutputToContain('only admin')
            ->assertFailed();

        $this->assertSame(Role::Admin, $admin->fresh()->role);
    }

    public function test_hris_user_updates_name_and_accepts_a_role_in_capitals(): void
    {
        $user = User::factory()->viewer()->create(['email' => 'dewi@company.co.id', 'name' => 'Dewi']);

        $this->artisan('hris:user', ['email' => 'dewi@company.co.id', '--name' => 'Dewi Lestari', '--role' => 'HR'])->assertSuccessful();

        $user->refresh();
        $this->assertSame(Role::Hr, $user->role);
        $this->assertSame('Dewi Lestari', $user->name);
    }

    public function test_the_read_only_banner_is_only_on_hr_pages(): void
    {
        $this->actingAs(User::factory()->viewer()->create());

        $this->get(route('employees.index'))->assertSee('signed in as a viewer');
        $this->get(route('profile.edit'))->assertOk()->assertDontSee('signed in as a viewer');
    }

    // ----- F3: no demo logins on a real install -----

    public function test_the_seeder_skips_demo_data_in_production(): void
    {
        DB::table('users')->delete();
        $this->app['env'] = 'production';
        config(['hris.demo' => false]);

        try {
            $this->artisan('db:seed', ['--force' => true])->assertSuccessful();
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertSame(0, User::count());
        $this->assertSame(0, Employee::count());
    }

    // ----- end-to-end check: a broken link must not crash a page -----

    public function test_a_link_with_broken_characters_does_not_crash_the_page(): void
    {
        Employee::factory()->create(['name' => 'Rina']);

        $this->get('/employees?search=%FF')->assertOk();
        $this->get('/employees?search=%E2%28%A1')->assertOk();
        $this->get('/attendance?date=%FF')->assertOk();
        $this->get('/employees?search=Rina')->assertOk()->assertSee('Rina');
    }

    // ----- browser test: the import preview explains its numbers -----

    public function test_the_preview_counts_scans_already_saved_separately(): void
    {
        $e = $this->employee();
        $this->travelTo(now()->setTime(7, 46));
        $this->clock()->clockIn($e);
        $this->travelTo(now()->setTime(18, 0));

        $analysis = $this->sheet()->analyze($this->attlog('1', ['2026-11-10 07:41:00', '2026-11-10 07:41:03', '2026-11-10 17:02:00']));

        $this->assertSame(3, $analysis['scans']);
        $this->assertSame(1, $analysis['stored_scans'], 'the clock in from the app');
        $this->assertSame(2, $analysis['unused_scans'], '07:41:03 and the 07:46 app clock-in are neither first nor last');
    }
}
