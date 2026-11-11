<?php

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
    | Fingerprint scans. People often scan twice in a row; a scan within this many minutes
    | of the first scan of the day is a double tap, not a clock out.
    */
    'scan_duplicate_minutes' => (int) env('HRIS_SCAN_DUPLICATE_MINUTES', 5),

];
