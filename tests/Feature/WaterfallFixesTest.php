<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Services\AttendanceClock;
use App\Services\AttendanceSpreadsheet;
use App\Services\AttendanceStats;
use App\Services\SpreadsheetReader;
use Database\Seeders\AttendanceSeeder;
use Database\Seeders\EmployeeSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/**
 * Fixes from the waterfall review (requirements, design, testing), batch A.
 * B1..B16 are implementation findings in 09, M01..M28 the mutation results in 10.
 *
 * The clock is fixed at Tuesday 2026-11-10 12:00 unless a test moves it.
 */
class WaterfallFixesTest extends TestCase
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

    private function file(string $content, string $ext = 'txt'): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('hris-wf-', true).'.'.$ext;
        file_put_contents($path, $content);

        return $this->tempFiles[] = $path;
    }

    private function employee(string $number, ?string $pin = null, array $attributes = []): Employee
    {
        return Employee::factory()->create($attributes + ['employee_number' => $number, 'machine_pin' => $pin, 'join_date' => '2025-01-01']);
    }

    private function attlog(array $scans): string
    {
        return implode('', array_map(fn ($s) => "{$s[0]}\t{$s[1]}\t".($s[2] ?? 0)."\t1\t0\t0\t0\n", $scans));
    }

    private function day(Employee $e, string $date): ?Attendance
    {
        return Attendance::where('employee_id', $e->id)->where('date', $date)->first();
    }

    /** @return list<string> H:i:s of the scans marked as used */
    private function usedScans(Employee $e, string $date): array
    {
        return AttendancePunch::where('employee_id', $e->id)->where('work_date', $date)->where('is_used', true)
            ->orderBy('punched_at')->get()->map(fn ($p) => $p->punched_at->format('H:i:s'))->all();
    }

    // ----- B7: days off are not absences -----

    public function test_weekends_are_not_counted_as_absent(): void
    {
        $this->employee('EMP-0001');
        $stats = app(AttendanceStats::class);

        $sunday = $stats->forDay(now()->setDate(2026, 11, 8));
        $monday = $stats->forDay(now()->setDate(2026, 11, 9));

        $this->assertFalse($sunday['is_working_day']);
        $this->assertSame(0, $sunday['absent']);
        $this->assertTrue($monday['is_working_day']);
        $this->assertSame(1, $monday['absent']);
    }

    public function test_saturday_counts_when_the_company_works_six_days(): void
    {
        config(['hris.work_days' => '1,2,3,4,5,6']);
        $this->employee('EMP-0001');

        $this->assertSame(1, app(AttendanceStats::class)->forDay(now()->setDate(2026, 11, 7))['absent']);
    }

    public function test_attendance_page_and_dashboard_say_day_off(): void
    {
        $this->employee('EMP-0001');

        Livewire::test('pages::attendance.index')->set('date', '2026-11-08')->assertSee('Weekly day off')->assertSee('Absent (day off)');

        $this->travelTo(now()->setDate(2026, 11, 8)->setTime(10, 0));
        Livewire::test('pages::dashboard')->assertSee('Weekly day off')->assertSee('Not clocked in (day off)');
    }

    // ----- B3: clock in/out in the app and machine uploads work together -----

    public function test_a_scan_upload_never_overwrites_a_web_clock_in(): void
    {
        $e = $this->employee('EMP-0001', '1');
        $clock = app(AttendanceClock::class);

        $this->travelTo(now()->setTime(7, 30));
        $clock->clockIn($e);

        $this->travelTo(now()->setTime(12, 30));
        $this->sheet()->import($this->file($this->attlog([['1', '2026-11-10 07:50:00'], ['1', '2026-11-10 12:05:00', 2]])));

        $day = $this->day($e, '2026-11-10');
        $this->assertSame('07:30', $day->clock_in->format('H:i'), 'the web clock-in stays the first scan');
        $this->assertSame('12:05', $day->clock_out->format('H:i'));

        $this->travelTo(now()->setTime(17, 0));
        [$status, $after] = $clock->clockOut($e);

        $this->assertSame('ok', $status, 'the lunch scan must not block clocking out');
        $this->assertSame('17:00', $after->clock_out->format('H:i'));
        $this->assertSame(['07:30:00', '17:00:00'], $this->usedScans($e, '2026-11-10'));
        $this->assertSame(4, $after->punches()->count());
    }

    public function test_clocking_out_in_the_app_counts_even_shortly_after_clocking_in(): void
    {
        $e = $this->employee('EMP-0001');
        $clock = app(AttendanceClock::class);

        $this->travelTo(now()->setTime(8, 0));
        $clock->clockIn($e);
        $this->travelTo(now()->setTime(8, 20));   // went home sick

        [$status, $day] = $clock->clockOut($e);

        $this->assertSame('ok', $status);
        $this->assertSame('08:20', $day->clock_out->format('H:i'));
        $this->travelTo(now()->setTime(8, 25));   // a second clock out later replaces it
        $this->assertSame('08:25', $clock->clockOut($e)[1]->clock_out->format('H:i'));
    }

    public function test_clock_out_on_a_day_without_scans_keeps_its_clock_in(): void
    {
        $e = $this->employee('EMP-0001');
        Attendance::factory()->create(['employee_id' => $e->id, 'date' => '2026-11-10', 'clock_in' => now()->setTime(7, 40), 'clock_out' => null]);

        [$status, $day] = app(AttendanceClock::class)->clockOut($e);

        $this->assertSame('ok', $status);
        $this->assertSame('07:40', $day->clock_in->format('H:i'));
        $this->assertSame('12:00', $day->clock_out->format('H:i'));
    }

    // ----- B4: a second tap shortly after the first is not a clock out -----

    public function test_a_scan_shortly_after_the_first_is_not_a_clock_out(): void
    {
        $e = $this->employee('EMP-0001', '1');

        $this->sheet()->import($this->file($this->attlog([['1', '2026-11-09 07:45:00'], ['1', '2026-11-09 07:52:00']])));

        $this->assertNull($this->day($e, '2026-11-09')->clock_out, '7 minutes later = forgot to scan out, not 0.1 h worked');
    }

    public function test_minimum_work_time_boundary_and_config(): void
    {
        $a = $this->employee('EMP-0001', '1');
        $b = $this->employee('EMP-0002', '2');

        $this->sheet()->import($this->file($this->attlog([
            ['1', '2026-11-09 08:00:00'], ['1', '2026-11-09 09:00:00'],   // exactly 60 min
            ['2', '2026-11-09 08:00:00'], ['2', '2026-11-09 08:59:59'],   // just under
        ])));

        $this->assertSame('09:00', $this->day($a, '2026-11-09')->clock_out->format('H:i'));
        $this->assertNull($this->day($b, '2026-11-09')->clock_out);

        config(['hris.min_work_minutes' => 30]);
        $c = $this->employee('EMP-0003', '3');
        $this->sheet()->import($this->file($this->attlog([['3', '2026-11-06 08:00:00'], ['3', '2026-11-06 08:30:00']])));
        $this->assertSame('08:30', $this->day($c, '2026-11-06')->clock_out->format('H:i'));
    }

    // ----- B5 / B10 / B11 / B14: file formats -----

    public function test_waktu_and_biotime_8_headers(): void
    {
        $dewi = $this->employee('EMP-0001', '11');
        $eko = $this->employee('EMP-0002', '12');

        $this->sheet()->import($this->file("ID Absen;Nama;Tanggal;Waktu\n11;Dewi;09/11/2026;07:41\n11;Dewi;09/11/2026;17:03\n", 'csv'));
        $this->sheet()->import($this->file("Employee ID,First Name,Department,Punch Date,Punch Time,Punch State\n12,Eko,IT,2026-11-09,07:58:10,Check In\n12,Eko,IT,2026-11-09,17:11:00,Check Out\n", 'csv'));

        $this->assertSame('17:03', $this->day($dewi, '2026-11-09')->clock_out->format('H:i'));
        $this->assertSame('07:58:10', $this->day($eko, '2026-11-09')->clock_in->format('H:i:s'));
    }

    public function test_a_date_without_a_time_is_not_read_as_midnight(): void
    {
        $reader = app(SpreadsheetReader::class);

        $this->assertNull($reader->parseDateTime(46335));
        $this->assertNull($reader->parseDateTime(46335.0));
        $this->assertSame('2026-11-09 07:30:00', $reader->parseDateTime(46335.3125)->format('Y-m-d H:i:s'));
        $this->assertNull($reader->parseDateTime(new \DateTimeImmutable('1899-12-30 07:30')), 'an Excel time-only cell is not a scan');
    }

    public function test_repeated_lines_and_already_saved_scans_are_counted_separately(): void
    {
        $this->employee('EMP-0001', '1');
        $morning = $this->attlog([['1', '2026-11-09 07:45:00']]);
        $this->sheet()->import($this->file($morning));

        $analysis = $this->sheet()->analyze($this->file($this->attlog([
            ['1', '2026-11-09 07:45:00'],   // saved by the first upload
            ['1', '2026-11-09 17:00:00'],
            ['1', '2026-11-09 17:00:00'],   // same line twice
        ])));

        $this->assertSame(1, $analysis['known_scans']);
        $this->assertSame(1, $analysis['duplicate_scans']);
    }

    public function test_a_header_without_rows_says_so(): void
    {
        foreach (["Employee number,Date,Clock in\n", "AC-No.,Name,Date,Time,State\n"] as $csv) {
            $result = $this->sheet()->analyze($this->file($csv, 'csv'));
            $this->assertStringContainsString('no data rows', $result['errors'][0]['message'] ?? '');
        }
    }

    // ----- B15 / M22 / M23: which scans are "used" -----

    public function test_keep_existing_marks_scans_that_match_the_kept_times(): void
    {
        $e = $this->employee('EMP-0001', '1');
        Attendance::factory()->create(['employee_id' => $e->id, 'date' => '2026-11-09', 'clock_in' => now()->setDate(2026, 11, 9)->setTime(7, 45), 'clock_out' => null]);

        $this->sheet()->import($this->file($this->attlog([['1', '2026-11-09 07:45:00'], ['1', '2026-11-09 07:46:00'], ['1', '2026-11-09 17:00:00']])), skipExisting: true);

        $this->assertNull($this->day($e, '2026-11-09')->clock_out, 'the kept day is not changed');
        $this->assertSame(['07:45:00'], $this->usedScans($e, '2026-11-09'));
    }

    public function test_used_marks_move_when_a_later_upload_changes_the_day(): void
    {
        $e = $this->employee('EMP-0001', '1');
        $this->sheet()->import($this->file($this->attlog([['1', '2026-11-09 07:45:00'], ['1', '2026-11-09 16:00:00']])));
        $this->assertSame(['07:45:00', '16:00:00'], $this->usedScans($e, '2026-11-09'));

        $this->sheet()->import($this->file($this->attlog([['1', '2026-11-09 17:30:00']])));

        $this->assertSame(['07:45:00', '17:30:00'], $this->usedScans($e, '2026-11-09'), 'the 16:00 scan is no longer the clock out');
    }

    // ----- B1 / M12: fast, all-or-nothing commit -----

    public function test_commit_is_set_based(): void
    {
        $employees = Employee::factory()->count(60)->create(['join_date' => '2025-01-01']);
        $rows = [];
        foreach ($employees as $e) {
            foreach (['2026-10-26', '2026-10-27', '2026-10-28', '2026-10-29', '2026-10-30', '2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06'] as $d) {
                $rows[] = ['employee_id' => $e->id, 'date' => $d, 'clock_in' => '07:45:00', 'clock_out' => '17:00:00',
                    'punches' => [['at' => "$d 07:45:00", 'state' => 0], ['at' => "$d 17:00:00", 'state' => 1]]];
            }
        }

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $result = $this->sheet()->commit($rows);

        $this->assertSame(600, $result['created']);
        $this->assertSame(1200, $result['scans']);
        $this->assertLessThan(30, $queries, "600 days must not take one query per day ({$queries} queries)");
        $this->assertSame(1200, AttendancePunch::where('is_used', true)->whereNotNull('attendance_id')->count());
    }

    public function test_a_failure_halfway_rolls_back_the_whole_import(): void
    {
        $e = $this->employee('EMP-0001');
        $rows = [];
        for ($i = 0; $i < 600; $i++) {
            $date = now()->setDate(2024, 1, 1)->addDays($i)->toDateString();
            $rows[] = ['employee_id' => $i === 550 ? 999999 : $e->id, 'date' => $date, 'clock_in' => '08:00', 'clock_out' => null];
        }

        try {
            $this->sheet()->commit($rows);
            $this->fail('the second chunk should fail on the unknown employee');
        } catch (QueryException) {
            // expected
        }

        $this->assertSame(0, Attendance::count(), 'the first 500 rows must be rolled back too');
    }

    // ----- B2: export uses the same late/hours rules as the screen -----

    public function test_export_numbers_match_the_attendance_page(): void
    {
        config(['hris.late_tolerance_minutes' => 5]);
        $e = $this->employee('EMP-0001');
        $rows = [
            Attendance::factory()->create(['employee_id' => $e->id, 'date' => '2026-11-09', 'clock_in' => now()->setDate(2026, 11, 9)->setTime(8, 5, 59), 'clock_out' => now()->setDate(2026, 11, 9)->setTime(17, 2)]),
            Attendance::factory()->create(['employee_id' => $e->id, 'date' => '2026-11-06', 'clock_in' => now()->setDate(2026, 11, 6)->setTime(8, 17, 3), 'clock_out' => null]),
        ];

        $path = $this->sheet()->export(now()->setDate(2026, 11, 6), now()->setDate(2026, 11, 9));
        $this->tempFiles[] = $path;
        $reader = new Reader;
        $reader->open($path);
        $lines = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $lines[] = $row->toArray();
            }
        }
        $reader->close();

        // rows are ordered by date: 06 Nov first
        $this->assertSame([$rows[1]->minutesLate(), 'No clock out'], [$lines[1][7], $lines[1][8]]);
        $this->assertSame([$rows[0]->hoursWorked(), $rows[0]->minutesLate(), 'On time'], [(float) $lines[2][6], $lines[2][7], $lines[2][8]]);   // Excel reads 9.0 back as 9
        $this->assertSame(17, $lines[1][7]);
    }

    public function test_export_range_limit_boundary(): void
    {
        $max = AttendanceSpreadsheet::MAX_EXPORT_DAYS;
        $to = today();

        $ok = $this->get(route('attendance.export', ['from' => $to->subDays($max - 1)->toDateString(), 'to' => $to->toDateString()]));
        $ok->assertOk();
        $this->tempFiles[] = $ok->baseResponse->getFile()->getPathname();

        $this->get(route('attendance.export', ['from' => $to->subDays($max)->toDateString(), 'to' => $to->toDateString()]))
            ->assertRedirect()->assertSessionHas('export_error');
    }

    public function test_export_is_rate_limited(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $response = $this->get(route('attendance.export', ['from' => '2026-11-09']));
            $this->tempFiles[] = $response->baseResponse->getFile()->getPathname();
        }

        $this->get(route('attendance.export', ['from' => '2026-11-09']))->assertStatus(429);
    }

    // ----- B8 / B12: scans are history too -----

    public function test_an_employee_with_only_scans_is_deactivated_not_deleted(): void
    {
        $e = $this->employee('EMP-0001', '1');
        AttendancePunch::create(['employee_id' => $e->id, 'work_date' => '2026-11-09', 'punched_at' => '2026-11-09 07:45:00', 'source' => 'import']);

        Livewire::test('pages::employees.index')
            ->call('confirmDelete', $e->id)
            ->assertSee('Deactivate')
            ->call('delete');

        $this->assertModelExists($e);
        $this->assertSame('2026-11-10', $e->fresh()->end_date->toDateString());
    }

    public function test_employment_dates_must_cover_scans_too(): void
    {
        $e = $this->employee('EMP-0001', '1', ['join_date' => '2025-01-01']);
        AttendancePunch::create(['employee_id' => $e->id, 'work_date' => '2025-03-03', 'punched_at' => '2025-03-03 07:45:00', 'source' => 'import']);

        Livewire::test('pages::employees.index')->call('edit', $e->id)->set('join_date', '2026-01-01')->call('save')->assertHasErrors('join_date');
    }

    // ----- M03: tolerance in the most-late list -----

    public function test_most_late_ignores_lateness_within_tolerance(): void
    {
        config(['hris.late_tolerance_minutes' => 10]);
        $e = $this->employee('EMP-0001');
        Attendance::factory()->create(['employee_id' => $e->id, 'date' => '2026-11-09', 'clock_in' => now()->setDate(2026, 11, 9)->setTime(8, 9)]);

        $this->assertCount(0, app(AttendanceStats::class)->mostLate(30));

        Attendance::factory()->create(['employee_id' => $e->id, 'date' => '2026-11-06', 'clock_in' => now()->setDate(2026, 11, 6)->setTime(8, 11)]);
        $this->assertSame(11, app(AttendanceStats::class)->mostLate(30)[0]['minutes']);
    }

    public function test_work_start_from_config_decides_who_is_late(): void
    {
        config(['hris.work_start' => '07:00']);
        $a = Attendance::factory()->make(['date' => '2026-11-09', 'clock_in' => now()->setDate(2026, 11, 9)->setTime(7, 30)]);

        $this->assertSame(30, $a->minutesLate());
    }

    // ----- M08 / M09: locked properties -----

    public function test_deleting_id_cannot_be_set_from_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test('pages::employees.index')->set('deletingId', 1);
    }

    public function test_import_result_cannot_be_set_from_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test('pages::attendance.index')->set('importResult', ['created' => 999]);
    }

    // ----- M18 / M19 / M25: the last working day counts -----

    public function test_someone_on_their_last_working_day_is_still_employed(): void
    {
        $e = $this->employee('EMP-0001', null, ['end_date' => '2026-11-10']);

        $this->assertTrue($e->isEmployedOn(today()));
        $this->assertTrue($e->isCurrent());
        $this->assertSame(1, Employee::employedOn(today())->count());
        $this->assertSame(0, Employee::former()->count());
        $this->assertSame(1, Employee::current()->count());

        Livewire::test('pages::attendance.index')->set('employee_id', (string) $e->id)->call('clockIn')->assertHasNoErrors();
        $this->assertSame(1, Attendance::count());
    }

    // ----- M13 / M14: bad bytes never blank out a cell or break the page -----

    public function test_bad_bytes_are_replaced_not_dropped(): void
    {
        $cell = app(SpreadsheetReader::class)->cleanCell("EMP\x81-0001 ");

        $this->assertTrue(mb_check_encoding($cell, 'UTF-8'));
        $this->assertStringStartsWith('EMP', $cell);
        $this->assertStringEndsWith('-0001', $cell);
    }

    public function test_a_file_name_that_is_not_utf8_does_not_break_the_preview(): void
    {
        $this->employee('EMP-0001');

        Livewire::test('pages::attendance.index')
            ->set('file', UploadedFile::fake()->createWithContent("abs\xE9nsi.csv", "Employee number,Date,Clock in\nEMP-0001,2026-11-09,07:45\n"))
            ->call('analyzeImport')
            ->assertOk()
            ->assertSet('preview.new', 1);
    }

    // ----- employee list and dashboard branches without tests so far -----

    public function test_status_filter_and_sort_direction(): void
    {
        $this->employee('EMP-0001', null, ['name' => 'Andi Tetap', 'employment_status' => 'permanent']);
        $this->employee('EMP-0002', null, ['name' => 'Budi Kontrak', 'employment_status' => 'contract']);

        Livewire::test('pages::employees.index')
            ->set('status', 'contract')->assertSee('Budi Kontrak')->assertDontSee('Andi Tetap')
            ->set('status', '')
            ->call('sort', 'name')->assertSeeInOrder(['Andi Tetap', 'Budi Kontrak'])
            ->call('sort', 'name')->assertSet('sortDirection', 'desc')->assertSeeInOrder(['Budi Kontrak', 'Andi Tetap']);
    }

    public function test_dashboard_status_counts_and_newest_joiners(): void
    {
        $this->employee('EMP-0001', null, ['employment_status' => 'contract', 'name' => 'Old Hand', 'join_date' => '2020-01-01']);
        $this->employee('EMP-0002', null, ['employment_status' => 'contract', 'name' => 'New Face', 'join_date' => '2026-10-01']);
        $this->employee('EMP-0003', null, ['employment_status' => 'intern', 'name' => 'Gone', 'end_date' => '2026-10-01']);

        Livewire::test('pages::dashboard')
            ->assertSee('Contract (PKWT): 2')
            ->assertSee('Intern: 0')
            ->assertSeeInOrder(['New Face', 'Old Hand'])
            ->assertDontSee('Gone');
    }

    public function test_unverified_users_cannot_open_hris_pages(): void
    {
        $this->actingAs(User::factory()->unverified()->create());

        foreach (['dashboard', 'employees.index', 'attendance.index'] as $route) {
            $this->get(route($route))->assertRedirect(route('verification.notice'));
        }
    }

    // ----- T8: the seeder can run twice -----

    public function test_seeder_twice_keeps_one_set_of_scans_per_day(): void
    {
        Department::factory()->count(2)->create();
        $this->seed(EmployeeSeeder::class);
        $this->seed(AttendanceSeeder::class);
        $this->seed(AttendanceSeeder::class);

        $tooMany = AttendancePunch::query()
            ->selectRaw('employee_id, work_date, count(*) as n')
            ->groupBy('employee_id', 'work_date')
            ->havingRaw('count(*) > 3')
            ->count();
        $this->assertSame(0, $tooMany);
    }
}
