<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Throwable;

/**
 * Excel/CSV export and import for attendance.
 *
 * Import is how attendance from a fingerprint machine (Solution, Fingerspot, ZKTeco...)
 * gets into an HRIS: the machine exports a file, HR uploads it here.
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

    /** Write attendance between two dates to an .xlsx file and return its path. */
    public function export(Carbon $from, Carbon $to): string
    {
        $path = tempnam(sys_get_temp_dir(), 'att').'.xlsx';

        $options = new XlsxOptions;
        $options->setColumnWidth(16, 1);
        $options->setColumnWidth(28, 2);
        $options->setColumnWidth(26, 3);
        $options->setColumnWidth(12, 4, 5, 6, 7, 8);
        $options->setColumnWidth(14, 9);

        $writer = new XlsxWriter($options);
        $writer->openToFile($path);

        $header = new Style(fontBold: true, backgroundColor: 'E4E4E7');
        $writer->addRow(Row::fromValuesWithStyle(
            ['Employee number', 'Name', 'Department', 'Date', 'Clock in', 'Clock out', 'Hours', 'Late (min)', 'Status'],
            $header,
        ));

        Attendance::with('employee.department')
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->orderBy('date')->orderBy('clock_in')
            ->lazy()
            ->each(function (Attendance $a) use ($writer) {
                $writer->addRow(Row::fromValues([
                    $a->employee->employee_number,
                    $a->employee->name,
                    $a->employee->department->name,
                    $a->date->toDateString(),
                    $a->clock_in->format('H:i'),
                    $a->clock_out?->format('H:i') ?? '',
                    $a->hoursWorked() ?? '',
                    $a->minutesLate(),
                    match (true) {
                        ! $a->clock_out => 'No clock out',
                        $a->isLate() => 'Late',
                        default => 'On time',
                    },
                ]));
            });

        $writer->close();

        return $path;
    }

    /** A ready-to-fill import template with two example rows. */
    public function template(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';

        $options = new XlsxOptions;
        $options->setColumnWidth(18, 1);
        $options->setColumnWidth(14, 2, 3, 4);

        $writer = new XlsxWriter($options);
        $writer->openToFile($path);
        $writer->addRow(Row::fromValuesWithStyle(['Employee number', 'Date', 'Clock in', 'Clock out'], new Style(fontBold: true, backgroundColor: 'E4E4E7')));

        $sample = Employee::orderBy('employee_number')->value('employee_number') ?? 'EMP-0001';
        $day = today()->subWeekday()->toDateString();
        $writer->addRow(Row::fromValues([$sample, $day, '07:52', '17:10']));
        $writer->addRow(Row::fromValues([$sample, today()->toDateString(), '08:14', '']));
        $writer->close();

        return $path;
    }

    /**
     * Import a .xlsx or .csv file. Valid rows are saved (an existing record for the same
     * employee and date is overwritten); invalid rows are skipped and reported.
     *
     * @return array{created:int, updated:int, errors:list<array{row:int, message:string}>}
     */
    public function import(string $path, string $extension): array
    {
        $result = ['created' => 0, 'updated' => 0, 'errors' => []];
        $rows = $this->readRows($path, strtolower($extension));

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

        $employees = Employee::pluck('id', 'employee_number');   // one query instead of one per row
        $seen = [];

        foreach ($rows->slice(1) as $rowNo => $cells) {   // keys are spreadsheet row numbers, header is row 1
            if (collect($cells)->every(fn ($c) => $c === null || $c === '')) {
                continue;   // blank line
            }

            $number = strtoupper(trim((string) ($cells[$columns['employee_number']] ?? '')));
            $date = $this->parseDate($cells[$columns['date']] ?? null);
            $in = $this->parseTime($cells[$columns['clock_in']] ?? null);
            $outRaw = isset($columns['clock_out']) ? ($cells[$columns['clock_out']] ?? null) : null;
            $out = $this->parseTime($outRaw);

            $error = match (true) {
                $number === '' => 'Employee number is empty.',
                ! $employees->has($number) => "Employee {$number} not found.",
                ! $date => 'Date is not valid. Use YYYY-MM-DD or DD/MM/YYYY.',
                $date->isFuture() => 'Date '.$date->toDateString().' is in the future.',
                ! $in => 'Clock in is empty or not a time. Use HH:MM, e.g. 07:45.',
                $outRaw !== null && $outRaw !== '' && ! $out => 'Clock out is not a time. Use HH:MM, e.g. 17:05.',
                $out && $out <= $in => 'Clock out must be later than clock in.',
                isset($seen[$number.$date->toDateString()]) => "Same employee and date as row {$seen[$number.$date->toDateString()]}.",
                default => null,
            };

            if ($error) {
                $result['errors'][] = ['row' => $rowNo, 'message' => $error];

                continue;
            }

            $seen[$number.$date->toDateString()] = $rowNo;

            $record = Attendance::updateOrCreate(
                ['employee_id' => $employees[$number], 'date' => $date->toDateString()],
                [
                    // copy(): parsed dates are mutable, so don't let clock_out overwrite clock_in
                    'clock_in' => $date->copy()->setTimeFromTimeString($in),
                    'clock_out' => $out ? $date->copy()->setTimeFromTimeString($out) : null,
                ],
            );

            $record->wasRecentlyCreated ? $result['created']++ : $result['updated']++;
        }

        return $result;
    }

    /** @return Collection<int, list<mixed>> rows keyed from 1 (row 1 = header) */
    private function readRows(string $path, string $extension): Collection
    {
        if ($extension === 'csv' || $extension === 'txt') {
            // Indonesian Excel saves CSV with ';' because ',' is the decimal mark. Detect it.
            $firstLine = (string) fgets(fopen($path, 'r'));
            $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
            $reader = new CsvReader(new CsvOptions(FIELD_DELIMITER: $delimiter));
        } else {
            $reader = new XlsxReader;
        }

        $reader->open($path);
        $rows = collect();
        $i = 1;

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[$i++] = $row->toArray();
            }
            break;   // first sheet only
        }

        $reader->close();

        return $rows;
    }

    /** @return array<string, int> field => column index */
    private function mapHeader(array $header): array
    {
        $map = [];

        foreach ($header as $i => $label) {
            $label = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $label)));   // strip a UTF-8 BOM
            foreach (self::HEADERS as $field => $aliases) {
                if (! isset($map[$field]) && in_array($label, $aliases, true)) {
                    $map[$field] = $i;
                }
            }
        }

        return $map;
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->startOfDay();
        }

        // Excel serial date (days since 1899-12-30), e.g. 46330 = 2026-11-04. Shows up when the
        // date cell has no date format applied, which some fingerprint-machine exports do.
        if (is_int($value) || is_float($value) || (is_string($value) && ctype_digit($value) && strlen($value) === 5)) {
            $days = (int) floor((float) $value);

            return $days > 59 && $days < 100000 ? Carbon::create(1899, 12, 30)->addDays($days)->startOfDay() : null;
        }

        $value = trim((string) $value);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd/m/y', 'Y/m/d'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value);
                if ($date && $date->format($format) === $value) {
                    return $date;
                }
            } catch (Throwable) {
                // try the next format
            }
        }

        return null;
    }

    /** Returns "HH:MM" or null. Accepts "7:45", "07:45:10", Excel time cells and day fractions. */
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
