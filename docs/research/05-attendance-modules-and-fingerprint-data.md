# Mini HRIS: how Indonesian attendance modules work and what ours lacks

Scope: our module stores one row per employee per day (`date`, `clock_in`, `clock_out`) and marks a day late when `clock_in > 08:00`. An admin clocks people in, and the Excel/CSV import expects one row per employee per day. I compared this with vendor help centres (Mekari Talenta, CATAPA, GajiHub), the ZKTeco PUSH protocol PDF, Fingerspot EasyLink SDK wrappers and PP 35/2021.
`[n]` = a source in the list at the end. **[UNVERIFIED]** = I couldn't confirm it in a primary doc and it comes from general knowledge or a snippet only.

---

## 1. Attendance status codes and how they are derived

**Talenta's attendance report codes** [1]:

| Code | Meaning | Derivation |
|---|---|---|
| H (Hadir) | Present | Has a clock-in **and/or** clock-out |
| A (Alpha) | Absent without notice | No check-in **and** no check-out on a scheduled working day |
| NCI | No Check In | Clock-out exists but no clock-in |
| NCO | No Check Out | Clock-in exists but no clock-out (the "forgot to clock out" case) |
| LI | Late In | Clock-in later than the shift's schedule-in (after the grace period) |
| EO | Early Out | Clock-out earlier than the shift's schedule-out |
| NBI / NBO | No Break In / Out | Missing break punches |

- **Leave codes are separate from attendance codes.** Talenta has an "Attendance code" column and a separate "Time off code" column. Example: an absence converted to annual leave shows `CT` (Cuti Tahunan) [2]. Talenta's "Absence Deduction" screen turns A days into time-off and deducts the leave balance [2].
- Talenta's daily components (meal allowance, overtime) are only paid when the day's code is `H` [3].
- **Status is company-configurable in CATAPA** [4]:
  - Each status has a code, a name and a type (Present, Absent, Leave, Collective Leave).
  - *Present* statuses carry a **maximum lateness in minutes**, so you can have tiered statuses such as "late ≤15", "late ≤60" etc. No two statuses may share the same minute value.
  - *Absent* statuses (Izin / Sakit / etc.) carry a maximum duration in days, an attachment requirement, an option to count weekends/holidays, and eligibility rules (gender, marital status, religion, has children, employment type).
- Common recap legend in Indonesian templates: **H = Hadir, S = Sakit, I = Izin, A = Alpa, C = Cuti, L = Lembur** [5]. Some reports also use **T = Terlambat** [6].
- Day types:
  - Talenta separates **Day Off**, **Rest Day** (a global shift type, auto-created and non-deletable, with its own overtime policy) and **Company/National Holiday** (calendar events) [7][8].
  - **Cuti Bersama** (joint leave) is entered via a dedicated flow and can be deducted from annual leave [9].
- Half-day:
  - Talenta time-off policies can be set to half day [8].
  - CATAPA has a setting for the **default attendance status when leave is not a full day** (usually treated as Present), which matters for per-day allowances [10].
- **DL (Dinas Luar), WFH, setengah hari (SH)**: widely used in Indonesian company recaps, but I didn't find them as fixed codes in vendor docs. **[UNVERIFIED]** Vendors handle them as configurable statuses, time-off types or request types, not hard-coded letters.

**How codes are derived (common pattern):**
1. Look up the employee's scheduled shift for the date (working day / day off / holiday).
2. Overlay approved leave or permission requests.
3. Overlay punches.
4. Compute late / early / missing flags.
5. Map to a status code.

An approved leave or izin overrides A. A day off with no punches is OFF, not A.

## 2. Rules

- **Late tolerance (grace period / dispensasi).** Configured per shift. Talenta example: schedule-in 09:00 with 30 minutes clock-in dispensation, so a 09:30 clock-in is not late. A separate **clock-out dispensation** covers early leave [7]. GajiHub sets *toleransi keterlambatan* on each *Jadwal Kerja* [11].
- **Valid punch window (attendance validation).** Talenta can restrict clock-in to at most N minutes before schedule-in, and clock-out to at most N minutes after schedule-out. Example: minimum clock-in 60 minutes with an 08:00 schedule means no clock-in before 07:00 [7].
- **Machine-data tolerance.** CATAPA only accepts machine punches within ±X hours of the shift. Example: an 08:00–17:00 shift with 2 hours tolerance accepts punches from 06:00 to 19:00; anything outside is ignored ("Unused"). CATAPA warns that the tolerance must cover the longest overtime and must not overlap the next shift [10].
- **Early leave (pulang cepat).** Talenta's `EO` code, plus a clock-out grace period [1][7].
- **Break time.**
  - Shifts have break start/end, and multiple breaks are possible [7].
  - Machines can emit break-out/break-in states [12].
  - Talenta overtime settings decide whether overtime can be claimed during breaks [13].
- **Minimum hours, 5-day vs 6-day week.** PP 35/2021 sets normal hours at **7 h/day for a 6-day week, or 8 h/day for a 5-day week (40 h/week)**. Work beyond that, or on weekly rest days and official holidays, is overtime [14].
- **Rounding.** Talenta overtime policies support rounding brackets, e.g. 20–39 minutes → 30 and 40–59 → 60, or "No rounding" [15]. I found no explicit rounding for late minutes. **[UNVERIFIED]** I assume it is per-minute: GajiHub advertises a per-minute lateness setting [11].
- **Cut-off period.**
  - Talenta separates the **attendance cut-off** (e.g. **21st–20th**, used for daily components: overtime, late deductions, meal allowance) from the **payroll cut-off** (e.g. 1st–31st, used for monthly salary and prorating). An "Attendance Pay Last Month" option pays daily components from the previous period [3].
  - CATAPA's default display period can end at month-end or on day N (e.g. the 25th gives 26 April – 25 May) [10].
- **Restricting back-dated input.** CATAPA can refuse attendance or overtime input before the current or previous cut-off [10].
- **Locking.**
  - CATAPA: "attendance data is locked once payroll for that month has been processed" [10].
  - Talenta: Lock / Unlock attendance by period, for everyone or selected employees, by Superadmin; a lock icon appears on locked rows [16].
- **Correction requests (koreksi absen / request attendance).**
  - **Talenta** [17]: employee picks a date; the shift is auto-resolved and can be chosen if there are multiple shifts. They may fill any of clock-in, break-start, break-end, clock-out, plus a reason and up to 5 attachments. It goes to the approval path; requests can cover early clock-in or late clock-out on a different day.
  - **CATAPA ESS** [18]: date, in/out pre-filled with the current punches (or the shift times if none), description, attachment. Status "Menunggu Persetujuan".
  - **Approval engines** [10]: sequential or non-sequential steps, plus auto-approve/reject after X days.
- **Forgot to clock out / incomplete data.**
  - Talenta flags `NCO` [1].
  - CATAPA has a "Kelola Data Absensi Tidak Lengkap" screen that lists employees with missing in/out for a period (max 31 days). HR can bulk-fill those days as Leave (from the annual balance) or as a configured Absent status [19].
  - CATAPA treats a single tap (in only or out only) from a machine as not a valid attendance record [20].
- **Auto clock-out.** None of the vendor docs I read describe automatic clock-out. The pattern is to flag `NCO` and let the employee file a correction. **[UNVERIFIED]** Some apps auto-close at shift end + N hours.
- **Reminders.** Talenta has clock-in/out reminders in the mobile app (found in a Talenta help-centre search result; I didn't read the article).

## 3. Shifts

- **Shift master** (Talenta) [7]:
  - name and code (immutable once used), schedule-in/out, break start/end, colour, label
  - attendance validation window and clock-in/out grace periods
  - multiple breaks
  - **auto overtime before/after**
  - location (geofence) and eligibility for shift-change requests
  - shifts that have been assigned cannot be edited, only deactivated
- **Schedule / pattern.** Every employee needs a base schedule with an **effective date**, even if they later work random shifts [21]. Shifts can be bulk-imported per date in a matrix (employee × date), and **multiple shifts per day** are supported [22].
- **Rosters.** CATAPA uses workgroups with a workgroup roster and per-employee roster overrides. A punch is "unread" if the employee has no roster or workgroup, or if the shift changed without updating the roster [20]. Changing a shift after attendance exists needs a separate **recalculation run** [23].
- **Night shift crossing midnight.**
  - Talenta: a shift such as 22:00 → 07:00 belongs to **the date the shift starts**, so the clock-out next morning still counts in that one shift [24]. Mobile uses an "**overnight reset time**" (e.g. 8 h): the shift remains selectable until shift-end + 8 h, and early clock-in for the next day's 00:00 shift opens at 16:00 the day before [25].
  - CATAPA: when a punch falls inside two shift or tolerance windows (e.g. 05:00 between "22:00–06:00 day 1" and "08:00–17:00 day 2"), a **shift-priority** setting (Previous / Next / As-is) decides which date it belongs to [10][26].
  - CATAPA "No Shift Attendance": a configurable **Day Start / Day End** (e.g. 20:00 → 19:59 next day) defines which punches belong to a day without a shift. Earliest punch = in, latest = out (FILO) [27].
- **Flexible hours, on-call.** Talenta has on-call schedules or shifts (seen in a Talenta help-centre search result). **[UNVERIFIED]** Flexible schedules are typically "minimum hours per day" with no late flag; I didn't find a vendor doc detailing this.
- **5- vs 6-day weeks** matter for working-day counts, absence and pro-rating bases (Talenta "Based on Working Days / Calendar Day / Custom / Amount" [28]), and for the overtime thresholds in PP 35/2021 [14].

## 4. Fingerprint machine data

**Raw data is one row per scan, not one row per day.**

- **ZKTeco PUSH / ADMS** (official PDF) [12]:
  - The device POSTs to `/iclock/cdata?SN=<serial>&table=ATTLOG&Stamp=<n>`.
  - Each record is `${Pin}\t${Time}\t${Status}\t${Verify}\t${Workcode}\t${Reserved}\t${Reserved}`, one record per line (LF).
  - The server replies `OK: <count>`.
  - The official example shows the same PIN scanning repeatedly a second apart, so **duplicates are normal**:
    ```
    1452    2015-07-30 15:16:28  0  1  0  0  0
    8965    2015-07-30 15:16:36  0  1  0  0  0
    ```
  - The device also polls `/iclock/getrequest` for commands such as `DATA UPDATE USERINFO PIN=…` and `REBOOT` [29][30].
- **Status (in/out state) codes:**
  - 0 = Check-in, 1 = Check-out, 2 = Break-out, 3 = Break-in, 4 = OT-in, 5 = OT-out [30][31].
  - Verify type examples: 0 = Password, 1 = Fingerprint, 4 = Card, 15 = Face [30]. Verify values vary by firmware.
  - ZKTeco's own WL-series manual lists the status codes as 0 = check-in, 1 = check-out, 4 = overtime check-in, 5 = overtime check-out, and verification codes as F (fingerprint), P (password) and I (card) [31].
- **USB `attlog.dat`.**
  - Tab-delimited `PIN, datetime, status, verify, …`, written to the root of the USB drive. Optional `user.dat` holds names [32].
  - The status flag is **not reliable across models**, so many tools ignore it and pair punches by time [32].
- **SDK pull over TCP/UDP port 4370.**
  - `pyzk` uses `ZK(ip, port=4370)` and `conn.get_attendance()`, which returns records with `uid, user_id, timestamp, status, punch` [33][34].
  - The Rust port documents the same struct as "a single attendance punch read from the device" [34].
- **Fingerspot (EasyLink SDK / Revo).**
  - The local EasyLink SDK service is a REST API (e.g. `http://localhost:7005`) with `getAllScanLogs`, `getNewScanLogs`, `deleteScanLogs` and user upload (`pin`, `nama`, `pwd`, `rfid`, `priv`, templates) [35].
  - Each scan-log record is `{SN, ScanDate, PIN, VerifyMode, IOMode, WorkCode}` [36].
- **Excel exports from vendor software.**
  - ZKTeco BioTime-style exports have the headers `AC-No., Name, Date, Time, State`, sometimes plus a machine-name column. Some exports put date and time together in `Time`. State values include Check In / Check Out / C/In / C/Out / Overtime In/Out / 0 / 1 [37].
  - When State is blank or holds only a verify method (FP, Face), first punch = in and last punch = out [37].
  - The older ZKTeco "Attendance Management" software log list has department, name, No., date/time, location ID, ID number etc., eight columns (taken from a search snippet of the manual) [38].
  - Indonesian Solution X100C/X105 machines ship their own software; I didn't find their exact export column layout. **[UNVERIFIED]** Likely ZK-derived columns: No / ID / Nama / Tanggal-Jam / Status / Verifikasi.
- **How HRIS turn punches into a daily record:**
  - CATAPA uses **First In, Last Out**: only 2 of all punches become clock-in/out, and the rest stay as raw data [10]. Imported punches are split into **Used** and **Unused** tabs [39].
  - Talenta's "Attendance Machine" import profile is a configurable parser [40]:
    - Single Row (in/out in separate columns) vs **Multiple Row** (one row per scan)
    - starting row, file type (.csv/.txt/.xlsx/.xls/.dat), delimiter
    - column positions and lengths for barcode (PIN), date and time; date/time formats
    - in/out flag column and characters (e.g. `i`/`o`, break `S`/`E`), or a **Range** mode (minutes after schedule-in or before/after schedule-out)
    - "attendance on day off" toggle and a "Time Compare" mode that matches each timestamp to the nearest scheduled in/out
  - Talenta's fingerprint import goes back up to 4 months and cannot run concurrently with payroll [41].
- **Machine PIN ↔ employee mapping.**
  - Talenta's import uses a "Barcode" column [40].
  - In practice the machine PIN (enroll number) must map 1-to-1 to an employee field and should not change after enrolment [32]. ZKTeco PINs are per device, so with several machines the key is really `(device_sn, pin)`. **[UNVERIFIED]**

## 5. Recap / report formats HR expects

- **Monthly matrix (manual or Excel tradition):** one row per employee, columns for days 1–31 holding codes (H/S/I/A/C/L), then COUNTIF totals for Hadir, Sakit, Izin, Alpa, Cuti, Lembur (days), plus overtime hours [5].
- **Payroll-ready summary per employee per period** [6]:
  - effective work hours, total lateness, early leave, overtime
  - counts of cuti, sakit, izin and alpha
  - an audit trail, with statuses kept separate from work hours
- **Talenta Attendance Report (XLS)** [1]: per employee, per date range, filterable by branch or department; shows the daily codes above. The employee attendance log shows date, shift, schedule in/out, actual in/out, overtime, attendance code and leave code [42]. "Time reports" separates the **Attendance report** from the **Overtime report** [43].
- **CATAPA "Rekap Absensi Menurut Status Absensi":** period-based, up to 20 selectable status columns, Excel export limited to a 1-month period [44].
- **Daily report / dashboard:** who is present, late or absent today. Talenta's "Away" shows absent or on day off [45][46].
- **Suggested monthly columns for us** (my synthesis of [1][5][6]): `NIK, Nama, Dept, Hari Kerja, Hadir, Telat (x), Telat (menit), Pulang Cepat (x/menit), Alpha, Izin, Sakit, Cuti, DL, WFH, Libur/Off, Tidak Absen Pulang, Lembur (jam), Lembur (jam dibayar setelah pembulatan)`.

## 6. Overtime auto-detection vs approved requests

- **Talenta auto overtime (per shift):**
  - "Overtime Before": a clock-in inside the window *[schedule-in − X, schedule-in]* is automatically overtime **without request/approval**.
  - "Overtime After": the same for clock-out inside *[schedule-out, schedule-out + Y]* [7].
- **Talenta request/plan mode:**
  - Overtime is paid **only if there is check-in and check-out data as validation** [13].
  - Admins can enable **overtime planning** (assigned in advance with approval), allow requests without a plan, and **limit claims to the planned duration** [13].
  - There are rules for overtime during breaks, and an option limiting each employee to one pending overtime request [13].
- **Talenta maximum-overtime rules:** daily (working day vs day off/holiday), weekly and monthly caps, plus a **cap on the overtime amount per payroll period**. Caps count requested hours, not paid hours [47].
- **Talenta overtime policy** [15]:
  - compensation type: paid, **overtime leave (cuti pengganti)** or combined
  - rounding brackets
  - hourly vs daily rate
  - formula: base salary + allowances ÷ coefficient, with back-pay recalculation
- **CATAPA:**
  - "**Lateness reduces overtime hours**": a late employee's overtime is first reduced by the minutes they were late [10].
  - Overtime payment policy: allowance only, replacement leave only, or both [10].
  - Overtime done in time slots; ESS approval [10][48].
- **Legal limits (PP 35/2021):** overtime max **4 h/day and 18 h/week**, excluding work on weekly rest days and official holidays [14]. Pay multipliers follow the PP (e.g. on rest days in a 5-day pattern, hours 1–8 at 2× the hourly wage) [49].
- **Recommended logic:**
  - `detected_ot = max(0, schedule_in − actual_in − allowed_early) + max(0, actual_out − schedule_out)`, where whole days off or holidays count as overtime.
  - `payable_ot = min(detected_ot, approved_request_or_plan)`, then subtract lateness if the policy says so, round, and apply the caps.
- Note: a news snippet mentions a newly passed *UU Ketenagakerjaan* [50]. **[UNVERIFIED]** Whether it changes PP 35/2021's hours: put the limits in config, not code.

---

## Gaps in the current module (ranked) with data-model changes

1. **Raw punches aren't stored separately from daily results.** The importer assumes one row per day with in/out, but every machine export and push is one row per scan with duplicates [12][32][37]. Data changes:
   - `attendance_devices` (id, serial_number, name, location, protocol enum `adms|sdk4370|usb|easylink`, timezone, last_stamp)
   - `device_user_maps` (device_id, machine_pin, employee_id, unique(device_id, machine_pin)), or a global `employees.machine_pin` if there is one device
   - `attendance_punches` (id, employee_id nullable, device_id nullable, machine_pin, punched_at datetime, state tinyint 0–5 nullable, verify_mode, work_code, source enum `machine|import|mobile|web|admin|correction`, raw_line, import_batch_id, is_used bool, unique(device_id, machine_pin, punched_at))
   - `import_batches` (file name, format profile, row counts, errors)
2. **No shifts or schedules; late is a single global 08:00.** Data changes:
   - `shifts` (code, name, start_time, end_time, crosses_midnight bool, break_start, break_end, late_grace_min, early_grace_min, earliest_in_min, latest_out_min, auto_ot_before_max_min, auto_ot_after_max_min, min_work_minutes, is_flexible, is_day_off)
   - `work_patterns` (name, cycle_days) and `work_pattern_days` (pattern_id, day_index, shift_id) for 5-day/6-day weeks and rotating rosters
   - `employee_schedules` (employee_id, pattern_id, effective_from, effective_to, cycle_start_date)
   - `roster_overrides` (employee_id, date, shift_id): the materialised per-date shift
3. **Day result is too thin and has no status codes.** Replace or extend `attendances` into `attendance_days` (employee_id, work_date, shift_id, scheduled_in, scheduled_out as full datetimes so night shifts work, actual_in, actual_out, in_punch_id, out_punch_id, late_minutes, early_out_minutes, work_minutes, break_minutes, ot_detected_minutes, status_code, flags json/bits for NCI/NCO/LI/EO, leave_request_id, is_locked, calculated_at, unique(employee_id, work_date)). Add `attendance_statuses` (code, name, type enum `present|absent|leave|off|holiday`, max_late_minutes, counts_as_present, paid bool, requires_attachment, show_in_ess), seeded with H, A, I, S, C, CT, DL, WFH, OFF, LN (libur nasional), CB (cuti bersama), SH (½ day) [1][4][5].
4. **No pairing or recalculation engine for night shifts.** You need a service that assigns punches to a `work_date` using shift windows and a tolerance or overnight reset, plus a previous/next shift-priority rule and FILO [10][24][25][27]. It should be re-runnable after schedule changes [23]. Config: `attendance_settings` (machine_tolerance_minutes, overnight_reset_hours, shift_priority enum, pairing_mode enum `filo|state_flag|nearest`, day_start, day_end).
5. **No correction requests or approval.** Data changes:
   - `attendance_requests` (employee_id, work_date, shift_id, requested_in, requested_out, requested_break_start/end, reason, attachment_path, status enum `pending|approved|rejected|cancelled`, submitted_at)
   - `approvals` (polymorphic approvable, step, approver_id, action, acted_at, note)
   - on approval, write a punch with `source=correction` and recalculate the day [17][18]
6. **No leave / izin / sakit / DL integration.** Data changes: `leave_types` (code, name, paid, deducts_balance, half_day_allowed, requires_attachment, max_days), `leave_requests` (employee_id, type_id, start_date, end_date, half_day enum `am|pm|null`, status, approver) and `leave_balances`. The day status should come from an approved leave first [2][10].
7. **No holidays or calendar.** Add `holidays` (date, name, type enum `national|cuti_bersama|company`, deduct_annual_leave bool) so absent days on holidays aren't A [8][9].
8. **No cut-off periods or locking.** Add `attendance_periods` (code e.g. `2026-11`, start_date e.g. 21 Oct, end_date e.g. 20 Nov, status enum `open|locked|closed`, locked_by, locked_at). Block edits, imports and approvals into locked periods, with unlock requiring admin and an audit entry [3][10][16].
9. **No overtime module.** Data changes:
   - `overtime_requests` (employee_id, work_date, planned_start, planned_end, type enum `before|after|dayoff`, reason, status, approved_minutes)
   - `overtime_policies` (rounding_brackets json, deduct_late bool, daily_cap, weekly_cap, monthly_cap, compensation enum `paid|toil|both`)
   - computed `attendance_days.ot_payable_minutes` [7][10][13][14][15][47]
10. **Recap is missing.** Build `attendance_recap` as a query or materialised table per (employee_id, period_id) with hadir, telat_count, telat_minutes, pulang_cepat_count/minutes, alpha, izin, sakit, cuti, dl, wfh, off, nco_count, ot_minutes, ot_payable_minutes. Export the 1–31 matrix plus totals, and a daily report [1][5][6][44].
11. **Admin clocking people in has no audit trail.** Record `source`, `created_by` and the reason on every punch or day edit, and keep an `attendance_audits` table (who, what, old→new) [6].
12. **Importer is rigid.** Add `import_profiles` (name, layout enum `single_row|multi_row`, start_row, delimiter, file_type, column map for pin/date/time/state, date_format, time_format, in_flag, out_flag) modelled on Talenta's Attendance Machine setting [40]. Handle ZK `attlog.dat`, BioTime-style `AC-No./Name/Date/Time/State` and Fingerspot `{PIN, ScanDate, VerifyMode, IOMode}` [32][36][37].
13. **Optional: live ingestion.** Add a `/iclock/cdata` + `/iclock/getrequest` ADMS endpoint in Laravel (reply `OK: n`), or a scheduled `pyzk`/PHP pull over port 4370, or EasyLink polling [12][29][33][35].
14. **Optional: geofence, selfie, mobile.** Skip for the portfolio; mention as future work [7].

Minimum viable set for a convincing portfolio: items 1–5, 8 and 10. Those cover the realistic flow of raw punches → shift-aware pairing → status codes → correction approval → locked monthly recap.

---

## Sources
1. Talenta – Mengelola Laporan Kehadiran (Attendance Report): https://help-center.talenta.co/hc/id/articles/12523777490457-Bagaimana-Cara-Mengelola-Laporan-Kehadiran-Attendance-Report
2. Talenta – Manage Absence Deduction: https://help-center.talenta.co/hc/en-us/articles/42908973074329-How-to-Manage-Absence-Deduction-in-Attendance-Menu
3. Talenta – Cut Off & Tax Settings: https://help-center.talenta.co/hc/id/articles/11346410764825-Bagaimana-Cara-Mengelola-Pengaturan-Cut-Off-Tax-Settings
4. CATAPA – Setup Attendance Status: https://help.catapa.com/articles/setup-attendance-status-pada-modul-time-management-abb3ec9a-066e-49e7-aefe-6020a3aefdde
5. PayrollBozz – Format Rekap Absensi: https://www.payrollbozz.com/alat-gratis/template-surat/rekap-absensi/
6. Zemangat – Mengolah Rekap Kehadiran Bulanan: https://zemangat.com/id/blogs/cara-mengolah-hasil-rekaptulasi-kehadiran-bulanan-agar-siap-payroll (plus ScaleOcean snippet for "T = Terlambat": https://scaleocean.com/id/blog/belajar-bisnis/laporan-absensi-karyawan)
7. Talenta – Add and Make Shifts: https://help-center.talenta.co/hc/en-us/articles/11230365548441-How-to-Add-and-Make-Shifts-on-the-Settings-Menu
8. Talenta – FAQs Time Management: https://help-center.talenta.co/hc/en-us/articles/9351303115545-FAQs-Time-Management
9. Talenta – Input Joint Leave in Attendance: https://help-center.talenta.co/hc/en-us/articles/9290252916249-How-to-Input-Joint-Leave-in-Attendance
10. CATAPA – Pengaturan Policy Manajemen Waktu: https://help.catapa.com/articles/pengaturan-policy-manajemen-waktu-3a101ecc-3df1-43af-8933-fa814f0b058b
11. GajiHub – Fitur Keterlambatan Per-menit: https://gajihub.com/detail-faq/bagaimana-cara-mengatur-fitur-keterlambatan-per-menit/
12. ZKTeco Attendance PUSH Communication Protocol (2020) mirror: https://github.com/daniel-mekuria/zk_server/blob/main/604032067-Attendance-PUSH-Communication-Protocol-20200325.txt
13. Talenta – Overtime General Settings: https://help-center.talenta.co/hc/en-us/articles/11446032209305-How-to-Manage-Overtime-in-Settings-Menu
14. PP 35/2021 (JDIH Kemnaker): https://jdih.kemnaker.go.id/asset/data_puu/PP352021.pdf
15. Talenta – Overtime Policy Settings: https://help-center.talenta.co/hc/en-us/articles/11450190285465-How-to-Manage-Overtime-Policy-Settings
16. Talenta – Lock Attendance Data: https://help-center.talenta.co/hc/en-us/articles/36009368366105-How-to-Lock-Attendance-Data
17. Talenta – Request Attendance: https://help-center.talenta.co/hc/id/articles/9133874017689-Bagaimana-Cara-Melakukan-Request-Attendance
18. CATAPA – Koreksi Data Kehadiran via ESS: https://help.catapa.com/articles/langkah-pengajuan-koreksi-data-kehadiran-melalui-ess-82a7e870-592b-4ac5-9a01-db7b5d86f219
19. CATAPA – Data Absensi Tidak Lengkap: https://help.catapa.com/articles/cara-mengelola-data-absensi-karyawan-yang-tidak-lengkap-242906cf-ed30-415c-81d1-9ce7c7bbd134
20. CATAPA – Data Mesin Absensi Tidak Terbaca: https://help.catapa.com/articles/langkah-mengatasi-data-mesin-absensi-karyawan-yang-tidak-terbaca-sebagai-data-kehadiran-b5ba9f08-b1d9-4ca7-bbf7-0928d7d78fda
21. Talenta – Make a Schedule: https://help-center.talenta.co/hc/en-us/articles/9089869733273-How-to-Make-a-Schedule-on-the-Settings-Menu
22. Talenta – Import Shift dan Attendance: https://help-center.talenta.co/hc/id/articles/9289508418457-Bagaimana-Cara-Import-Shift-dan-Attendance-Karyawan
23. CATAPA – Perubahan shift pada tanggal dengan data absensi: https://help.catapa.com/articles/perubahan-shiftjadwal-pada-tanggal-dengan-data-absensi-01a1639b-abb5-70c9-9eae-6b339f99b1d5
24. Talenta blog – Overnight Shift: https://www.talenta.co/blog/cara-mudah-atur-shift-malam-dengan-attendance-by-talenta/
25. Talenta – Overlapping Shifts in Live Attendance: https://help-center.talenta.co/hc/en-us/articles/12548482784153-How-to-Clock-In-and-Clock-Out-for-Overlapping-Shifts-in-Live-Attendance-on-Talenta-Mobile
26. CATAPA – Rilis 09 Okt 2026 (shift priority): https://help.catapa.com/articles/rilis-09-okt-2026-01a13021-337e-741b-bbd9-057481fb7393
27. CATAPA – Absensi Tanpa Shift: https://help.catapa.com/articles/absensi-tanpa-shift-no-shift-attendance-019f3819-cee0-73da-ac31-3400a9fd204e
28. Talenta – Basic Settings for Attendance Calculation: https://help-center.talenta.co/hc/en-us/articles/11413201536665-How-to-Manage-Basic-Settings-for-Attendance-Calculation
29. EasyTime – ZKTeco ADMS Protocol: https://www.easytimehr.com/docs/developer-adms
30. zkteco-adms-server wire format: https://github.com/Vibhav-Aggarwal/zkteco-adms-server/blob/main/docs/wire-format.md
31. ZKTeco WL Series User Manual (status codes, from a search snippet): https://zkteco.com.hk/download/WL%20Series%20User%20Manual%20V1.0.pdf ; also https://github.com/s0x90/zkteco-adms
32. ZKTeco USB attlog.dat DTR tool README: https://github.com/jaybhee84/Zee-Time-Records-Official
33. pyzk README: https://github.com/fananimi/pyzk (raw: https://raw.githubusercontent.com/fananimi/pyzk/master/README.md)
34. zkteco Rust crate Attendance struct: https://docs.rs/zkteco/latest/zkteco/struct.Attendance.html
35. easylink-js (Fingerspot EasyLink SDK): https://github.com/dewadg/easylink-js
36. fingerplus scanlog.go (Fingerspot EasyLink): https://github.com/ariefrahmansyah/fingerplus
37. WatheeqaHR – ZKTeco Attendance Excel Export headers: https://www.watheeqahr.com/zkteco-attendance-excel-export
38. ZKTeco Attendance Management Software manual (search snippet): https://manualzilla.com/doc/5705096/zkteco-attendance-management-software-user-manual
39. CATAPA – Upload Attendance Machine Data: https://help.catapa.com/articles/cara-upload-attendance-machine-data-unggah-data-mesin-absensi-cff61c9c-9d2f-4e7f-ab45-803e78291e51
40. Talenta – Set Attendance Machine: https://help-center.talenta.co/hc/en-us/articles/11482059974169-How-to-Set-Attendance-Machine-on-the-Attendance-Setting-Menu
41. Talenta – Import Fingerprint: https://help-center.talenta.co/hc/en-us/articles/16621578023833-How-to-Input-Employee-Attendance-Data-with-Import-Fingerprint
42. Talenta – Manage Attendance Logs: https://help-center.talenta.co/hc/en-us/articles/9205549295897-How-to-Manage-Attendance-Logs
43. Talenta – Download Time Report: https://help-center.talenta.co/hc/en-us/articles/52443131987609-How-to-Download-Time-Report
44. CATAPA – Rekap Absensi Menurut Status: https://help.catapa.com/articles/laporan-rekap-absensi-menurut-status-absensi-attendance-recap-by-attendance-status-03c3fb34-ca5c-4058-a198-743213762e65
45. Talenta – Sekilas tentang Menu Attendance: https://help-center.talenta.co/hc/id/articles/9190479228313-Sekilas-tentang-Menu-Attendance
46. Talenta – New Attendance Dashboard Present/Not Present (title only, from search): https://help-center.talenta.co/hc/en-us/articles/21437703434521-New-Attendance-Dashboard-Present-and-Not-Present-Overview
47. Talenta – Maximum Overtime Settings: https://help-center.talenta.co/hc/en-us/articles/62384624885145-How-to-Manage-Maximum-Overtime-Settings
48. CATAPA – Lembur dengan Cuti Pengganti: https://help.catapa.com/articles/langkah-membayarkan-lembur-dengan-cuti-pengganti-55890b63-25f5-4220-a915-a4cc90175d4c
49. Bisnis.com – Aturan Lembur (PP 35/2021 multipliers, snippet): https://ekonomi.bisnis.com/read/20260201/12/1949069/catat-begini-aturan-lembur-dan-cara-hitung-upah-lembur
50. Detik – UU Ketenagakerjaan disahkan (snippet): https://www.detik.com/jatim/berita/d-8696354/uu-ketenagakerjaan-disahkan-ini-aturan-jam-kerja-di-indonesia

### How I gathered this / limits
- Talenta articles came from the Zendesk JSON API (`/api/v2/help_center/{locale}/articles/{id}.json`). Their HTML pages time out in the browser and `web_extract` cuts them at about 3 KB.
- CATAPA pages are server-rendered and were read in full with curl.
- Gadjian, KantorKu, LinovHR and GreatDay offer only marketing or blog pages with no detailed rule docs, so they aren't cited for rules.
- I couldn't find exact export layouts for Solution X100C/X105 or Fingerspot Revo (see the UNVERIFIED marks).
