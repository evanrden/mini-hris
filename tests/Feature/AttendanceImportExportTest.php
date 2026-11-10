<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use App\Services\AttendanceSpreadsheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class AttendanceImportExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->travelTo(now()->setDate(2026, 11, 10)->setTime(12, 0));
    }

    /** Write rows to a temporary .xlsx file. */
    private function xlsx(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'test').'.xlsx';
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
        $path = tempnam(sys_get_temp_dir(), 'test').'.csv';
        file_put_contents($path, $content);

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

    public function test_export_downloads_an_excel_file_with_the_days_attendance(): void
    {
        $e = Employee::factory()->create(['employee_number' => 'EMP-0007', 'name' => 'Rina Pratiwi']);
        Attendance::factory()->create([
            'employee_id' => $e->id, 'date' => '2026-11-09',
            'clock_in' => '2026-11-09 08:25', 'clock_out' => '2026-11-09 17:10',
        ]);
        Attendance::factory()->create(['date' => '2026-11-05', 'clock_in' => '2026-11-05 07:50']);   // outside range

        $response = $this->get(route('attendance.export', ['from' => '2026-11-09', 'to' => '2026-11-09']));

        $response->assertOk()->assertDownload('attendance-2026-11-09.xlsx');
        $rows = $this->readXlsx($response->getFile()->getPathname());

        $this->assertCount(2, $rows);   // header + 1 row
        $this->assertSame(['EMP-0007', 'Rina Pratiwi'], array_slice($rows[1], 0, 2));
        $this->assertSame(['2026-11-09', '08:25', '17:10'], array_slice($rows[1], 3, 3));
        $this->assertSame(25, (int) $rows[1][7]);
        $this->assertSame('Late', $rows[1][8]);
    }

    public function test_template_can_be_downloaded_and_imported_back(): void
    {
        Employee::factory()->create(['employee_number' => 'EMP-0001']);

        $response = $this->get(route('attendance.template'));
        $response->assertOk()->assertDownload('attendance-import-template.xlsx');

        $result = app(AttendanceSpreadsheet::class)->import($response->getFile()->getPathname(), 'xlsx');

        $this->assertSame([], $result['errors']);
        $this->assertSame(2, $result['created']);
    }

    public function test_import_xlsx_creates_and_updates_rows(): void
    {
        $a = Employee::factory()->create(['employee_number' => 'EMP-0001']);
        $b = Employee::factory()->create(['employee_number' => 'EMP-0002']);
        Attendance::factory()->create(['employee_id' => $b->id, 'date' => '2026-11-09', 'clock_in' => '2026-11-09 09:00', 'clock_out' => null]);

        $file = $this->xlsx([
            ['Employee number', 'Date', 'Clock in', 'Clock out'],
            ['EMP-0001', '2026-11-09', '07:45', '17:05'],
            ['emp-0002', '2026-11-09', '08:10', '17:30'],   // lowercase number, existing row -> update
        ]);

        $result = app(AttendanceSpreadsheet::class)->import($file, 'xlsx');

        $this->assertSame(['created' => 1, 'updated' => 1, 'errors' => []], $result);

        $rowA = Attendance::where('employee_id', $a->id)->first();
        $this->assertSame('2026-11-09 07:45', $rowA->clock_in->format('Y-m-d H:i'));
        $this->assertSame('2026-11-09 17:05', $rowA->clock_out->format('Y-m-d H:i'));

        $rowB = Attendance::where('employee_id', $b->id)->first();
        $this->assertSame('08:10', $rowB->clock_in->format('H:i'));
        $this->assertSame('17:30', $rowB->clock_out->format('H:i'));
        $this->assertSame(1, Attendance::where('employee_id', $b->id)->count());
    }

    public function test_import_indonesian_csv_with_semicolons(): void
    {
        $e = Employee::factory()->create(['employee_number' => 'EMP-0003']);

        // How Excel set to Indonesian saves CSV: ';' separator, dd/mm/yyyy, 07.45 times, a BOM.
        $file = $this->csv("\xEF\xBB\xBFNo Karyawan;Tanggal;Jam Masuk;Jam Pulang\nEMP-0003;06/11/2026;07.45;16.58\nEMP-0003;07/11/2026;8:02;\n");

        $result = app(AttendanceSpreadsheet::class)->import($file, 'csv');

        $this->assertSame([], $result['errors']);
        $this->assertSame(2, $result['created']);

        $first = Attendance::where('employee_id', $e->id)->whereDate('date', '2026-11-06')->first();
        $this->assertSame('07:45', $first->clock_in->format('H:i'));
        $this->assertSame('16:58', $first->clock_out->format('H:i'));
        $this->assertNull(Attendance::whereDate('date', '2026-11-07')->first()->clock_out);
    }

    public function test_bad_rows_are_skipped_and_reported_with_row_numbers(): void
    {
        Employee::factory()->create(['employee_number' => 'EMP-0001']);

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
        ]);

        $result = app(AttendanceSpreadsheet::class)->import($file, 'xlsx');

        $this->assertSame(1, $result['created']);
        $this->assertSame([3, 4, 5, 6, 7, 8, 9], array_column($result['errors'], 'row'));
        $this->assertStringContainsString('EMP-0099 not found', $result['errors'][0]['message']);
        $this->assertStringContainsString('row 2', $result['errors'][5]['message']);
        $this->assertSame(1, Attendance::count());
    }

    public function test_import_real_excel_date_and_time_cells(): void
    {
        $e = Employee::factory()->create(['employee_number' => 'EMP-0005']);
        $file = $this->xlsx([
            ['Employee number', 'Date', 'Clock in', 'Clock out'],
            ['EMP-0005', new \DateTimeImmutable('2026-11-04'), new \DateTimeImmutable('1899-12-30 07:41'), 0.71875],   // 0.71875 day = 17:15
        ]);

        $result = app(AttendanceSpreadsheet::class)->import($file, 'xlsx');

        $this->assertSame([], $result['errors']);
        $row = Attendance::where('employee_id', $e->id)->first();
        $this->assertSame('2026-11-04 07:41', $row->clock_in->format('Y-m-d H:i'));
        $this->assertSame('17:15', $row->clock_out->format('H:i'));

        // Same date as a plain Excel serial number.
        $serial = $this->xlsx([['Employee number', 'Date', 'Clock in'], ['EMP-0005', 46329, '07:30']]);
        $result = app(AttendanceSpreadsheet::class)->import($serial, 'xlsx');
        $this->assertSame([], $result['errors']);
        $this->assertNotNull(Attendance::whereDate('date', '2026-11-03')->first());
    }

    public function test_missing_required_column_is_reported(): void
    {
        $file = $this->xlsx([['Employee number', 'Clock in'], ['EMP-0001', '07:45']]);

        $result = app(AttendanceSpreadsheet::class)->import($file, 'xlsx');

        $this->assertSame(0, $result['created']);
        $this->assertStringContainsString('Missing column(s): date', $result['errors'][0]['message']);
    }

    public function test_upload_through_the_attendance_page(): void
    {
        Employee::factory()->create(['employee_number' => 'EMP-0001']);
        $upload = UploadedFile::fake()->createWithContent('mesin-absensi.csv', "Employee number,Date,Clock in,Clock out\nEMP-0001,2026-11-09,07:40,17:00\nEMP-0404,2026-11-09,07:40,17:00\n");

        Livewire::test('pages::attendance.index')
            ->set('file', $upload)
            ->call('import')
            ->assertHasNoErrors()
            ->assertSet('importResult.created', 1)
            ->assertSee('EMP-0404 not found');

        $this->assertSame(1, Attendance::count());
    }

    public function test_upload_rejects_other_file_types(): void
    {
        Livewire::test('pages::attendance.index')
            ->set('file', UploadedFile::fake()->create('photo.jpg', 10, 'image/jpeg'))
            ->call('import')
            ->assertHasErrors('file');
    }
}
