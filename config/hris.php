<?php

use App\Services\SpreadsheetReader;

return [

    /*
    | Office hours. Clocking in after work_start (plus the tolerance) counts as late.
    | Change these to match the company's working hours.
    */
    'work_start' => env('HRIS_WORK_START', '08:00'),
    'work_end' => env('HRIS_WORK_END', '17:00'),

    /*
    | Late tolerance (toleransi keterlambatan) in minutes. Many Indonesian companies allow
    | 5 to 15 minutes. With 10, a clock-in at 08:10 is on time and 08:11 is late. Late minutes
    | are still counted from work_start, so 08:11 shows as 11 minutes late.
    */
    'late_tolerance_minutes' => (int) env('HRIS_LATE_TOLERANCE', 0),

    /*
    | Working days as ISO weekday numbers (1 = Monday ... 7 = Sunday). "1,2,3,4,5" is a
    | 5-day week; many plantations and factories work Saturdays too: "1,2,3,4,5,6".
    | Days off never count as absent. Public holidays come with the holiday calendar.
    */
    'work_days' => env('HRIS_WORK_DAYS', '1,2,3,4,5'),

    /*
    | Fingerprint scans: the first scan of the day is the clock in. The last scan only counts
    | as the clock out when it is at least this many minutes later. That way a double tap
    | (07:45 and 07:52) gives "no clock out" for HR to check, instead of 0.1 hours worked.
    | A clock out made in the app always counts.
    */
    'min_work_minutes' => (int) env('HRIS_MIN_WORK_MINUTES', 60),

    /*
    | Demo mode: show the demo logins on the home and login pages. Only for a demo with
    | fake data, never for a real company. Off unless HRIS_DEMO=true.
    */
    'demo' => (bool) env('HRIS_DEMO', false),

    /*
    | The shared logins of a public demo. In demo mode nobody can change their password, name,
    | two-factor or passkeys: one visitor would lock everyone else out (review 7, security B2).
    */
    'demo_logins' => ['admin@mini-hris.test', 'viewer@mini-hris.test'],

    /*
    | Which proxies may say the request was https and who the visitor is. "*" fits a platform
    | (Railway, Fly) where the proxy address changes; on a VPS where only the local nginx can
    | reach PHP-FPM, "127.0.0.1" is tighter. Comma-separated for several (review 7, security B1).
    */
    'trusted_proxies' => env('HRIS_TRUSTED_PROXIES', ''),

    /*
    | How many rows one uploaded attendance file may hold. They are all kept in memory while the
    | preview is built, so a 512 MB container wants a smaller number than a real server
    | (review 8, M4). A month of 1,000 people is about 31,000 scan rows.
    */
    'import_max_rows' => (int) env('HRIS_IMPORT_MAX_ROWS', SpreadsheetReader::MAX_ROWS),

    /*
    | Cuti bersama (joint leave days from the SKB 3 Menteri) as a day off for everyone. Private
    | companies decide this themselves; set false if you work through them. Since 28 Oct 2026
    | cuti bersama no longer reduces annual leave (UU 27/2026 Pasal 118(6)).
    */
    'cuti_bersama_off' => (bool) env('HRIS_CUTI_BERSAMA_OFF', true),

    /*
    | Key for the NIK blind index (employees.nik_hash), used to find and de-duplicate NIKs
    | without decrypting them. Kept separate from APP_KEY, so rotating APP_KEY doesn't break
    | NIK search. If you change it, run `php artisan hris:rehash-nik`.
    */
    'blind_index_key' => env('HRIS_BLIND_INDEX_KEY'),

    /*
    | Leave (docs/research/14). Annual leave is given on each work anniversary: at least 12
    | working days after 12 months (UU 27/2026 Pasal 118(5)); a company may give more.
    */
    'annual_leave_days' => (int) env('HRIS_ANNUAL_LEAVE_DAYS', 12),

    /*
    | How long given leave stays usable, in months (0 = never expires). The law leaves this to
    | the company (Pasal 118(7)); unused days that haven't expired are paid out when someone
    | leaves (Pasal 232(4)).
    */
    'leave_expiry_months' => (int) env('HRIS_LEAVE_EXPIRY_MONTHS', 12),

    /*
    | Long rest (30 days every 5 years, Pasal 118(2)c) is new from 28 Oct 2026 and the law has no
    | transition rule. Default: given for 5-year anniversaries from that date on. Leave it empty
    | to also give it for an anniversary that fell before (the more generous reading).
    */
    'long_rest_from' => env('HRIS_LONG_REST_FROM', '2026-10-28'),

    /*
    | Overtime (docs/research/15). short_day: the shortest working day of a 6-day week (ISO
    | weekday, 6 = Saturday); a holiday on it has its own pay table (UU 27/2026 Pasal 125(3)b).
    | min_wage: the UMK/UMP; the overtime hourly wage is never below min_wage / 173 (0 = off).
    | overtime_round_up: round paid minutes UP to this step, e.g. 30 (0 = pay by the minute).
    */
    'short_day' => env('HRIS_SHORT_DAY'),
    'min_wage' => (int) env('HRIS_MIN_WAGE', 0),
    'overtime_round_up' => (int) env('HRIS_OVERTIME_ROUND_UP', 0),

    /*
    | Payroll (docs/research/16). jkk_class: the company's JKK risk class (very_low 0.24%, low
    | 0.54%, medium 0.89%, high 1.27%, very_high 1.74%; PP 44/2015). min_wage (above) is also the
    | floor of the BPJS Kesehatan base and the BPJS base for interns (Permenaker 5/2021 Pasal 45).
    */
    'jkk_class' => env('HRIS_JKK_CLASS', 'very_low'),

    /*
    | The company's NPWP (16 digits) and ID TKU (22 digits; the head office is the NPWP + "000000")
    | for the Coretax e-Bupot 21 file (BPMP). Without the NPWP that file can't be made.
    */
    'company_npwp' => env('HRIS_COMPANY_NPWP'),
    'company_id_tku' => env('HRIS_COMPANY_ID_TKU'),

];
