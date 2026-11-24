<?php

namespace App\Services;

use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Support\PunchPairing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Fingerprint machine logs: one row per scan.
 *
 * Machines record every scan, and people often scan twice. Supported layouts (research doc 05):
 *  - ZKTeco attlog.dat / ADMS: no header, tab separated: PIN, date time, state, verify, ...
 *  - ZKTeco BioTime / Attendance Management export: AC-No., Name, Date, Time, State
 *    (sometimes Time holds the date as well)
 *  - Fingerspot: PIN, ScanDate, VerifyMode, IOMode
 *  - Indonesian exports: NIK / ID Absen, Nama, Tanggal, Jam
 *
 * Pairing is "First In, Last Out" (see PunchPairing). Scans already saved, by an earlier upload
 * or by clock in/out in the app, are included, so a morning file and an evening file make one
 * complete day and an upload never undoes a web clock-in.
 *
 * Not handled yet: night shifts that cross midnight (they need shifts, a later step).
 *
 * @phpstan-import-type ImportRow from AttendanceSpreadsheet
 */
class ScanLogImport
{
    /** Accepted header names per field, lowercased. */
    public const HEADERS = [
        'pin' => ['pin', 'ac-no.', 'ac-no', 'ac no', 'ac no.', 'user id', 'userid', 'enroll number', 'enrollnumber', 'enroll no',
            'badge number', 'id mesin', 'id absen', 'no. id', 'no id', 'no absen', 'machine pin',
            'employee id', 'emp id', 'personnel id', 'person id'],   // BioTime 8 calls the machine PIN "Employee ID"
        'employee_number' => AttendanceSpreadsheet::HEADERS['employee_number'],
        'datetime' => ['datetime', 'date time', 'date/time', 'scan date', 'scandate', 'tanggal scan', 'tanggal/jam', 'tanggal jam',
            'tanggal & jam', 'check time', 'checktime', 'timestamp'],
        'date' => ['date', 'tanggal', 'tgl', 'punch date'],
        // These usually hold only the time, but some exports put the date in them too; both work.
        'time' => ['time', 'jam', 'jam scan', 'waktu', 'waktu scan', 'scan time', 'scantime', 'punch time'],
        'state' => ['state', 'status', 'iomode', 'io mode', 'in/out', 'check type', 'checktype', 'punch state'],
    ];

    /** Machine state words => ZKTeco state code. */
    private const STATE_WORDS = [
        'check in' => 0, 'c/in' => 0, 'in' => 0, 'i' => 0, 'masuk' => 0,
        'check out' => 1, 'c/out' => 1, 'out' => 1, 'o' => 1, 'pulang' => 1, 'keluar' => 1,
        'break out' => 2, 'break in' => 3, 'overtime in' => 4, 'ot in' => 4, 'overtime out' => 5, 'ot out' => 5,
    ];

    public function __construct(private SpreadsheetReader $reader) {}

    /**
     * Is this a scan log, and which columns hold what? Null when it isn't one.
     *
     * @param  Collection<int, list<mixed>>  $rows
     * @return array{columns: array<string, int>, firstRow: int}|null
     */
    public function layout(Collection $rows): ?array
    {
        $header = $rows->first() ?? [];
        $map = $this->reader->mapHeader($header, self::HEADERS);

        $hasKey = isset($map['pin']) || isset($map['employee_number']);
        $hasTime = isset($map['datetime']) || isset($map['time']);
        if ($hasKey && $hasTime) {
            return ['columns' => $map, 'firstRow' => 2];
        }

        // attlog.dat has no header: the first line is already a scan ("1452<TAB>2026-11-09 07:45:12<TAB>0...").
        $first = array_map($this->reader->cleanCell(...), $header);
        if (isset($first[0], $first[1]) && preg_match('/^\d{1,20}$/', (string) $first[0]) && $this->reader->parseDateTime($first[1])) {
            return ['columns' => ['pin' => 0, 'datetime' => 1, 'state' => 2], 'firstRow' => 1];
        }

        return null;
    }

    /**
     * Turn scans into one attendance row per employee per day. Nothing is saved.
     *
     * @param  Collection<int, list<mixed>>  $rows
     * @param  array{columns: array<string, int>, firstRow: int}  $layout
     * @return array{layout:string, rows: list<ImportRow>, errors: list<array{row:int, message:string}>, scans:int, known_scans:int, unused_scans:int, duplicate_scans:int, stored_scans:int}
     */
    public function analyze(Collection $rows, array $layout): array
    {
        $c = $layout['columns'];
        $errors = [];
        $scans = 0;

        $employees = Employee::get(['id', 'employee_number', 'machine_pin', 'join_date', 'end_date']);
        $byPin = $employees->filter(fn (Employee $e) => $e->machine_pin !== null)->keyBy(fn (Employee $e) => Employee::normalisePin($e->machine_pin));
        $byNumber = $employees->keyBy(fn (Employee $e) => strtoupper($e->employee_number));

        /** @var array<string, array{first:int, count:int}> $unknown key => first row, number of scans */
        $unknown = [];
        /** @var array<string, array{employee: Employee, date: string, firstRow: int, rows: list<int>, scans: array<string, array{state: ?int, source: string}>}> $days */
        $days = [];

        foreach ($rows as $rowNo => $cells) {
            if ($rowNo < $layout['firstRow']) {
                continue;
            }
            $cells = array_map($this->reader->cleanCell(...), $cells);
            if (collect($cells)->every(fn ($v) => $v === null || $v === '')) {
                continue;
            }

            $scans++;

            // Match on the machine PIN when the file has one, otherwise on the employee number.
            $key = isset($c['pin'])
                ? Employee::normalisePin($cells[$c['pin']] ?? '')
                : strtoupper((string) ($cells[$c['employee_number']] ?? ''));
            $employee = isset($c['pin']) ? $byPin->get($key) : $byNumber->get($key);
            $at = $this->when($cells, $c);

            if ($key === '') {
                $errors[] = ['row' => $rowNo, 'message' => isset($c['pin']) ? 'PIN is empty.' : 'Employee number is empty.'];

                continue;
            }
            if (! $employee) {
                $unknown[$key] ??= ['first' => $rowNo, 'count' => 0];
                $unknown[$key]['count']++;

                continue;
            }
            if (! $at) {
                $errors[] = ['row' => $rowNo, 'message' => 'Scan date/time is not valid. Use e.g. 2026-11-09 07:45:12 or 09/11/2026 07:45.'];

                continue;
            }

            $date = $at->toDateString();
            $dayKey = $employee->id.'|'.$date;
            $days[$dayKey] ??= ['employee' => $employee, 'date' => $date, 'firstRow' => $rowNo, 'rows' => [], 'scans' => []];
            $days[$dayKey]['rows'][] = $rowNo;
            // Keyed by time, so the same scan twice in one file counts once.
            $days[$dayKey]['scans'][$at->format('Y-m-d H:i:s')] ??= ['state' => $this->state($cells[$c['state'] ?? -1] ?? null), 'source' => 'import'];
        }

        foreach ($unknown as $key => $u) {
            $label = mb_substr($key, 0, 30);
            $errors[] = ['row' => $u['first'], 'message' => (isset($c['pin']) ? "PIN {$label} is not linked to an employee" : "Employee {$label} not found")
                ." ({$u['count']} ".($u['count'] === 1 ? 'scan' : 'scans').'). Add the PIN on the employee\'s page under Machine PIN.'];
        }

        $stored = $this->storedScans($days);
        $closed = app(PayrollPeriods::class)->closedMonths();
        $result = ['layout' => 'scans', 'rows' => [], 'errors' => $errors, 'scans' => $scans, 'known_scans' => 0, 'unused_scans' => 0, 'duplicate_scans' => 0, 'stored_scans' => 0];

        foreach ($days as $dayKey => $day) {
            $employee = $day['employee'];
            $date = CarbonImmutable::parse($day['date']);
            $label = $employee->employee_number;

            // Scans saved earlier (by an earlier upload or by clock in/out in the app) count too.
            $already = $stored[$dayKey] ?? [];
            $new = array_diff_key($day['scans'], $already);
            $all = $already + $day['scans'];
            $pair = PunchPairing::pair($all);
            if ($pair === null) {
                continue;   // can't happen: every day has at least one scan
            }
            $latest = array_reduce(array_keys($day['scans']), fn (?string $max, string $t) => $max === null || $t > $max ? $t : $max);

            $error = match (true) {
                isset($closed[$date->format('Y-m')]) => "{$label} on {$day['date']}: ".PayrollPeriods::refusal($closed[$date->format('Y-m')], 'attendance in that month'),
                $date->lt($employee->join_date) => "{$label} on {$day['date']} is before the join date (".$employee->join_date->toDateString().').',
                $employee->end_date && $date->gt($employee->end_date) => "{$label} on {$day['date']} is after the last working day (".$employee->end_date->toDateString().').',
                $latest !== null && CarbonImmutable::parse($latest)->isFuture() => "{$label} has a scan on {$day['date']} that is later than now.",
                default => null,
            };

            if ($error) {
                $count = count($day['rows']);
                $result['errors'][] = ['row' => $day['firstRow'], 'message' => $error.($count > 1 ? " ({$count} scans skipped)" : '')];

                continue;
            }

            $result['duplicate_scans'] += count($day['rows']) - count($day['scans']);   // same line twice in the file
            $result['known_scans'] += count($day['scans']) - count($new);                 // saved by an earlier upload
            $result['unused_scans'] += count($all) - ($pair['out'] ? 2 : 1);
            $result['stored_scans'] += count($already);   // so the preview can explain the totals
            $result['rows'][] = [
                'row' => $day['firstRow'],
                'employee_id' => $employee->id,
                'employee_number' => $employee->employee_number,
                'date' => $day['date'],
                'clock_in' => substr($pair['in'], 11),
                'clock_out' => $pair['out'] ? substr($pair['out'], 11) : null,
                'replaces' => false,
                'scan_count' => count($all),
                'punches' => array_map(fn (string $at, array $p) => ['at' => $at, 'state' => $p['state']], array_keys($new), array_values($new)),
            ];
        }

        usort($result['rows'], fn (array $a, array $b) => $a['row'] <=> $b['row']);
        usort($result['errors'], fn (array $a, array $b) => $a['row'] <=> $b['row']);

        return $result;
    }

    /**
     * Scans already in the database for the employees and days in this file.
     *
     * @param  array<string, array{employee: Employee, date: string}>  $days
     * @return array<string, array<string, array{state: ?int, source: string}>> "employee_id|date" => [time => scan]
     */
    private function storedScans(array $days): array
    {
        if (! $days) {
            return [];
        }

        $dates = array_column($days, 'date');
        $stored = [];

        AttendancePunch::query()
            ->whereIn('employee_id', array_unique(array_map(fn (array $d) => $d['employee']->id, $days)))
            ->whereBetween('work_date', [min($dates), max($dates)])
            ->toBase()
            ->get(['employee_id', 'work_date', 'punched_at', 'state', 'source'])
            ->each(function (object $p) use (&$stored) {
                $stored[$p->employee_id.'|'.substr((string) $p->work_date, 0, 10)][CarbonImmutable::parse($p->punched_at)->format('Y-m-d H:i:s')]
                    = ['state' => $p->state === null ? null : (int) $p->state, 'source' => (string) $p->source];
            });

        return $stored;
    }

    /**
     * @param  list<mixed>  $cells
     * @param  array<string, int>  $c
     */
    private function when(array $cells, array $c): ?CarbonImmutable
    {
        $time = $cells[$c['datetime'] ?? $c['time']] ?? null;

        // BioTime sometimes writes date and time together in the "Time" column.
        return $this->reader->parseDateTime($time)
            ?? (isset($c['date']) ? $this->reader->combine($cells[$c['date']] ?? null, $time) : null);
    }

    private function state(mixed $value): ?int
    {
        if (is_int($value) || (is_string($value) && preg_match('/^[0-5]$/', $value))) {
            return (int) $value <= 5 ? (int) $value : null;
        }

        return self::STATE_WORDS[strtolower(trim((string) $value))] ?? null;
    }
}
