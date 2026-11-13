<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Services\AttendanceSpreadsheet;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/**
 * Step 3.6: raw fingerprint scans (one row per scan), paired First In, Last Out.
 * Formats come from docs/research/05-attendance-modules-and-fingerprint-data.md section 4.
 *
 * The clock is fixed at Tuesday 2026-11-10 12:00.
 */
class ScanLogImportTest extends TestCase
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
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('hris-scans-', true).'.'.$ext;
        file_put_contents($path, $content);

        return $this->tempFiles[] = $path;
    }

    private function xlsx(array $rows): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('hris-scans-', true).'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return $this->tempFiles[] = $path;
    }

    private function employee(string $number, ?string $pin, array $attributes = []): Employee
    {
        return Employee::factory()->create($attributes + ['employee_number' => $number, 'machine_pin' => $pin, 'join_date' => '2025-01-01']);
    }

    private function day(Employee $e, string $date): ?Attendance
    {
        return Attendance::where('employee_id', $e->id)->where('date', $date)->first();
    }

    /** ZKTeco attlog.dat line: PIN, date time, state, verify, work code, reserved, reserved. */
    private function attlog(array $scans): string
    {
        return implode('', array_map(fn ($s) => "{$s[0]}\t{$s[1]}\t".($s[2] ?? 0)."\t1\t0\t0\t0\n", $scans));
    }

    // ----- pairing -----

    public function test_zkteco_attlog_first_scan_is_clock_in_last_is_clock_out(): void
    {
        $budi = $this->employee('EMP-0001', '1');
        $sari = $this->employee('EMP-0002', '2');

        $result = $this->sheet()->import($this->file($this->attlog([
            ['1', '2026-11-09 07:45:12', 0],
            ['1', '2026-11-09 07:45:14', 0],   // double tap
            ['2', '2026-11-09 08:12:03', 0],
            ['1', '2026-11-09 12:01:00', 2],   // lunch break out
            ['1', '2026-11-09 12:58:40', 3],   // back from lunch
            ['1', '2026-11-09 17:05:33', 0],   // wrong state key pressed: still the clock out
        ]), 'dat'));

        $this->assertSame([], $result['errors']);
        $this->assertSame(2, $result['created']);
        $this->assertSame(6, $result['scans']);

        $day = $this->day($budi, '2026-11-09');
        $this->assertSame('07:45:12', $day->clock_in->format('H:i:s'));
        $this->assertSame('17:05:33', $day->clock_out->format('H:i:s'));
        $this->assertSame(5, $day->punches()->count());
        $this->assertSame(['07:45:12', '17:05:33'], $day->punches()->where('is_used', true)->get()->map(fn ($p) => $p->punched_at->format('H:i:s'))->all());

        $sariDay = $this->day($sari, '2026-11-09');
        $this->assertNull($sariDay->clock_out, 'one scan = no clock out');
        $this->assertTrue($sariDay->isLate());
    }

    public function test_double_taps_alone_are_not_a_clock_out(): void
    {
        $e = $this->employee('EMP-0001', '1');

        $this->sheet()->import($this->file($this->attlog([['1', '2026-11-09 07:45:00'], ['1', '2026-11-09 07:48:59']])));

        $this->assertNull($this->day($e, '2026-11-09')->clock_out);
    }

    public function test_analyze_previews_scans_without_saving(): void
    {
        $this->employee('EMP-0001', '1');

        $analysis = $this->sheet()->analyze($this->file($this->attlog([['1', '2026-11-09 07:45:12'], ['1', '2026-11-09 07:45:13'], ['1', '2026-11-09 17:00:00']])));

        $this->assertSame('scans', $analysis['layout']);
        $this->assertSame(1, $analysis['new']);
        $this->assertSame(3, $analysis['scans']);
        $this->assertSame(1, $analysis['unused_scans']);
        $this->assertSame(0, AttendancePunch::count());
        $this->assertSame(0, Attendance::count());
    }

    // ----- other export layouts -----

    public function test_biotime_xlsx_with_ac_no_date_time_and_state(): void
    {
        $e = $this->employee('EMP-0007', '7');

        $result = $this->sheet()->import($this->xlsx([
            ['AC-No.', 'Name', 'Date', 'Time', 'State'],
            ['7', 'Rina', '09/11/2026', '07:51', 'C/In'],
            ['7', 'Rina', '09/11/2026', '17:20', 'C/Out'],
            ['7', 'Rina', new DateTimeImmutable('2026-11-06'), new DateTimeImmutable('1899-12-30 07:30:05'), 'Check In'],
        ]));

        $this->assertSame([], $result['errors']);
        $this->assertSame(2, $result['created']);
        $this->assertSame('17:20', $this->day($e, '2026-11-09')->clock_out->format('H:i'));
        $this->assertSame('07:30:05', $this->day($e, '2026-11-06')->clock_in->format('H:i:s'));
        $this->assertSame([0, 1], AttendancePunch::where('work_date', '2026-11-09')->orderBy('punched_at')->pluck('state')->all(), 'machine states are kept');
    }

    public function test_biotime_with_date_and_time_together_in_the_time_column(): void
    {
        $e = $this->employee('EMP-0007', '7');

        $this->sheet()->import($this->file("AC-No.,Name,Time,State\n7,Rina,09/11/2026 07:51:02,C/In\n7,Rina,09/11/2026 16:59:48,C/Out\n", 'csv'));

        $this->assertSame('16:59:48', $this->day($e, '2026-11-09')->clock_out->format('H:i:s'));
    }

    public function test_fingerspot_scan_log(): void
    {
        $e = $this->employee('EMP-0003', '3');

        $this->sheet()->import($this->file("SN;ScanDate;PIN;VerifyMode;IOMode;WorkCode\nFIO66208;2026-11-09 07:40:00;0003;1;0;0\nFIO66208;2026-11-09 17:01:00;0003;1;1;0\n", 'csv'));

        $this->assertSame('07:40', $this->day($e, '2026-11-09')->clock_in->format('H:i'), 'padded PIN 0003 matches 3');
    }

    public function test_indonesian_export_matched_by_employee_number(): void
    {
        $e = $this->employee('EMP-0004', null);

        $this->sheet()->import($this->file("NIK;Nama;Tanggal;Jam\nEMP-0004;Dewi;09/11/2026;07.55\nEMP-0004;Dewi;09/11/2026;17.10\n", 'csv'));

        $this->assertSame('17:10', $this->day($e, '2026-11-09')->clock_out->format('H:i'));
    }

    // ----- errors -----

    public function test_unknown_pins_are_reported_once_with_a_count(): void
    {
        $this->employee('EMP-0001', '1');

        $result = $this->sheet()->import($this->file($this->attlog([
            ['1', '2026-11-09 07:45:00'],
            ['1452', '2026-11-09 07:46:00'],
            ['1452', '2026-11-09 17:00:00'],
            ['1452', '2026-11-08 07:50:00'],
            ['1', 'kemarin pagi'],
        ])));

        $this->assertSame(1, $result['created']);
        $this->assertSame([2, 5], array_column($result['errors'], 'row'));
        $this->assertStringContainsString('PIN 1452 is not linked to an employee (3 scans)', $result['errors'][0]['message']);
        $this->assertStringContainsString('not valid', $result['errors'][1]['message']);
    }

    public function test_days_outside_employment_or_in_the_future_are_rejected(): void
    {
        $this->employee('EMP-0001', '1', ['join_date' => '2026-11-05']);
        $this->employee('EMP-0002', '2', ['end_date' => '2026-11-06']);
        $this->employee('EMP-0003', '3');

        $result = $this->sheet()->import($this->file($this->attlog([
            ['1', '2026-11-04 07:45:00'],   // row 1: before join date
            ['1', '2026-11-04 17:00:00'],
            ['2', '2026-11-09 07:45:00'],   // row 3: after last working day
            ['3', '2026-11-10 07:45:00'],   // row 4: today, fine
            ['3', '2026-11-10 13:00:00'],   // later than now (12:00)
            ['2', '2026-11-05 07:45:00'],   // row 6: fine, before they left
        ])));

        $this->assertSame([1, 3, 4], array_column($result['errors'], 'row'));
        $this->assertStringContainsString('before the join date', $result['errors'][0]['message']);
        $this->assertStringContainsString('(2 scans skipped)', $result['errors'][0]['message']);
        $this->assertStringContainsString('after the last working day', $result['errors'][1]['message']);
        $this->assertStringContainsString('later than now', $result['errors'][2]['message']);
        $this->assertSame(1, $result['created']);
    }

    // ----- several uploads -----

    public function test_a_morning_file_and_an_evening_file_make_one_day(): void
    {
        $e = $this->employee('EMP-0001', '1');

        $this->sheet()->import($this->file($this->attlog([['1', '2026-11-09 07:45:00']])));
        $this->assertNull($this->day($e, '2026-11-09')->clock_out);

        $second = $this->sheet()->import($this->file($this->attlog([['1', '2026-11-09 07:45:00'], ['1', '2026-11-09 17:02:00']])));

        $day = $this->day($e, '2026-11-09');
        $this->assertSame('07:45', $day->clock_in->format('H:i'));
        $this->assertSame('17:02', $day->clock_out->format('H:i'));
        $this->assertSame(1, $second['updated']);
        $this->assertSame(1, $second['scans'], 'the 07:45 scan was already saved');
        $this->assertSame(2, AttendancePunch::count());
    }

    public function test_importing_the_same_log_twice_changes_nothing(): void
    {
        $this->employee('EMP-0001', '1');
        $log = $this->attlog([['1', '2026-11-09 07:45:00'], ['1', '2026-11-09 17:02:00']]);

        $this->sheet()->import($this->file($log));
        $analysis = $this->sheet()->analyze($this->file($log));
        $this->sheet()->import($this->file($log));

        $this->assertSame(2, $analysis['known_scans']);
        $this->assertSame(1, $analysis['replace']);
        $this->assertSame(2, AttendancePunch::count());
        $this->assertSame(1, Attendance::count());
    }

    public function test_keep_existing_stores_the_scans_but_leaves_the_day_alone(): void
    {
        $e = $this->employee('EMP-0001', '1');
        Attendance::factory()->create(['employee_id' => $e->id, 'date' => '2026-11-09', 'clock_in' => now()->setDate(2026, 11, 9)->setTime(7, 0), 'clock_out' => null]);

        $result = $this->sheet()->import($this->file($this->attlog([['1', '2026-11-09 07:45:00'], ['1', '2026-11-09 17:02:00']])), skipExisting: true);

        $this->assertSame(1, $result['skipped']);
        $this->assertSame('07:00', $this->day($e, '2026-11-09')->clock_in->format('H:i'));
        $this->assertSame(2, AttendancePunch::where('attendance_id', $this->day($e, '2026-11-09')->id)->count(), 'raw scans are kept and linked');
        $this->assertSame(0, AttendancePunch::where('is_used', true)->count(), 'but none of them is used');
    }

    public function test_a_day_per_row_import_unmarks_the_scans_it_replaces(): void
    {
        $e = $this->employee('EMP-0001', '1');
        $this->sheet()->import($this->file($this->attlog([['1', '2026-11-09 07:45:00'], ['1', '2026-11-09 17:02:00']])));

        $this->sheet()->import($this->file("Employee number,Date,Clock in,Clock out\nEMP-0001,2026-11-09,07:30,17:30\n", 'csv'));

        $this->assertSame('07:30', $this->day($e, '2026-11-09')->clock_in->format('H:i'));
        // The typed times are saved as corrections and are the ones in use; the machine's are not.
        $this->assertSame(0, AttendancePunch::where('source', 'import')->where('is_used', true)->count());
        $this->assertSame(['manual', 'manual'], AttendancePunch::where('is_used', true)->pluck('source')->all());
    }

    // ----- employees' machine PIN -----

    public function test_machine_pin_is_normalised_unique_and_searchable(): void
    {
        $dept = Department::factory()->create();
        $this->employee('EMP-0001', '12');

        $form = fn () => Livewire::test('pages::employees.index')
            ->call('create')
            ->set('name', 'Dewi')
            ->set('email', 'dewi'.uniqid().'@mini-hris.test')
            ->set('department_id', (string) $dept->id)
            ->set('position', 'Staff')
            ->set('base_salary', '5000000');

        $form()->set('machine_pin', '0012')->call('save')->assertHasErrors(['machine_pin' => 'unique']);
        $form()->set('machine_pin', '12A')->call('save')->assertHasErrors(['machine_pin' => 'regex']);
        $form()->set('machine_pin', '0042')->call('save')->assertHasNoErrors();

        $this->assertSame('42', Employee::where('name', 'Dewi')->value('machine_pin'));
        $this->assertSame(1, Employee::search('42')->count());
    }

    // ----- the page -----

    public function test_scan_log_upload_through_the_page_shows_the_scan_summary(): void
    {
        $this->employee('EMP-0001', '1');
        $upload = UploadedFile::fake()->createWithContent('attlog.dat', $this->attlog([['1', '2026-11-09 07:45:12'], ['1', '2026-11-09 07:45:14'], ['1', '2026-11-09 17:01:00']]));

        Livewire::test('pages::attendance.index')
            ->set('file', $upload)
            ->call('analyzeImport')
            ->assertHasNoErrors()
            ->assertSee('Fingerprint log: 3 scans become 1 attendance day.')
            ->assertSee('1 scan is not the first or last of the day')
            ->assertSee('07:45')
            ->call('confirmImport')
            ->assertSet('importResult.created', 1)
            ->assertSet('importResult.scans', 3);

        Livewire::test('pages::attendance.index')->set('date', '2026-11-09')->assertSee('3 scans')->assertSee('07:45:14 (not used)');
    }

    public function test_a_photo_renamed_to_dat_gets_a_friendly_error(): void
    {
        Livewire::test('pages::attendance.index')
            ->set('file', UploadedFile::fake()->createWithContent('attlog.dat', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01binary"))
            ->call('analyzeImport')
            ->assertOk()
            ->assertSee('could not be read');
    }

    public function test_sample_log_downloads_and_imports_with_only_the_unknown_pin_rejected(): void
    {
        foreach (range(1, 5) as $i) {
            $this->employee(sprintf('EMP-%04d', $i), (string) $i);
        }

        $response = $this->get(route('attendance.sample-scans'));
        $response->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();
        $this->tempFiles[] = $path;

        $result = $this->sheet()->import($path);

        $this->assertSame(4, $result['created']);
        $this->assertCount(1, $result['errors']);
        $this->assertStringContainsString('PIN 99999', $result['errors'][0]['message']);
        $this->assertSame(1, Attendance::whereNull('clock_out')->count(), 'one person forgot to scan out');
    }
}
