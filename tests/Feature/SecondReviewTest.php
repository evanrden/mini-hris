<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Services\AttendanceSpreadsheet;
use App\Services\AttendanceStats;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tests for the fixes from the second code review.
 * N1..N16 and T1..T6 refer to the findings in that report.
 *
 * The clock is fixed at Tuesday 2026-11-10 12:00 so nothing depends on the real date.
 */
class SecondReviewTest extends TestCase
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

    private function file(string $bytes, string $ext = 'csv'): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('hris-review2-', true).'.'.$ext;
        file_put_contents($path, $bytes);

        return $this->tempFiles[] = $path;
    }

    private function employee(string $number, array $attributes = []): Employee
    {
        return Employee::factory()->create($attributes + ['employee_number' => $number, 'join_date' => '2025-01-01']);
    }

    // ----- N1: employment is decided by dates, so history survives a resignation -----

    public function test_past_attendance_of_someone_who_has_left_can_still_be_imported(): void
    {
        $this->employee('EMP-0001', ['end_date' => '2026-11-05']);

        $result = $this->sheet()->import($this->file("Employee number,Date,Clock in\nEMP-0001,2026-11-04,07:50\nEMP-0001,2026-11-06,07:50\n"));

        $this->assertSame(1, $result['created'], 'the day before they left is accepted (month-end backfill)');
        $this->assertSame([3], array_column($result['errors'], 'row'), 'the day after they left is not');
    }

    public function test_past_absent_counts_do_not_change_after_someone_resigns(): void
    {
        $e = $this->employee('EMP-0001');
        $before = app(AttendanceStats::class)->forDay(now()->setDate(2026, 11, 3));

        $e->update(['end_date' => '2026-11-06']);
        $after = app(AttendanceStats::class)->forDay(now()->setDate(2026, 11, 3));

        $this->assertSame(1, $before['absent']);
        $this->assertSame($before, $after);
    }

    public function test_is_active_column_is_gone(): void
    {
        $this->assertNotContains('is_active', \Schema::getColumnListing('employees'));
    }

    // ----- N2: odd bytes and other encodings from Indonesian Excel / fingerprint software -----

    public function test_ansi_csv_with_a_non_breaking_space_after_the_number(): void
    {
        $this->employee('EMP-0001');

        // Windows-1252: \xA0 = non-breaking space, \xE9 = é
        $result = $this->sheet()->import($this->file("Employee number;Date;Clock in;Note\nEMP-0001\xA0;09/11/2026;07:45;Andr\xE9\n"));

        $this->assertSame(1, $result['created']);
        $this->assertSame([], $result['errors']);
    }

    public function test_utf8_non_breaking_space_is_trimmed(): void
    {
        $this->employee('EMP-0001');

        $result = $this->sheet()->import($this->file("Employee number,Date,Clock in\nEMP-0001\u{00A0},2026-11-09,07:45\n"));

        $this->assertSame(1, $result['created']);
    }

    public function test_invalid_bytes_in_a_cell_never_crash_the_preview_page(): void
    {
        // \x81 and \x8D are not defined in Windows-1252, so they can't be converted cleanly.
        $upload = UploadedFile::fake()->createWithContent('mesin.csv', "Employee number,Date,Clock in\nEMP\x81\x8D-77,2026-11-09,07:45\n");

        Livewire::test('pages::attendance.index')
            ->set('file', $upload)
            ->call('analyzeImport')
            ->assertOk()
            ->assertSet('preview.new', 0)
            ->assertSee('not found');
    }

    public function test_tab_separated_and_utf16_fingerprint_exports(): void
    {
        $this->employee('EMP-0001');
        $this->employee('EMP-0002');

        // storage/app/tmp is the real folder, shared with whoever is using the app, so only the
        // files this test makes may be counted (review 8, L4).
        $before = glob(storage_path('app/tmp/*.csv'));

        $tab = $this->sheet()->import($this->file("Employee number\tDate\tClock in\tClock out\nEMP-0001\t2026-11-09\t07:45\t17:00\n", 'txt'));
        $utf16 = $this->sheet()->import($this->file("\xFF\xFE".mb_convert_encoding("Employee number\tDate\tClock in\r\nEMP-0002\t09/11/2026\t07.58\r\n", 'UTF-16LE', 'UTF-8'), 'txt'));

        $this->assertSame(1, $tab['created']);
        $this->assertSame(1, $utf16['created']);
        $this->assertSame('07:58', Attendance::where('employee_id', Employee::where('employee_number', 'EMP-0002')->value('id'))->first()->clock_in->format('H:i'));
        $this->assertSame($before, glob(storage_path('app/tmp/*.csv')), 'the converted copy is removed');
    }

    public function test_photos_are_still_rejected(): void
    {
        $result = $this->sheet()->analyze($this->file("\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01", 'csv'));

        $this->assertStringContainsString('could not be read', $result['errors'][0]['message']);
    }

    // ----- N3: dashboard and attendance page agree -----

    public function test_dashboard_and_attendance_page_show_the_same_numbers(): void
    {
        $present = $this->employee('EMP-0001');
        $this->employee('EMP-0002');                                     // absent
        $this->employee('EMP-0003', ['join_date' => '2026-11-20']);      // starts later: not absent
        $left = $this->employee('EMP-0004', ['end_date' => '2026-11-09']);   // left yesterday
        Attendance::factory()->create(['employee_id' => $present->id, 'date' => '2026-11-10', 'clock_in' => now()->setTime(8, 30)]);
        // An odd leftover row for someone who already left must not make the absent count drop.
        Attendance::factory()->create(['employee_id' => $left->id, 'date' => '2026-11-10', 'clock_in' => now()->setTime(7, 30)]);

        $dashboard = Livewire::test('pages::dashboard')->get('today');
        $page = Livewire::test('pages::attendance.index')->get('stats');

        $this->assertSame(1, $page['absent']);
        $this->assertSame($page, $dashboard);
    }

    // ----- N4: SQL that works on MySQL and PostgreSQL too -----

    public function test_next_number_ignores_odd_numbers_and_uses_no_cast(): void
    {
        $this->employee('EMP-0012');
        $this->employee('EMP-0099A');
        $this->employee('HR-5000');

        \DB::enableQueryLog();
        $this->assertSame('EMP-0013', Employee::nextNumber());
        $this->assertStringNotContainsStringIgnoringCase('cast(', implode(' ', array_column(\DB::getQueryLog(), 'query')));
    }

    public function test_search_treats_wildcards_and_the_escape_character_literally(): void
    {
        $this->employee('EMP-0001', ['name' => 'Budi 100% Hadir']);
        $this->employee('EMP-0002', ['name' => 'Budi 1000 Hadir']);
        $this->employee('EMP-0003', ['name' => 'Wow! Rina']);

        $this->assertSame(1, Employee::search('100%')->count());
        $this->assertSame(1, Employee::search('wow!')->count());
        $this->assertSame(0, Employee::search('!!')->count());
        $this->assertStringContainsString("escape '!'", Employee::search('x')->toSql());
    }

    // ----- N5: a future last working day takes effect by itself; clearing it re-activates -----

    public function test_a_future_last_working_day_takes_effect_when_it_passes(): void
    {
        $e = $this->employee('EMP-0001', ['end_date' => '2026-11-11']);

        $this->assertTrue($e->isCurrent());
        $this->assertSame(1, Employee::current()->count());

        $this->travelTo(now()->setDate(2026, 11, 12));

        $this->assertFalse($e->fresh()->isCurrent());
        $this->assertSame(0, Employee::current()->count());
        $this->assertSame(0, Livewire::test('pages::dashboard')->get('today')['employed']);
    }

    public function test_clearing_the_last_working_day_reactivates_someone(): void
    {
        $e = $this->employee('EMP-0001', ['end_date' => '2026-10-01']);

        Livewire::test('pages::employees.index')
            ->call('edit', $e->id)
            ->set('end_date', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue($e->fresh()->isCurrent());
    }

    // ----- N6: the uploaded file must still be there and be the same file -----

    public function test_confirm_with_a_vanished_upload_saves_nothing_and_says_so(): void
    {
        $this->employee('EMP-0001');
        $page = Livewire::test('pages::attendance.index')
            ->set('file', UploadedFile::fake()->createWithContent('a.csv', "Employee number,Date,Clock in\nEMP-0001,2026-11-09,07:45\n"))
            ->call('analyzeImport')
            ->assertSet('preview.new', 1);

        @unlink($page->get('file')->getRealPath());   // the temporary upload expired

        $page->call('confirmImport')->assertHasErrors('file')->assertSet('preview', null)->assertSet('importResult', null);
        $this->assertSame(0, Attendance::count());
    }

    public function test_confirm_with_a_changed_file_saves_nothing(): void
    {
        $this->employee('EMP-0001');
        $page = Livewire::test('pages::attendance.index')
            ->set('file', UploadedFile::fake()->createWithContent('a.csv', "Employee number,Date,Clock in\nEMP-0001,2026-11-09,07:45\n"))
            ->call('analyzeImport');

        file_put_contents($page->get('file')->getRealPath(), "Employee number,Date,Clock in\nEMP-0001,2026-11-02,07:45\n");

        $page->call('confirmImport')->assertHasErrors('file');
        $this->assertSame(0, Attendance::count());
    }

    // ----- N7: honest Save button, and a preview that shows what will be saved -----

    public function test_save_button_counts_follow_keep_existing_and_sample_rows_are_shown(): void
    {
        $e = $this->employee('EMP-0001');
        Attendance::factory()->create(['employee_id' => $e->id, 'date' => '2026-11-09', 'clock_in' => now()->setDate(2026, 11, 9)->setTime(7, 0)]);
        $csv = "Employee number,Date,Clock in\nEMP-0001,2026-11-09,07:45\nEMP-0001,06/11/2026,07:50\n";

        Livewire::test('pages::attendance.index')
            ->set('file', UploadedFile::fake()->createWithContent('a.csv', $csv))
            ->call('analyzeImport')
            ->assertSee('Save 2 rows')
            ->assertSee('06 Nov 2026')            // date range
            ->assertSee('Fri, 06 Nov 2026')       // sample row, so a US m/d file is easy to spot
            ->set('skipExisting', true)
            ->assertSee('Save 1 row')
            ->call('confirmImport')
            ->assertSet('importResult.created', 1)
            ->assertSet('importResult.skipped', 1);
    }

    // ----- N8: export with only ?to= -----

    public function test_export_with_only_one_end_of_the_range_exports_that_day(): void
    {
        $response = $this->get(route('attendance.export', ['to' => '2026-11-09']));

        $response->assertOk();
        $this->tempFiles[] = $response->baseResponse->getFile()->getPathname();   // only deleted after a real send
        $this->assertStringContainsString('attendance-2026-11-09.xlsx', $response->headers->get('content-disposition'));
    }

    public function test_export_errors_go_back_to_the_same_day(): void
    {
        $this->get(route('attendance.export', ['from' => '2026-11-09', 'to' => '2026-11-01', 'date' => '2026-11-09']))
            ->assertRedirect(route('attendance.index', ['date' => '2026-11-09']))
            ->assertSessionHas('export_error');
    }

    // ----- N9 / T2 / T6: uploads never stay on disk -----

    public function test_rejected_uploads_are_deleted(): void
    {
        $page = Livewire::test('pages::attendance.index')->set('file', UploadedFile::fake()->create('photo.jpg', 10, 'image/jpeg'));
        $path = $page->get('file')->getRealPath();
        $this->assertFileExists($path);

        $page->call('analyzeImport')->assertHasErrors('file');

        $this->assertFileDoesNotExist($path);
    }

    public function test_uploads_are_deleted_after_saving_and_after_cancel(): void
    {
        $this->employee('EMP-0001');
        $csv = "Employee number,Date,Clock in\nEMP-0001,2026-11-09,07:45\n";

        $saved = Livewire::test('pages::attendance.index')->set('file', UploadedFile::fake()->createWithContent('a.csv', $csv))->call('analyzeImport');
        $savedPath = $saved->get('file')->getRealPath();
        $saved->call('confirmImport');

        $cancelled = Livewire::test('pages::attendance.index')->set('file', UploadedFile::fake()->createWithContent('b.csv', $csv))->call('analyzeImport');
        $cancelledPath = $cancelled->get('file')->getRealPath();
        $cancelled->call('restartImport')->assertSet('preview', null)->assertSet('importResult', null);

        $this->assertFileDoesNotExist($savedPath);
        $this->assertFileDoesNotExist($cancelledPath);
    }

    // ----- N11: no times later than now, and the template imports cleanly -----

    public function test_a_clock_in_later_than_now_today_is_rejected(): void
    {
        $this->employee('EMP-0001');

        $result = $this->sheet()->import($this->file("Employee number,Date,Clock in,Clock out\nEMP-0001,2026-11-10,07:45,17:00\n"));

        $this->assertSame(0, $result['created']);
        $this->assertStringContainsString('later than now', $result['errors'][0]['message']);
    }

    public function test_template_sample_employee_was_employed_on_the_sample_days(): void
    {
        $this->employee('EMP-0001', ['join_date' => '2026-11-10']);   // joined today: not employed yesterday
        $this->employee('EMP-0002');

        $path = $this->sheet()->template();
        $this->tempFiles[] = $path;
        $result = $this->sheet()->import($path);

        $this->assertSame([], $result['errors']);
        $this->assertSame(2, $result['created']);
    }

    // ----- N12: employment dates vs recorded attendance -----

    public function test_new_hires_can_be_added_before_their_first_day(): void
    {
        $dept = Department::factory()->create();

        Livewire::test('pages::employees.index')
            ->call('create')
            ->set('name', 'Dewi Starts Soon')
            ->set('email', 'dewi@mini-hris.test')
            ->set('department_id', (string) $dept->id)
            ->set('position', 'Staff')
            ->set('base_salary', '6000000')
            ->set('join_date', '2026-12-01')
            ->call('save')
            ->assertHasNoErrors();

        $e = Employee::where('name', 'Dewi Starts Soon')->first();
        $this->assertTrue($e->startsLater());
        $this->assertSame(0, Employee::employedOn(today())->count(), 'not counted as absent before they start');
    }

    public function test_employment_dates_must_cover_recorded_attendance(): void
    {
        $e = $this->employee('EMP-0001', ['join_date' => '2026-01-01']);
        Attendance::factory()->create(['employee_id' => $e->id, 'date' => '2026-03-02', 'clock_in' => now()->setDate(2026, 3, 2)->setTime(8, 0)]);
        Attendance::factory()->create(['employee_id' => $e->id, 'date' => '2026-11-09', 'clock_in' => now()->setDate(2026, 11, 9)->setTime(8, 0)]);

        Livewire::test('pages::employees.index')->call('edit', $e->id)->set('end_date', '2026-11-01')->call('save')->assertHasErrors('end_date');
        Livewire::test('pages::employees.index')->call('edit', $e->id)->set('join_date', '2026-04-01')->call('save')->assertHasErrors('join_date');
        Livewire::test('pages::employees.index')->call('edit', $e->id)->set('end_date', '2026-11-09')->call('save')->assertHasNoErrors();
    }

    // ----- N13: the database refuses to delete history -----

    public function test_the_database_refuses_to_delete_an_employee_with_attendance(): void
    {
        $e = $this->employee('EMP-0001');
        Attendance::factory()->create(['employee_id' => $e->id]);

        $this->expectException(QueryException::class);
        $e->delete();
    }

    public function test_attendance_added_after_the_confirm_dialog_opened_is_kept(): void
    {
        $e = $this->employee('EMP-0001');
        $page = Livewire::test('pages::employees.index')->call('confirmDelete', $e->id)->assertSee('Delete this employee?');

        // Someone clocks in while the dialog is open.
        Attendance::factory()->create(['employee_id' => $e->id, 'date' => '2026-11-10', 'clock_in' => now()->setTime(7, 55)]);

        $page->call('delete');

        $this->assertModelExists($e);
        $this->assertSame(1, Attendance::count());
        $this->assertSame('2026-11-10', $e->fresh()->end_date->toDateString());
    }

    // ----- N14: most-late list -----

    public function test_most_late_covers_exactly_30_days_ranks_by_times_then_minutes_and_skips_leavers(): void
    {
        $a = $this->employee('EMP-0001', ['name' => 'Adi Often']);
        $b = $this->employee('EMP-0002', ['name' => 'Bayu Longer']);
        $c = $this->employee('EMP-0003', ['name' => 'Citra Short']);
        $gone = $this->employee('EMP-0004', ['name' => 'Gone Already', 'end_date' => '2026-11-06']);

        $late = fn (Employee $e, string $date, int $h, int $m) => Attendance::factory()->create(['employee_id' => $e->id, 'date' => $date, 'clock_in' => now()->parse($date)->setTime($h, $m)]);

        $late($a, '2026-11-02', 8, 5);
        $late($a, '2026-11-03', 8, 5);
        $late($a, '2026-10-12', 9, 0);   // day 30 counting today as day 1: inside
        $late($a, '2026-10-11', 9, 0);   // day 31: outside
        $late($b, '2026-11-02', 9, 0);
        $late($b, '2026-11-03', 9, 0);
        $late($c, '2026-11-02', 8, 10);
        $late($c, '2026-11-03', 8, 10);
        $late($gone, '2026-11-02', 10, 0);
        $late($gone, '2026-11-03', 10, 0);
        $late($gone, '2026-11-04', 10, 0);

        $rows = app(AttendanceStats::class)->mostLate(30);

        $this->assertSame(['Adi Often', 'Bayu Longer', 'Citra Short'], $rows->map(fn ($r) => $r['employee']->name)->all());
        $this->assertSame(3, $rows[0]['times']);
        $this->assertSame(70, $rows[0]['minutes']);
        $this->assertSame(120, $rows[1]['minutes']);
    }

    // ----- N15: "keep existing" also protects rows created after the preview -----

    public function test_keep_existing_protects_a_clock_in_made_after_the_preview(): void
    {
        $e = $this->employee('EMP-0001');
        $analysis = $this->sheet()->analyze($this->file("Employee number,Date,Clock in\nEMP-0001,2026-11-09,07:45\n"));
        $this->assertSame(1, $analysis['new']);

        Attendance::factory()->create(['employee_id' => $e->id, 'date' => '2026-11-09', 'clock_in' => now()->setDate(2026, 11, 9)->setTime(7, 10)]);

        $result = $this->sheet()->commit($analysis['rows'], skipExisting: true);

        $this->assertSame(['created' => 0, 'updated' => 0, 'skipped' => 1, 'scans' => 0], $result);
        $this->assertSame('07:10', Attendance::first()->clock_in->format('H:i'));
    }

    // ----- T1: junk sort values fall back to employee number order -----

    public function test_junk_sort_value_falls_back_to_employee_number_order(): void
    {
        $this->employee('EMP-0002', ['name' => 'Aaron']);
        $this->employee('EMP-0001', ['name' => 'Zainal']);

        Livewire::test('pages::employees.index')
            ->set('sortBy', 'phone; drop table employees')
            ->assertOk()
            ->assertSeeInOrder(['EMP-0001', 'EMP-0002']);
    }

    // ----- N16: loading states are announced to screen readers -----

    public function test_loading_regions_set_aria_busy(): void
    {
        $this->employee('EMP-0001');

        $this->get(route('employees.index'))->assertSee('wire:loading.attr="aria-busy"', false);
        $this->get(route('attendance.index'))->assertSee('wire:loading.attr="aria-busy"', false);
    }
}
