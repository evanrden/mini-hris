<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Support\PunchPairing;
use App\Support\WorkTime;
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

    /**
     * Longest range one export may cover. HR exports per payroll month; a month for 1,000
     * employees takes about 10 seconds. A whole year would pass the web time limit, so longer
     * exports need a background job (planned with the queue in a later step).
     */
    public const MAX_EXPORT_DAYS = 31;

    private const HEADER_STYLE_COLOR = 'E4E4E7';

    /**
     * Write attendance between two dates to an .xlsx file and return its path.
     *
     * Reads plain rows (no models) in one streamed query and works out late minutes and hours with the
     * integer rules in WorkTime: a month for 1,000 employees is ~20,000 rows, and building a
     * model plus Carbon objects for each row made that take 16 seconds.
     */
    public function export(CarbonImmutable $from, CarbonImmutable $to): string
    {
        return $this->writeXlsx(function (XlsxWriter $writer) use ($from, $to) {
            /** @var array<string, array{working: bool, start: int|false, tolerance: int}> $rules */
            $rules = [];
            $writer->addRow($this->headerRow(['Employee number', 'Name', 'Department', 'Date', 'Clock in', 'Clock out', 'Hours', 'Late (min)', 'Status']));

            DB::table('attendances as a')
                ->join('employees as e', 'e.id', '=', 'a.employee_id')
                ->join('departments as d', 'd.id', '=', 'e.department_id')
                ->whereBetween('a.date', [$from->toDateString(), $to->toDateString()])
                ->orderBy('a.date')->orderBy('a.clock_in')->orderBy('a.id')
                ->select(['a.id', 'a.date', 'a.clock_in', 'a.clock_out', 'e.employee_number', 'e.name', 'd.name as department'])
                // One streamed query. chunk() would re-run the query with a growing OFFSET for
                // every 2,000 rows, which gets slower and slower on big ranges.
                ->cursor()
                ->each(function (object $r) use ($writer, &$rules) {
                    $date = substr((string) $r->date, 0, 10);
                    $in = (string) $r->clock_in;
                    $out = $r->clock_out === null ? null : (string) $r->clock_out;
                    // The day's rules once per date (rows come sorted by date), not per row.
                    $rules[$date] ??= WorkTime::dayRules($date);
                    $late = WorkTime::lateFromRules($rules[$date], $in);
                    $hours = WorkTime::hoursWorked($in, $out);

                    $writer->addRow(new Row([
                        // Text from users goes in as plain strings, never formulas (see safeText).
                        $this->safeText($r->employee_number),
                        $this->safeText($r->name),
                        $this->safeText($r->department),
                        new StringCell($date, null),
                        new StringCell(substr($in, 11, 5), null),
                        new StringCell($out ? substr($out, 11, 5) : '', null),
                        Cell::fromValue($hours ?? ''),
                        Cell::fromValue($late),
                        new StringCell(match (true) {
                            $out === null => 'No clock out',
                            $late > 0 => 'Late',
                            default => 'On time',
                        }, null),
                    ]));
                });
        }, [1 => 16, 2 => 28, 3 => 26, 4 => 12, 5 => 12, 6 => 12, 7 => 12, 8 => 12, 9 => 14]);
    }

    /**
     * The monthly recap as Excel, in the layout HR uses for payroll: one row per employee,
     * a column per day (1-31) with the daily code, then the totals and a legend.
     *
     * @param  array{month: CarbonImmutable, until: ?CarbonImmutable, days: list<array{day: int, date: string, working: bool, counted: bool}>, rows: list<array<string, mixed>>}  $recap  from MonthlyRecap::forMonth()
     */
    public function exportRecap(array $recap): string
    {
        $days = array_column($recap['days'], 'day');
        $widths = [1 => 14.0, 2 => 28.0, 3 => 22.0];
        foreach (array_keys($days) as $i) {
            $widths[4 + $i] = 4.0;
        }
        foreach (range(4 + count($days), 16 + count($days)) as $column) {
            $widths[$column] = 11.0;
        }

        return $this->writeXlsx(function (XlsxWriter $writer) use ($recap, $days) {
            $title = 'Attendance recap '.$recap['month']->translatedFormat('F Y')
                .($recap['until'] ? ' (counted up to '.$recap['until']->translatedFormat('d M Y').')' : ' (nothing counted yet)');
            $writer->addRow(Row::fromValuesWithStyle([$title], new Style(fontBold: true)));

            $writer->addRow($this->headerRow([
                'Employee number', 'Name', 'Department', ...array_map('strval', $days),
                'Work days', 'Present (H)', 'Late (T)', 'Late (min)', 'Absent (A)', 'Leave (C)', 'Sick (S)', 'Permission (I)', 'Day off worked (L)', 'No clock out', 'Hours', 'Overtime (h)', 'Rate %',
            ]));

            foreach ($recap['rows'] as $r) {
                $writer->addRow(new Row([
                    $this->safeText($r['employee']->employee_number),
                    $this->safeText($r['employee']->name),
                    $this->safeText($r['employee']->department?->name),
                    ...array_map(fn (int $day) => new StringCell($r['codes'][$day] ?? '', null), $days),
                    Cell::fromValue($r['work_days']),
                    Cell::fromValue($r['present']),
                    Cell::fromValue($r['late_count']),
                    Cell::fromValue($r['late_minutes']),
                    Cell::fromValue($r['absent']),
                    Cell::fromValue($r['leave']),
                    Cell::fromValue($r['sick']),
                    Cell::fromValue($r['permit']),
                    Cell::fromValue($r['worked_off']),
                    Cell::fromValue($r['no_clock_out']),
                    Cell::fromValue($r['hours']),
                    Cell::fromValue($r['overtime']),
                    Cell::fromValue($r['rate'] ?? ''),
                ]));
            }

            $writer->addRow(new Row([]));
            $writer->addRow(Row::fromValues(['Legend: H present, T late, A absent (alpa), C leave (cuti), S sick, I permission (izin), L worked on a day off, - day off, '
                .'½C half a day of leave and worked the other half, ½A half a day of leave and absent the other half (each counts 0.5). '
                .'C, S and I come from approved leave requests. Holidays follow the SKB 3 Menteri calendar. Rate % = days present / (working days - approved leave days).']));
        }, $widths);
    }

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
     *               layout:string, scans:int, known_scans:int, unused_scans:int, duplicate_scans:int, stored_scans:int}
     */
    public function analyze(string $path): array
    {
        $result = ['layout' => 'daily', 'rows' => [], 'new' => 0, 'replace' => 0, 'errors' => [], 'from' => null, 'to' => null, 'hash' => null,
            'scans' => 0, 'known_scans' => 0, 'unused_scans' => 0, 'duplicate_scans' => 0, 'stored_scans' => 0];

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

        if (! $result['rows'] && ! $result['errors']) {
            $result['errors'][] = ['row' => 1, 'message' => 'The file has a header but no data rows.'];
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
     * The month's approved overtime, one row per request: what was planned, clocked and paid,
     * the rate hours per band and the pay (PP 36/2021 Pasal 53(2): pay is itemised), then the
     * totals per employee.
     *
     * @param  array{month: CarbonImmutable, lines: list<array{request: OvertimeRequest, pay: array<string, mixed>}>,
     *     employees: list<array{employee: Employee, requests: int, paid: int, units: float, amount: int, unpaid: int}>,
     *     totals: array{requests: int, paid: int, units: float, amount: int, unpaid: int}}  $report
     */
    public function exportOvertime(array $report): string
    {
        $widths = [1 => 14.0, 2 => 28.0, 3 => 22.0, 4 => 12.0, 5 => 30.0, 6 => 13.0, 7 => 10.0, 8 => 10.0, 9 => 10.0, 10 => 26.0, 11 => 11.0, 12 => 12.0, 13 => 15.0, 14 => 22.0, 15 => 24.0];
        $h = fn (int $minutes) => round($minutes / 60, 2);

        return $this->writeXlsx(function (XlsxWriter $writer) use ($report, $h) {
            $writer->addRow(Row::fromValuesWithStyle(['Overtime '.$report['month']->translatedFormat('F Y').' (approved)'], new Style(fontBold: true)));
            $writer->addRow($this->headerRow(['Employee number', 'Name', 'Department', 'Date', 'Day', 'Planned', 'Planned (h)', 'Clocked (h)',
                'Paid (h)', 'Bands', 'Rate hours', 'Hourly wage', 'Pay (Rp)', 'Approved by', 'Note']));

            foreach ($report['lines'] as ['request' => $r, 'pay' => $p]) {
                $bands = implode(' + ', array_map(fn (array $b) => round($b['minutes'] / 60, 2).' h x '.$b['multiplier'], $p['bands']));
                $writer->addRow(new Row([
                    $this->safeText($r->employee->employee_number),
                    $this->safeText($r->employee->name),
                    $this->safeText($r->employee->department?->name),
                    new StringCell($r->date->toDateString(), null),
                    $this->safeText($p['day']['label']),
                    new StringCell($r->start_time.'-'.$r->end_time.($r->break_minutes ? " (break {$r->break_minutes} min)" : ''), null),
                    Cell::fromValue($h($p['planned'])),
                    $p['actual'] === null ? new StringCell('', null) : Cell::fromValue($h($p['actual'])),
                    Cell::fromValue($h($p['paid'])),
                    new StringCell($bands, null),
                    Cell::fromValue(round($p['units'], 2)),
                    Cell::fromValue(round($p['hourly'], 2)),
                    Cell::fromValue($p['amount']),
                    $this->safeText($r->decider?->name),
                    $this->safeText(implode(', ', $p['notes'])),
                ]));
            }

            $writer->addRow(new Row([]));
            $writer->addRow($this->headerRow(['Employee number', 'Name', 'Requests', 'Paid (h)', 'Rate hours', 'Pay (Rp)']));
            foreach ($report['employees'] as $e) {
                $writer->addRow(new Row([
                    $this->safeText($e['employee']->employee_number), $this->safeText($e['employee']->name),
                    Cell::fromValue($e['requests']), Cell::fromValue($h($e['paid'])), Cell::fromValue(round($e['units'], 2)), Cell::fromValue($e['amount']),
                ]));
            }
            $t = $report['totals'];
            $writer->addRow(Row::fromValuesWithStyle(['Total', '', $t['requests'], $h($t['paid']), round($t['units'], 2), $t['amount']], new Style(fontBold: true)));

            $writer->addRow(new Row([]));
            $writer->addRow(Row::fromValues(['Paid = approved or clocked time, whichever is less, minus the break. Hourly wage = (basic salary + fixed allowance) / 173 (UU 27/2026 Pasal 116(3)). '
                .'Working days: 1st hour x1.5, then x2. Rest days and holidays: Pasal 125 tables. Overtime is taxed with PPh 21 and is not part of the BPJS wage base.']));
        }, $widths);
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
     * Set-based, so a month of fingerprint scans for a whole estate (20,000+ scans) saves in
     * seconds: per 500 days there is one read, one upsert of the days, one insert of the new
     * scans, and two updates that link the scans to their day. Querying per day took 40,000
     * queries for such a file and went past the web time limit.
     *
     * The unique (employee_id, date) index decides what is new: a clock-in that happens while
     * the import runs can't crash it, and "keep existing" also protects rows created after
     * the preview.
     *
     * @param  list<array{employee_id:int, date:string, clock_in:string, clock_out:?string, punches?: list<array{at:string, state:?int}>}>  $rows
     * @return array{created:int, updated:int, skipped:int, scans:int}
     */
    public function commit(array $rows, bool $skipExisting = false): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'scans' => 0];

        DB::transaction(function () use ($rows, $skipExisting, &$counts) {
            foreach (array_chunk($rows, 500) as $chunk) {
                $existing = Attendance::query()
                    ->whereIn('employee_id', array_unique(array_column($chunk, 'employee_id')))
                    ->whereIn('date', array_unique(array_column($chunk, 'date')))
                    ->toBase()
                    ->get(['employee_id', 'date'])
                    ->mapWithKeys(fn (object $a) => [$a->employee_id.'|'.substr((string) $a->date, 0, 10) => true]);

                $now = now()->format('Y-m-d H:i:s');
                $days = [];
                $punches = [];
                $typed = [];      // HR's day-per-row times, saved as corrections (source "manual")
                $typedDays = [];
                foreach ($chunk as $row) {
                    $exists = $existing->has($row['employee_id'].'|'.$row['date']);
                    $exists ? ($skipExisting ? $counts['skipped']++ : $counts['updated']++) : $counts['created']++;

                    $clockIn = $this->stamp($row['date'], $row['clock_in']);
                    $clockOut = $row['clock_out'] ? $this->stamp($row['date'], $row['clock_out']) : null;
                    $days[] = [
                        'employee_id' => $row['employee_id'],
                        'date' => $row['date'],
                        'clock_in' => $clockIn,
                        'clock_out' => $clockOut,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    // "Keep existing": the day keeps its times. A file's scans are still saved as raw
                    // data (they are what the machine recorded); a typed row changes nothing.
                    if (! array_key_exists('punches', $row) && ! ($exists && $skipExisting)) {
                        // A typed day row is HR's correction. Saved as punches, so a clock out in
                        // the app or a later machine upload can't quietly undo it.
                        $typedDays[] = [$row['employee_id'], $row['date']];
                        foreach (array_filter([PunchPairing::STATE_IN => $clockIn, PunchPairing::STATE_OUT => $clockOut]) as $state => $at) {
                            $typed[] = [
                                'employee_id' => $row['employee_id'],
                                'work_date' => $row['date'],
                                'punched_at' => $at,
                                'state' => $state,
                                'source' => PunchPairing::SOURCE_MANUAL,
                                'is_used' => false,
                            ];
                        }
                    }

                    foreach ($row['punches'] ?? [] as $p) {
                        $punches[] = [
                            'employee_id' => $row['employee_id'],
                            'work_date' => $row['date'],
                            'punched_at' => $p['at'],
                            'state' => $p['state'],
                            'source' => 'import',
                            'is_used' => false,
                        ];
                    }
                }

                // On a clash with an existing day: replace its times, or (keep existing) change nothing,
                // not even updated_at (the query builder's upsert, unlike Eloquent's, doesn't add it).
                DB::table('attendances')->upsert($days, ['employee_id', 'date'], $skipExisting ? ['employee_id'] : ['clock_in', 'clock_out', 'updated_at']);

                if ($typedDays !== []) {
                    // A new correction replaces the earlier one for that day.
                    AttendancePunch::query()
                        ->where('source', PunchPairing::SOURCE_MANUAL)
                        ->where(function ($q) use ($typedDays) {
                            foreach ($typedDays as [$employeeId, $date]) {
                                $q->orWhere(fn ($w) => $w->where('employee_id', $employeeId)->where('work_date', $date));
                            }
                        })
                        ->delete();
                    AttendancePunch::upsert($typed, ['employee_id', 'punched_at'], ['work_date', 'state', 'source']);
                }

                foreach (array_chunk($punches, 500) as $batch) {
                    // analyze() already left out scans that were saved before; a scan saved in the
                    // meantime is simply kept (no error, no duplicate).
                    $counts['scans'] += count($batch);
                    AttendancePunch::upsert($batch, ['employee_id', 'punched_at'], ['updated_at']);
                }

                $this->linkPunches($chunk);
            }
        });

        return $counts;
    }

    /**
     * Link the scans of these days to their attendance row, and mark the scans that are the
     * clock in or clock out as used. Two UPDATE statements for the whole chunk, written in plain
     * SQL (correlated subqueries) that SQLite, MySQL and PostgreSQL all accept.
     *
     * @param  list<array{employee_id:int, date:string}>  $rows
     */
    private function linkPunches(array $rows): void
    {
        $scope = fn () => DB::table('attendance_punches')
            ->whereIn('employee_id', array_unique(array_column($rows, 'employee_id')))
            ->whereIn('work_date', array_unique(array_column($rows, 'date')));

        $scope()->update(['attendance_id' => DB::raw(
            '(select a.id from attendances a where a.employee_id = attendance_punches.employee_id and a.date = attendance_punches.work_date)'
        )]);

        $scope()->update(['is_used' => DB::raw(
            'exists (select 1 from attendances a where a.id = attendance_punches.attendance_id '
            .'and (a.clock_in = attendance_punches.punched_at or a.clock_out = attendance_punches.punched_at))'
        )]);
    }

    /** "2026-11-09" + "07:45" or "07:45:12" => "2026-11-09 07:45:12", as datetime columns store it. */
    private function stamp(string $date, string $time): string
    {
        return $date.' '.(strlen($time) === 5 ? $time.':00' : $time);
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

        // A PHP time-limit stop can't be caught; this still removes the half-written file.
        $guard = new class
        {
            public bool $done = false;
        };
        register_shutdown_function(function () use ($guard, $path) {
            if (! $guard->done) {
                @unlink($path);
            }
        });

        try {
            $writer->openToFile($path);
            $fill($writer);
            $writer->close();
        } catch (Throwable $e) {
            @unlink($path);
            throw $e;
        }

        $guard->done = true;

        return $path;
    }
}
