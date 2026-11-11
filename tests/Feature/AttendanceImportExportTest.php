<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use App\Services\AttendanceSpreadsheet;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;
use ZipArchive;

class AttendanceImportExportTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> files to delete after each test */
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

    private function tempPath(string $ext): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('hris-test-', true).'.'.$ext;

        return $this->tempFiles[] = $path;
    }

    /** Write rows to a temporary .xlsx file. */
    private function xlsx(array $rows): string
    {
        $path = $this->tempPath('xlsx');
        $writer = new Writer;
        $writer->openToFile($path);
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return $path;
    }

    private function csv(string $content): string
    {
        file_put_contents($path = $this->tempPath('csv'), $content);

        return $path;
    }

    /** @return list<list<mixed>> */
    private function readXlsx(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        return $rows;
    }

    private function employee(string $number, array $attributes = []): Employee
    {
        return Employee::factory()->create($attributes + ['employee_number' => $number, 'join_date' => '2025-01-01']);
    }

    // ----- export -----

    public function test_export_downloads_an_excel_file_with_the_days_attendance(): void
    {
        $e = $this->employee('EMP-0007', ['name' => 'Rina Pratiwi']);
        Attendance::factory()->create(['employee_id' => $e->id, 'date' => '2026-11-09', 'clock_in' => '2026-11-09 08:25', 'clock_out' => '2026-11-09 17:10']);
        Attendance::factory()->create(['date' => '2026-11-05', 'clock_in' => '2026-11-05 07:50']);   // outside range

        $response = $this->get(route('attendance.export', ['from' => '2026-11-09', 'to' => '2026-11-09']));

        $response->assertOk()->assertDownload('attendance-2026-11-09.xlsx');
        $this->tempFiles[] = $path = $response->getFile()->getPathname();
        $rows = $this->readXlsx($path);

        $this->assertCount(2, $rows);   // header + 1 row
        $this->assertSame(['EMP-0007', 'Rina Pratiwi'], array_slice($rows[1], 0, 2));
        $this->assertSame(['2026-11-09', '08:25', '17:10'], array_slice($rows[1], 3, 3));
        $this->assertSame(25, (int) $rows[1][7]);
        $this->assertSame('Late', $rows[1][8]);
        $this->assertStringStartsWith(
            str_replace('\\', '/', storage_path('app/tmp')),
            str_replace('\\', '/', $path),
        );
    }

    public function test_export_never_writes_user_text_as_a_formula(): void
    {
        // Formula injection: a name like this must come out as plain text, not a live formula.
        $e = Employee::factory()->create(['name' => '=HYPERLINK("http://evil.test","click")', 'join_date' => '2025-01-01']);
        Attendance::factory()->create(['employee_id' => $e->id, 'date' => '2026-11-09', 'clock_in' => '2026-11-09 07:55']);

        $response = $this->get(route('attendance.export', ['from' => '2026-11-09', 'to' => '2026-11-09']));
        $this->tempFiles[] = $path = $response->getFile()->getPathname();

        $zip = new ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringNotContainsString('<f>', $xml);
        $this->assertStringContainsString('HYPERLINK', $xml);   // still there, as text
    }

    public function test_export_rejects_bad_or_huge_ranges(): void
    {
        foreach ([
            ['from' => 'garbage'],
            ['from' => '2026-11-09', 'to' => '2026-11-01'],          // to before from
            ['from' => '2026-11-09', 'to' => '2026-12-31'],          // future
            ['from' => '2024-01-01', 'to' => '2026-11-09'],          // more than 366 days
        ] as $query) {
            $this->get(route('attendance.export', $query))
                ->assertRedirect(route('attendance.index'))
                ->assertSessionHas('export_error');
        }
    }

    public function test_template_can_be_downloaded_and_imported_back(): void
    {
        $this->employee('EMP-0001');

        $response = $this->get(route('attendance.template'));
        $response->assertOk()->assertDownload('attendance-import-template.xlsx');
        $this->tempFiles[] = $path = $response->getFile()->getPathname();

        $result = $this->sheet()->import($path);

        $this->assertSame([], $result['errors']);
        $this->assertSame(2, $result['created']);
    }

    // ----- import: analyze + commit -----

    public function test_analyze_previews_without_saving(): void
    {
        $a = $this->employee('EMP-0001');
        $b = $this->employee('EMP-0002');
        Attendance::factory()->create(['employee_id' => $b->id, 'date' => '2026-11-09', 'clock_in' => '2026-11-09 09:00', 'clock_out' => null]);

        $file = $this->xlsx([
            ['Employee number', 'Date', 'Clock in', 'Clock out'],
            ['EMP-0001', '2026-11-09', '07:45', '17:05'],
            ['emp-0002', '2026-11-09', '08:10', '17:30'],   // lowercase number, already exists
            ['EMP-0404', '2026-11-09', '08:10', '17:30'],
        ]);

        $analysis = $this->sheet()->analyze($file);

        $this->assertSame(1, $analysis['new']);
        $this->assertSame(1, $analysis['replace']);
        $this->assertCount(1, $analysis['errors']);
        $this->assertSame(1, Attendance::count(), 'analyze() must not save anything');
    }

    public function test_commit_creates_and_replaces_rows(): void
    {
        $a = $this->employee('EMP-0001');
        $b = $this->employee('EMP-0002');
        Attendance::factory()->create(['employee_id' => $b->id, 'date' => '2026-11-09', 'clock_in' => '2026-11-09 09:00', 'clock_out' => null]);

        $file = $this->xlsx([
            ['Employee number', 'Date', 'Clock in', 'Clock out'],
            ['EMP-0001', '2026-11-09', '07:45', '17:05'],
            ['emp-0002', '2026-11-09', '08:10', '17:30'],
        ]);

        $result = $this->sheet()->import($file);

        $this->assertSame(['created' => 1, 'updated' => 1, 'skipped' => 0, 'scans' => 0, 'errors' => []], $result);
        $rowA = Attendance::where('employee_id', $a->id)->first();
        $this->assertSame('2026-11-09 07:45', $rowA->clock_in->format('Y-m-d H:i'));
        $this->assertSame('2026-11-09 17:05', $rowA->clock_out->format('Y-m-d H:i'));
        $this->assertSame('08:10', Attendance::where('employee_id', $b->id)->first()->clock_in->format('H:i'));
        $this->assertSame(1, Attendance::where('employee_id', $b->id)->count());
    }

    public function test_commit_can_keep_existing_rows(): void
    {
        $b = $this->employee('EMP-0002');
        Attendance::factory()->create(['employee_id' => $b->id, 'date' => '2026-11-09', 'clock_in' => '2026-11-09 07:31', 'clock_out' => null]);

        $file = $this->xlsx([['Employee number', 'Date', 'Clock in'], ['EMP-0002', '2026-11-09', '09:59']]);

        $result = $this->sheet()->import($file, skipExisting: true);

        $this->assertSame(1, $result['skipped']);
        $this->assertSame('07:31', Attendance::first()->clock_in->format('H:i'));
    }

    public function test_import_indonesian_csv_with_semicolons(): void
    {
        $e = $this->employee('EMP-0003');

        // How Excel set to Indonesian saves CSV: ';' separator, dd/mm/yyyy, 07.45 times, a BOM.
        $file = $this->csv("\xEF\xBB\xBFNo Karyawan;Tanggal;Jam Masuk;Jam Pulang\nEMP-0003;06/11/2026;07.45;16.58\nEMP-0003;07/11/2026;8:02;\n");

        $result = $this->sheet()->import($file);

        $this->assertSame([], $result['errors']);
        $this->assertSame(2, $result['created']);
        $first = Attendance::where('employee_id', $e->id)->where('date', '2026-11-06')->first();
        $this->assertSame('07:45', $first->clock_in->format('H:i'));
        $this->assertSame('16:58', $first->clock_out->format('H:i'));
        $this->assertNull(Attendance::where('date', '2026-11-07')->first()->clock_out);
    }

    public function test_bad_rows_are_skipped_and_reported_with_row_numbers(): void
    {
        $this->employee('EMP-0001');
        $this->employee('EMP-0002', ['end_date' => '2026-11-08']);
        $this->employee('EMP-0003', ['join_date' => '2026-11-01']);
        $this->employee('EMP-0004', ['end_date' => '2026-11-03']);

        $file = $this->xlsx([
            ['Employee number', 'Date', 'Clock in', 'Clock out'],
            ['EMP-0001', '2026-11-09', '07:45', '17:05'],   // row 2 ok
            ['EMP-0099', '2026-11-09', '07:45', '17:05'],   // row 3 unknown employee
            ['EMP-0001', '31/02/2026', '07:45', ''],        // row 4 impossible date
            ['EMP-0001', '2026-11-08', 'pagi', ''],         // row 5 not a time
            ['EMP-0001', '2026-11-07', '17:00', '08:00'],   // row 6 out before in
            ['EMP-0001', '2026-12-01', '07:45', ''],        // row 7 future
            ['EMP-0001', '2026-11-09', '07:50', ''],        // row 8 duplicate of row 2
            ['', '2026-11-09', '07:50', ''],                // row 9 empty number
            ['EMP-0002', '2026-11-09', '07:50', ''],        // row 10 left the day before
            ['EMP-0003', '2026-10-30', '07:50', ''],        // row 11 before join date
            ['EMP-0004', '2026-11-05', '07:50', ''],        // row 12 after last working day
        ]);

        $result = $this->sheet()->import($file);

        $this->assertSame(1, $result['created']);
        $this->assertSame([3, 4, 5, 6, 7, 8, 9, 10, 11, 12], array_column($result['errors'], 'row'));
        $messages = array_column($result['errors'], 'message');
        $this->assertStringContainsString('EMP-0099 not found', $messages[0]);
        $this->assertStringContainsString('row 2', $messages[5]);
        $this->assertStringContainsString('EMP-0002\'s last working day', $messages[7]);
        $this->assertStringContainsString('join date', $messages[8]);
        $this->assertStringContainsString('last working day', $messages[9]);
        $this->assertSame(1, Attendance::count());
    }

    public function test_import_real_excel_date_and_time_cells(): void
    {
        $e = $this->employee('EMP-0005');
        $file = $this->xlsx([
            ['Employee number', 'Date', 'Clock in', 'Clock out'],
            ['EMP-0005', new DateTimeImmutable('2026-11-04'), new DateTimeImmutable('1899-12-30 07:41'), 0.71875],   // 0.71875 day = 17:15
        ]);

        $result = $this->sheet()->import($file);

        $this->assertSame([], $result['errors']);
        $row = Attendance::where('employee_id', $e->id)->first();
        $this->assertSame('2026-11-04 07:41', $row->clock_in->format('Y-m-d H:i'));
        $this->assertSame('17:15', $row->clock_out->format('H:i'));

        // Same kind of date as a plain Excel serial number.
        $serial = $this->xlsx([['Employee number', 'Date', 'Clock in'], ['EMP-0005', 46329, '07:30']]);
        $this->assertSame([], $this->sheet()->import($serial)['errors']);
        $this->assertNotNull(Attendance::where('date', '2026-11-03')->first());
    }

    public function test_missing_required_column_is_reported(): void
    {
        $file = $this->xlsx([['Employee number', 'Clock in'], ['EMP-0001', '07:45']]);

        $result = $this->sheet()->import($file);

        $this->assertSame(0, $result['created']);
        $this->assertStringContainsString('Missing column(s): date', $result['errors'][0]['message']);
    }

    public function test_file_type_comes_from_the_content_not_the_name(): void
    {
        $this->employee('EMP-0001');

        // A CSV saved with an .xlsx name, and an .xlsx saved with a .csv name: both still work.
        $csvAsXlsx = $this->tempPath('xlsx');
        file_put_contents($csvAsXlsx, "Employee number,Date,Clock in\nEMP-0001,2026-11-06,07:40\n");
        $this->assertSame(1, $this->sheet()->import($csvAsXlsx)['created']);

        $xlsx = $this->xlsx([['Employee number', 'Date', 'Clock in'], ['EMP-0001', '2026-11-05', '07:40']]);
        rename($xlsx, $xlsxAsCsv = $this->tempPath('csv'));
        $this->assertSame(1, $this->sheet()->import($xlsxAsCsv)['created']);
    }

    public function test_corrupt_files_get_a_friendly_error_instead_of_a_crash(): void
    {
        $broken = $this->tempPath('xlsx');
        file_put_contents($broken, "PK\x03\x04this is not really a zip file");
        $binary = $this->tempPath('csv');
        file_put_contents($binary, random_bytes(64)."\xFF\xFE\x00\x81");

        foreach ([$broken, $binary] as $file) {
            $result = $this->sheet()->analyze($file);
            $this->assertSame(0, $result['new']);
            $this->assertStringContainsString('could not be read', $result['errors'][0]['message']);
        }
    }

    // ----- the page -----

    public function test_upload_preview_then_confirm_through_the_page(): void
    {
        $this->employee('EMP-0001');
        $upload = UploadedFile::fake()->createWithContent('mesin-absensi.csv', "Employee number,Date,Clock in,Clock out\nEMP-0001,2026-11-09,07:40,17:00\nEMP-0404,2026-11-09,07:40,17:00\n");

        $page = Livewire::test('pages::attendance.index')
            ->set('file', $upload)
            ->call('analyzeImport')
            ->assertHasNoErrors()
            ->assertSet('preview.new', 1)
            ->assertSee('EMP-0404 not found');

        $this->assertSame(0, Attendance::count(), 'nothing is saved before Confirm');

        $page->call('confirmImport')->assertSet('importResult.created', 1)->assertSet('preview', null);
        $this->assertSame(1, Attendance::count());
    }

    public function test_preview_cannot_be_changed_from_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);   // #[Locked]

        Livewire::test('pages::attendance.index')->set('preview', ['new' => 999]);
    }

    public function test_upload_rejects_other_file_types(): void
    {
        Livewire::test('pages::attendance.index')
            ->set('file', UploadedFile::fake()->create('photo.jpg', 10, 'image/jpeg'))
            ->call('analyzeImport')
            ->assertHasErrors('file');
    }
}
