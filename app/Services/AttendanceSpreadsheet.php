<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendancePunch;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Common\Exception\OpenSpoutException;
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
 *
 * @phpstan-type ImportRow array{row:int, employee_id:int, employee_number:string, date:string, clock_in:string, clock_out:?string,
 *     replaces:bool, scan_count?:int, punches?: list<array{at:string, state:?int}>}
 */
class AttendanceSpreadsheet
{
    public function __construct(private SpreadsheetReader $reader, private ScanLogImport $scans) {}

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
    /**
     * A small fingerprint log in ZKTeco attlog.dat format (no header, tab separated:
     * PIN, date time, state, verify, work code, reserved, reserved), for trying the scan import.
     * It has double taps, one person who forgot to scan out, and one unknown PIN (99999).
     */
    public function sampleScanLog(): string
    {
        $day = today()->subWeekday();
        $lines = [];
        $people = Employee::employedOn($day)->whereNotNull('machine_pin')->orderBy('employee_number')->limit(4)->pluck('machine_pin')->all();

        foreach (array_values($people) as $i => $pin) {
            $in = $day->setTime(7, 41 + $i * 7, 12);
            $lines[] = [$pin, $in, 0];
            if ($i === 0) {
                $lines[] = [$pin, $in->addSeconds(3), 0];   // double tap
            }
            if ($i !== 2) {                                 // #3 forgot to scan out
                $lines[] = [$pin, $day->setTime(17, 2 + $i * 4, 40), 1];
            }
        }
        $lines[] = ['99999', $day->setTime(7, 58, 1), 0];

        usort($lines, fn ($a, $b) => $a[1] <=> $b[1]);

        $path = $this->reader->tempPath('txt');
        file_put_contents($path, implode('', array_map(fn ($l) => "{$l[0]}\t{$l[1]->format('Y-m-d H:i:s')}\t{$l[2]}\t1\t0\t0\t0\n", $lines)));

        return $path;
    }

    public function template(): string
    {
        return $this->writeXlsx(function (XlsxWriter $writer) {
            $writer->addRow($this->headerRow(['Employee number', 'Date', 'Clock in', 'Clock out']));

            // The sample employee must have been employed on both sample days, or the template
            // would fail its own import.
            $first = today()->subWeekday();
            $sample = Employee::employedOn($first)->orderBy('employee_number')->value('employee_number') ?? 'EMP-0001';
            $writer->addRow(Row::fromValues([$sample, $first->toDateString(), '07:52', '17:10']));
            $writer->addRow(Row::fromValues([$sample, today()->toDateString(), '07:14', '']));
        }, [1 => 18, 2 => 14, 3 => 14, 4 => 14]);
    }

    /**
     * Check a file without saving anything.
     *
     * @return array{rows: list<ImportRow>,
     *               new:int, replace:int, errors:list<array{row:int, message:string}>, from:?string, to:?string, hash:?string,
     *               layout:string, scans:int, known_scans:int, unused_scans:int}
     */
    public function analyze(string $path): array
    {
        $result = ['layout' => 'daily', 'rows' => [], 'new' => 0, 'replace' => 0, 'errors' => [], 'from' => null, 'to' => null, 'hash' => null,
            'scans' => 0, 'known_scans' => 0, 'unused_scans' => 0];

        try {
            $result['hash'] = hash_file('sha256', $path) ?: null;
            $rows = $this->reader->readRows($path);
        } catch (OpenSpoutException|RuntimeException|\ValueError) {
            $result['errors'][] = ['row' => 1, 'message' => 'The file could not be read. Open it in Excel and save it again as .xlsx or .csv.'];

            return $result;
        }

        if ($rows->isEmpty()) {
            $result['errors'][] = ['row' => 1, 'message' => 'The file is empty.'];

            return $result;
        }

        $columns = $this->reader->mapHeader($rows->first(), self::HEADERS);
        $missing = array_diff(['employee_number', 'date', 'clock_in'], array_keys($columns));

        if (! $missing) {
            // One row per employee per day (the template, or a summary export).
            $result = array_merge($result, $this->analyzeDaily($rows, $columns));
        } elseif ($layout = $this->scans->layout($rows)) {
            // One row per scan, straight from the fingerprint machine.
            $result = array_merge($result, $this->scans->analyze($rows, $layout));
        } else {
            $result['errors'][] = ['row' => 1, 'message' => 'Missing column(s): '.implode(', ', $missing).'. Download the template to see the expected headers, '
                .'or upload a fingerprint machine log (one row per scan, with a PIN and a date/time column).'];

            return $result;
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

            // The date range lets HR spot a wrong date order (e.g. a US file read as day/month).
            $dates = array_column($result['rows'], 'date');
            $result['from'] = min($dates);
            $result['to'] = max($dates);
        }

        return $result;
    }

    /**
     * Day-per-row file: Employee number, Date, Clock in, (Clock out).
     *
     * @param  Collection<int, list<mixed>>  $rows
     * @param  array<string, int>  $columns
     * @return array{rows: list<ImportRow>, errors: list<array{row:int, message:string}>}
     */
    private function analyzeDaily(Collection $rows, array $columns): array
    {
        $valid = [];
        $errors = [];

        // One query for all employees instead of one per row.
        $employees = Employee::get(['id', 'employee_number', 'join_date', 'end_date'])
            ->keyBy(fn (Employee $e) => strtoupper($e->employee_number));
        $seen = [];

        // Keys are spreadsheet row numbers; the header is row 1.
        foreach ($rows->slice(1) as $rowNo => $cells) {
            $cells = array_map($this->reader->cleanCell(...), $cells);

            if (collect($cells)->every(fn ($c) => $c === null || $c === '')) {
                continue;   // blank line
            }

            $number = strtoupper((string) ($cells[$columns['employee_number']] ?? ''));
            $employee = $employees->get($number);
            $date = $this->reader->parseDate($cells[$columns['date']] ?? null);
            $in = $this->reader->parseTime($cells[$columns['clock_in']] ?? null);
            $outRaw = isset($columns['clock_out']) ? ($cells[$columns['clock_out']] ?? null) : null;
            $out = $this->reader->parseTime($outRaw);
            $key = $number.'|'.$date?->toDateString();
            $shown = mb_substr($number, 0, 30);   // never echo a whole cell back into the page

            // Employment is checked by dates only, so a resigned employee's past days can still
            // be imported (normal month-end backfill after a resignation).
            $error = match (true) {
                $number === '' => 'Employee number is empty.',
                ! $employee => "Employee {$shown} not found.",
                ! $date => 'Date is not valid. Use YYYY-MM-DD or DD/MM/YYYY.',
                $date->isFuture() => 'Date '.$date->toDateString().' is in the future.',
                $date->lt($employee->join_date) => "Date is before {$shown}'s join date (".$employee->join_date->toDateString().').',
                $employee->end_date && $date->gt($employee->end_date) => "Date is after {$shown}'s last working day (".$employee->end_date->toDateString().').',
                ! $in => 'Clock in is empty or not a time. Use HH:MM, e.g. 07:45.',
                $outRaw !== null && $outRaw !== '' && ! $out => 'Clock out is not a time. Use HH:MM, e.g. 17:05.',
                $out && $out <= $in => 'Clock out must be later than clock in.',
                $date->isToday() && ($in > now()->format('H:i') || ($out && $out > now()->format('H:i'))) => 'A time today is later than now.',
                isset($seen[$key]) => "Same employee and date as row {$seen[$key]}.",
                default => null,
            };

            if ($error) {
                $errors[] = ['row' => $rowNo, 'message' => $error];

                continue;
            }

            $seen[$key] = $rowNo;
            $valid[] = [
                'row' => $rowNo,
                'employee_id' => $employee->id,
                'employee_number' => $employee->employee_number,
                'date' => $date->toDateString(),
                'clock_in' => $in,
                'clock_out' => $out,
                'replaces' => false,
            ];
        }

        return ['rows' => $valid, 'errors' => $errors];
    }

    /**
     * Save the valid rows from analyze(). All or nothing: one transaction.
     *
     * createOrFirst() inserts first and only reads the existing row if the unique
     * (employee_id, date) index refuses. A clock-in that happens while the import runs
     * can't crash it, and "keep existing" also protects rows created after the preview.
     *
     * Rows from a fingerprint log also carry their raw scans ('punches'). Those are always
     * stored (re-importing the same scan is ignored), then linked to the day's attendance.
     *
     * @param  list<array{employee_id:int, date:string, clock_in:string, clock_out:?string, punches?: list<array{at:string, state:?int}>}>  $rows
     * @return array{created:int, updated:int, skipped:int, scans:int}
     */
    public function commit(array $rows, bool $skipExisting = false): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'scans' => 0];

        DB::transaction(function () use ($rows, $skipExisting, &$counts) {
            foreach ($rows as $row) {
                $day = CarbonImmutable::parse($row['date']);
                $values = [
                    'clock_in' => $day->setTimeFromTimeString($row['clock_in']),
                    'clock_out' => $row['clock_out'] ? $day->setTimeFromTimeString($row['clock_out']) : null,
                ];

                $record = Attendance::createOrFirst(['employee_id' => $row['employee_id'], 'date' => $row['date']], $values);

                $kept = false;
                if ($record->wasRecentlyCreated) {
                    $counts['created']++;
                } elseif ($skipExisting) {
                    $counts['skipped']++;
                    $kept = true;
                } else {
                    $record->update($values);
                    $counts['updated']++;
                }

                if (isset($row['punches'])) {
                    $counts['scans'] += $this->storePunches($record, $row['punches'], $kept);
                } elseif (! $kept && ! $record->wasRecentlyCreated) {
                    // Times typed in a day-per-row file replaced the scan-based times.
                    AttendancePunch::where('attendance_id', $record->id)->update(['is_used' => false]);
                }
            }
        });

        return $counts;
    }

    /**
     * Save new scans and link all of the day's scans to its attendance row. The two that became
     * the clock in and clock out are marked as used; the rest stay as raw data.
     * When an existing record was kept as it was, no scan is marked as used.
     *
     * @param  list<array{at:string, state:?int}>  $punches
     */
    private function storePunches(Attendance $record, array $punches, bool $kept): int
    {
        $now = now();
        $inserted = AttendancePunch::insertOrIgnore(array_map(fn (array $p) => [
            'employee_id' => $record->employee_id,
            'work_date' => $record->date->toDateString(),
            'punched_at' => $p['at'],
            'state' => $p['state'],
            'source' => 'import',
            'is_used' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ], $punches));

        $day = AttendancePunch::where('employee_id', $record->employee_id)->where('work_date', $record->date->toDateString());
        (clone $day)->update(['attendance_id' => $record->id, 'is_used' => false]);

        if (! $kept) {
            $used = array_filter([$record->clock_in->format('Y-m-d H:i:s'), $record->clock_out?->format('Y-m-d H:i:s')]);
            (clone $day)->whereIn('punched_at', $used)->update(['is_used' => true]);
        }

        return $inserted;
    }

    /**
     * analyze() + commit() in one call (used by scripts and tests).
     *
     * @return array{created:int, updated:int, skipped:int, scans:int, errors:list<array{row:int, message:string}>}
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
        $path = $this->reader->tempPath('xlsx');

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
}
