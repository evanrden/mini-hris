<?php

namespace App\Services;

use App\Exceptions\TooManyRows;
use Carbon\CarbonImmutable;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;
use Throwable;

/**
 * Reads uploaded Excel/CSV/TXT files and parses the dates and times in them.
 * Shared by the day-per-row import and the fingerprint scan import.
 */
class SpreadsheetReader
{
    /**
     * Rows read from one file. An .xlsx compresses 10-100x, so a 5 MB upload can hold millions of
     * cells: without a cap one visitor can make PHP hit memory_limit and tie up a worker
     * (review 7, security H2). A month of 1,000 people is about 31,000 rows of scans, so the cap
     * sits above that; a longer period is split by month anyway.
     *
     * Every row is kept in memory while the preview is built, so a small container needs a
     * smaller number: HRIS_IMPORT_MAX_ROWS sets it (review 8, M4).
     */
    public const MAX_ROWS = 50_000;

    public static function maxRows(): int
    {
        return max(1, (int) config('hris.import_max_rows', self::MAX_ROWS));
    }

    /**
     * Read the first sheet. The format is decided by the file's content, not its name:
     * an .xlsx file is a ZIP archive and always starts with "PK".
     *
     * Text files are turned into UTF-8 first, because fingerprint software and Indonesian Excel
     * produce several encodings: UTF-8, Windows-1252 ("ANSI", e.g. with a non-breaking space
     * pasted from a PDF) and UTF-16 ("Unicode Text"). Separators can be ",", ";" or tab.
     *
     * @return Collection<int, list<mixed>> rows keyed from 1 (row 1 = header)
     */
    public function readRows(string $path): Collection
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Cannot open the uploaded file.');
        }
        $start = (string) fread($handle, 4096);
        fclose($handle);

        $converted = null;

        if (str_starts_with($start, "PK\x03\x04")) {
            $reader = new XlsxReader;
        } else {
            $encoding = match (true) {
                str_starts_with($start, "\xFF\xFE") => 'UTF-16LE',
                str_starts_with($start, "\xFE\xFF") => 'UTF-16BE',
                mb_check_encoding($start, 'UTF-8') => 'UTF-8',
                default => 'Windows-1252',
            };

            // Outside UTF-16, a NUL byte or control characters (other than tab/newline) mean
            // some other binary file: a photo, a PDF, an old .xls.
            if (! str_starts_with($encoding, 'UTF-16')
                && (str_contains($start, "\0") || ($encoding !== 'UTF-8' && preg_match('/[\x01-\x08\x0E-\x1F\x7F]/', $start)))) {
                throw new RuntimeException('Not a text or Excel file.');
            }

            if ($encoding !== 'UTF-8') {
                $text = (string) file_get_contents($path);
                $text = mb_convert_encoding(str_starts_with($encoding, 'UTF-16') ? substr($text, 2) : $text, 'UTF-8', $encoding);
                $converted = $this->tempPath('csv');
                file_put_contents($converted, $text);
                $start = substr($text, 0, 4096);
            }

            // Pick the separator used most on the header line. Indonesian Excel uses ";" because
            // "," is the decimal mark; fingerprint software often uses tabs.
            $firstLine = strtok($start, "\n") ?: '';
            $counts = ["\t" => substr_count($firstLine, "\t"), ';' => substr_count($firstLine, ';'), ',' => substr_count($firstLine, ',')];
            arsort($counts);
            $delimiter = max($counts) > 0 ? (string) array_key_first($counts) : ',';

            $reader = new CsvReader(new CsvOptions(FIELD_DELIMITER: $delimiter));
        }

        $rows = collect();
        $i = 1;

        try {
            $reader->open($converted ?? $path);

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    if ($i > self::maxRows()) {
                        throw new TooManyRows('The file has more than '.number_format(self::maxRows(), 0, ',', '.')
                            .' rows. Split it, for example one month at a time.');
                    }
                    $rows[$i++] = $row->toArray();
                }
                break;   // first sheet only
            }
        } finally {
            $reader->close();
            if ($converted) {
                @unlink($converted);
            }
        }

        return $rows;
    }

    /**
     * Trim normal spaces, non-breaking spaces and BOMs, and make sure text is valid UTF-8
     * (anything else would break the page when it is shown back in the preview).
     */
    public function cleanCell(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = mb_scrub($value, 'UTF-8');

        return (string) preg_replace('/^[\s\x{00A0}\x{FEFF}]+|[\s\x{00A0}\x{FEFF}]+$/u', '', $value);
    }

    public function tempPath(string $extension): string
    {
        $dir = storage_path('app/tmp');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $dir.DIRECTORY_SEPARATOR.Str::uuid().'.'.$extension;
    }

    public function parseDate(mixed $value): ?CarbonImmutable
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
    public function parseTime(mixed $value): ?string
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

    /**
     * Find which column holds which field, by header name (case-insensitive, BOM-safe).
     *
     * @param  list<mixed>  $header
     * @param  array<string, list<string>>  $aliases  field => accepted lowercase header names
     * @return array<string, int> field => column index
     */
    public function mapHeader(array $header, array $aliases): array
    {
        $map = [];

        foreach ($header as $i => $label) {
            $label = strtolower((string) $this->cleanCell((string) $label));
            foreach ($aliases as $field => $names) {
                if (! isset($map[$field]) && in_array($label, $names, true)) {
                    $map[$field] = $i;
                }
            }
        }

        return $map;
    }

    /**
     * Date and time in one cell, as fingerprint machines write it: "2026-11-09 07:45:12",
     * "09/11/2026 07.45", an Excel date-time cell or an Excel serial number (46335.32).
     * Returns the time with seconds, because two scans can be seconds apart.
     */
    public function parseDateTime(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            // An Excel time-only cell comes back as a date in 1899: that's a time, not a scan.
            return (int) $value->format('Y') < 1900 ? null : CarbonImmutable::instance($value);
        }

        if (is_float($value) || is_int($value)) {
            // A whole number is a date without a time; reading it as 00:00 would hide a missing time.
            if (floor($value) == $value) {
                return null;
            }
            $date = $this->parseDate((int) floor($value));
            $seconds = (int) round(($value - floor($value)) * 86400);

            return $date && $seconds < 86400 ? $date->addSeconds($seconds) : null;
        }

        $parts = preg_split('/\s+/', trim((string) $value), 2) ?: [];
        if (count($parts) !== 2) {
            return null;
        }

        return $this->combine($parts[0], $parts[1]);
    }

    /** A date cell plus a separate time cell (BioTime "Date" + "Time", Indonesian "Tanggal" + "Jam"). */
    public function combine(mixed $date, mixed $time): ?CarbonImmutable
    {
        $day = $this->parseDate($date);
        $clock = $this->parseTimeWithSeconds($time);

        return $day && $clock ? $day->setTimeFromTimeString($clock) : null;
    }

    /** Like parseTime(), but keeps the seconds: "07:45:12". */
    public function parseTimeWithSeconds(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('H:i:s');
        }
        if (is_float($value) || is_int($value)) {
            if ($value < 0 || $value >= 1) {
                return null;
            }
            $seconds = (int) round($value * 86400);

            return $seconds < 86400 ? gmdate('H:i:s', $seconds) : null;
        }

        $value = str_replace('.', ':', trim((string) $value));
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $value, $m)) {
            return sprintf('%02d:%02d:%02d', $m[1], $m[2], $m[3] ?? 0);
        }

        return null;
    }
}
