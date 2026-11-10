<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;
use Throwable;

/**
 * Excel/CSV export and import for attendance.
 *
 * Import is how attendance from a fingerprint machine (Solution, Fingerspot, ZKTeco...)
 * gets into an HRIS: the machine exports a file, HR uploads it here. It works in two steps,
 * like real HRIS imports: analyze() checks the file and shows a preview without saving,
 * then commit() saves the valid rows in one transaction.
 */
class AttendanceSpreadsheet
{
    /** Accepted header names per field (English + common Indonesian terms), all lowercased. */
    public const HEADERS = [
        'employee_number' => ['employee number', 'employee no', 'employee_number', 'no karyawan', 'no. karyawan', 'nik', 'nip', 'id karyawan', 'emp no'],
        'date' => ['date', 'tanggal', 'tgl'],
        'clock_in' => ['clock in', 'clock_in', 'jam masuk', 'masuk', 'check in', 'in'],
        'clock_out' => ['clock out', 'clock_out', 'jam pulang', 'jam keluar', 'pulang', 'keluar', 'check out', 'out'],
    ];

    /** Longest range one export may cover. */
    public const MAX_EXPORT_DAYS = 366;

    private const HEADER_STYLE_COLOR = 'E4E4E7';

    /** Write attendance between two dates to an .xlsx file and return its path. */
    public function export(CarbonImmutable $from, CarbonImmutable $to): string
    {
        return $this->writeXlsx(function (XlsxWriter $writer) use ($from, $to) {
            $writer->addRow($this->headerRow(['Employee number', 'Name', 'Department', 'Date', 'Clock in', 'Clock out', 'Hours', 'Late (min)', 'Status']));

            Attendance::with('employee.department')
                ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->orderBy('date')->orderBy('clock_in')
                ->lazy()
                ->each(function (Attendance $a) use ($writer) {
                    $writer->addRow(new Row([
                        // Text from users goes in as plain strings, never formulas (see safeText).
                        $this->safeText($a->employee->employee_number),
                        $this->safeText($a->employee->name),
                        $this->safeText($a->employee->department->name),
                        new StringCell($a->date->toDateString(), null),
                        new StringCell($a->clock_in->format('H:i'), null),
                        new StringCell($a->clock_out?->format('H:i') ?? '', null),
                        Cell::fromValue($a->hoursWorked() ?? ''),
                        Cell::fromValue($a->minutesLate()),
                        new StringCell(match (true) {
                            ! $a->clock_out => 'No clock out',
                            $a->isLate() => 'Late',
                            default => 'On time',
                        }, null),
                    ]));
                });
        }, [1 => 16, 2 => 28, 3 => 26, 4 => 12, 5 => 12, 6 => 12, 7 => 12, 8 => 12, 9 => 14]);
    }

    /** A ready-to-fill import template with two example rows. */
    public function template(): string
    {
        return $this->writeXlsx(function (XlsxWriter $writer) {
            $writer->addRow($this->headerRow(['Employee number', 'Date', 'Clock in', 'Clock out']));

            $sample = Employee::where('is_active', true)->orderBy('employee_number')->value('employee_number') ?? 'EMP-0001';
            $writer->addRow(Row::fromValues([$sample, today()->subWeekday()->toDateString(), '07:52', '17:10']));
            $writer->addRow(Row::fromValues([$sample, today()->toDateString(), '08:14', '']));
        }, [1 => 18, 2 => 14, 3 => 14, 4 => 14]);
    }

    /**
     * Check a file without saving anything.
     *
     * @return array{rows: list<array{row:int, employee_id:int, date:string, clock_in:string, clock_out:?string, replaces:bool}>,
     *               new:int, replace:int, errors:list<array{row:int, message:string}>}
     */
    public function analyze(string $path): array
    {
        $result = ['rows' => [], 'new' => 0, 'replace' => 0, 'errors' => []];

        try {
            $rows = $this->readRows($path);
        } catch (OpenSpoutException|RuntimeException|\ValueError) {
            $result['errors'][] = ['row' => 1, 'message' => 'The file could not be read. Open it in Excel and save it again as .xlsx or .csv.'];

            return $result;
        }

        if ($rows->isEmpty()) {
            $result['errors'][] = ['row' => 1, 'message' => 'The file is empty.'];

            return $result;
        }

        $columns = $this->mapHeader($rows->first());
        $missing = array_diff(['employee_number', 'date', 'clock_in'], array_keys($columns));
        if ($missing) {
            $result['errors'][] = ['row' => 1, 'message' => 'Missing column(s): '.implode(', ', $missing).'. Download the template to see the expected headers.'];

            return $result;
        }

        // One query for all employees instead of one per row.
        $employees = Employee::get(['id', 'employee_number', 'join_date', 'end_date', 'is_active'])
            ->keyBy(fn (Employee $e) => strtoupper($e->employee_number));
        $seen = [];

        // Keys are spreadsheet row numbers; the header is row 1.
        foreach ($rows->slice(1) as $rowNo => $cells) {
            if (collect($cells)->every(fn ($c) => $c === null || $c === '')) {
                continue;   // blank line
            }

            $number = strtoupper(trim((string) ($cells[$columns['employee_number']] ?? '')));
            $employee = $employees->get($number);
            $date = $this->parseDate($cells[$columns['date']] ?? null);
            $in = $this->parseTime($cells[$columns['clock_in']] ?? null);
            $outRaw = isset($columns['clock_out']) ? ($cells[$columns['clock_out']] ?? null) : null;
            $out = $this->parseTime($outRaw);
            $key = $number.'|'.$date?->toDateString();

            $error = match (true) {
                $number === '' => 'Employee number is empty.',
                ! $employee => "Employee {$number} not found.",
                ! $date => 'Date is not valid. Use YYYY-MM-DD or DD/MM/YYYY.',
                $date->isFuture() => 'Date '.$date->toDateString().' is in the future.',
                ! $employee->is_active => "Employee {$number} is inactive.",
                $date->lt($employee->join_date) => "Date is before {$number}'s join date (".$employee->join_date->toDateString().').',
                $employee->end_date && $date->gt($employee->end_date) => "Date is after {$number}'s last working day (".$employee->end_date->toDateString().').',
                ! $in => 'Clock in is empty or not a time. Use HH:MM, e.g. 07:45.',
                $outRaw !== null && $outRaw !== '' && ! $out => 'Clock out is not a time. Use HH:MM, e.g. 17:05.',
                $out && $out <= $in => 'Clock out must be later than clock in.',
                isset($seen[$key]) => "Same employee and date as row {$seen[$key]}.",
                default => null,
            };

            if ($error) {
                $result['errors'][] = ['row' => $rowNo, 'message' => $error];

                continue;
            }

            $seen[$key] = $rowNo;
            $result['rows'][] = [
                'row' => $rowNo,
                'employee_id' => $employee->id,
                'date' => $date->toDateString(),
                'clock_in' => $in,
                'clock_out' => $out,
                'replaces' => false,
            ];
        }

        // Which valid rows would replace an existing record? One query for the whole file.
        if ($result['rows']) {
            $existing = Attendance::query()
                ->whereIn('employee_id', array_unique(array_column($result['rows'], 'employee_id')))
                ->whereIn('date', array_unique(array_column($result['rows'], 'date')))
                ->get(['employee_id', 'date'])
                ->mapWithKeys(fn (Attendance $a) => [$a->employee_id.'|'.$a->date->toDateString() => true]);

            foreach ($result['rows'] as &$row) {
                $row['replaces'] = $existing->has($row['employee_id'].'|'.$row['date']);
                $row['replaces'] ? $result['replace']++ : $result['new']++;
            }
            unset($row);
        }

        return $result;
    }

    /**
     * Save the valid rows from analyze(). All or nothing: one transaction.
     *
     * @param  list<array{employee_id:int, date:string, clock_in:string, clock_out:?string, replaces:bool}>  $rows
     * @return array{created:int, updated:int, skipped:int}
     */
    public function commit(array $rows, bool $skipExisting = false): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        DB::transaction(function () use ($rows, $skipExisting, &$counts) {
            foreach ($rows as $row) {
                if ($row['replaces'] && $skipExisting) {
                    $counts['skipped']++;

                    continue;
                }

                $day = CarbonImmutable::parse($row['date']);
                $record = Attendance::updateOrCreate(
                    ['employee_id' => $row['employee_id'], 'date' => $row['date']],
                    [
                        'clock_in' => $day->setTimeFromTimeString($row['clock_in']),
                        'clock_out' => $row['clock_out'] ? $day->setTimeFromTimeString($row['clock_out']) : null,
                    ],
                );

                $record->wasRecentlyCreated ? $counts['created']++ : $counts['updated']++;
            }
        });

        return $counts;
    }

    /**
     * analyze() + commit() in one call (used by scripts and tests).
     *
     * @return array{created:int, updated:int, skipped:int, errors:list<array{row:int, message:string}>}
     */
    public function import(string $path, bool $skipExisting = false): array
    {
        $analysis = $this->analyze($path);

        return $this->commit($analysis['rows'], $skipExisting) + ['errors' => $analysis['errors']];
    }

    /**
     * User text as a plain string cell. OpenSpout's Cell::fromValue() turns any string that
     * starts with "=" into a live formula, so an employee named =HYPERLINK(...) would run in
     * HR's Excel (formula injection). A StringCell is always stored as text.
     */
    private function safeText(?string $value): StringCell
    {
        return new StringCell((string) $value, null);
    }

    /** @param list<string> $labels */
    private function headerRow(array $labels): Row
    {
        return Row::fromValuesWithStyle($labels, new Style(fontBold: true, backgroundColor: self::HEADER_STYLE_COLOR));
    }

    /**
     * Write an .xlsx under storage/app/tmp and return its path. The file is removed again
     * if writing fails; the controller deletes it after sending.
     *
     * @param  callable(XlsxWriter): void  $fill
     * @param  array<positive-int, float>  $widths  column number (1 = A) => width
     */
    private function writeXlsx(callable $fill, array $widths): string
    {
        $dir = storage_path('app/tmp');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $path = $dir.DIRECTORY_SEPARATOR.Str::uuid().'.xlsx';

        $options = new XlsxOptions;
        foreach ($widths as $column => $width) {
            $options->setColumnWidth($width, $column);
        }

        $writer = new XlsxWriter($options);

        try {
            $writer->openToFile($path);
            $fill($writer);
            $writer->close();
        } catch (Throwable $e) {
            @unlink($path);
            throw $e;
        }

        return $path;
    }

    /**
     * Read the first sheet. The format is decided by the file's content, not its name:
     * an .xlsx file is a ZIP archive and always starts with "PK".
     *
     * @return Collection<int, list<mixed>> rows keyed from 1 (row 1 = header)
     */
    private function readRows(string $path): Collection
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Cannot open the uploaded file.');
        }
        $start = (string) fread($handle, 4096);
        fclose($handle);

        if (str_starts_with($start, "PK\x03\x04")) {
            $reader = new XlsxReader;
        } else {
            // A real CSV is text. Control characters (other than tab/newline) or a NUL byte mean
            // it's some other binary file (a photo, a PDF, an old .xls).
            if (str_contains($start, "\0") || (! mb_check_encoding($start, 'UTF-8') && preg_match('/[\x01-\x08\x0E-\x1F\x7F]/', $start))) {
                throw new RuntimeException('Not a text or Excel file.');
            }
            // Indonesian Excel saves CSV with ';' because ',' is the decimal mark. Detect it.
            $firstLine = strtok($start, "\n") ?: '';
            $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
            $reader = new CsvReader(new CsvOptions(FIELD_DELIMITER: $delimiter));
        }

        $reader->open($path);
        $rows = collect();
        $i = 1;

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[$i++] = $row->toArray();
                }
                break;   // first sheet only
            }
        } finally {
            $reader->close();
        }

        return $rows;
    }

    /**
     * @param  list<mixed>  $header
     * @return array<string, int> field => column index
     */
    private function mapHeader(array $header): array
    {
        $map = [];

        foreach ($header as $i => $label) {
            $label = strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $label)));   // strip a UTF-8 BOM
            foreach (self::HEADERS as $field => $aliases) {
                if (! isset($map[$field]) && in_array($label, $aliases, true)) {
                    $map[$field] = $i;
                }
            }
        }

        return $map;
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->startOfDay();
        }

        // Excel serial date (days since 1899-12-30), e.g. 46330 = 2026-11-04. Shows up when the
        // date cell has no date format applied, which some fingerprint-machine exports do.
        if (is_int($value) || is_float($value) || (is_string($value) && ctype_digit($value) && strlen($value) === 5)) {
            $days = (int) floor((float) $value);

            return $days > 59 && $days < 100000 ? CarbonImmutable::create(1899, 12, 30)->addDays($days)->startOfDay() : null;
        }

        $value = trim((string) $value);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd/m/y', 'Y/m/d'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $value);
                if ($date && $date->format($format) === $value) {
                    return $date;
                }
            } catch (Throwable) {
                // try the next format
            }
        }

        return null;
    }

    /** Returns "HH:MM" or null. Accepts "7:45", "07:45:10", "07.45", Excel time cells and day fractions. */
    private function parseTime(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('H:i');
        }
        if ($value instanceof DateInterval) {
            return sprintf('%02d:%02d', $value->h + $value->d * 24, $value->i);
        }
        if (is_float($value) || is_int($value)) {
            if ($value < 0 || $value >= 1) {
                return null;
            }
            $minutes = (int) round($value * 24 * 60);

            return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
        }

        $value = str_replace('.', ':', trim((string) $value));   // "07.45" is common in Indonesia
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $value, $m)) {
            return sprintf('%02d:%02d', $m[1], $m[2]);
        }

        return null;
    }
}
