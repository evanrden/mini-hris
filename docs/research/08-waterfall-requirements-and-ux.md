# Waterfall review A: Requirements (Phase 1) + Usability/QoL (Phase 5)

Project: `C:/Users/LEGION/Documents/mini-hris` at commit `321a5fe` (Step 3.6). `git status` was clean before and after this review, and no project files were changed.
Sources read: docs/research/01, 02 (grepped for hours, holidays and PDP), 05, 06, and the headings of 04 and 07 so that code-review items aren't repeated. Screens checked: 15 PNGs in `C:/Users/LEGION/AppData/Local/hermes/cache/scratch/waterfall_ui/png/` (`png/…` below) plus the matching `html/…`.

**Legend.** Status: **Met / Partly / Not met / Wrong** (Wrong means it does something incorrect, which is worse than missing). Severity: **H/M/L**. Effort: **S** (under 2 h), **M** (half a day to 2 days), **L** (several days). **QW** = quick win (S effort, M or H value).

Paths are shortened: `EMP` = `resources/views/pages/employees/⚡index.blade.php`, `ATT` = `resources/views/pages/attendance/⚡index.blade.php`, `DASH` = `resources/views/pages/⚡dashboard.blade.php`, `DEP` = `resources/views/pages/departments/⚡index.blade.php`, `SIDEBAR` = `resources/views/layouts/app/sidebar.blade.php`.

---

## PHASE 1: Requirements vs what is built

### 1.1 Employees (master data, lifecycle)

| # | Requirement (source) | Status | Evidence | Sev | Eff | Fix |
|---|---|---|---|---|---|---|
| R1 | Employment status uses the legal terms **PKWT / PKWTT**. Interns are a separate engagement (*pemagangan*), not an employment status (06 §3, §7.1; UU 27/2026) | **Wrong** | `app/Models/Employee.php:46` `['permanent','contract','intern']`; migration `2026_11_10_080917…:19` | H | M | Rename to `pkwtt`/`pkwt`, with labels "Tetap (PKWTT)" and "Kontrak (PKWT)". Move interns to a separate `engagement_type` (`employee`/`magang`). Migrate the data. |
| R2 | **PKWT contract end date** and history: ≤2 y + 2×≤1 y, ≤4 y in total, ≥7-day extension notice (06 §3) | **Not met** | No `contract_end`, only `end_date` = "Last working day" (`EMP:387`) | H | M–L | Add an `employment_contracts` table (type, number, start, end, sequence). Validate: PKWT requires an end date and stays within the 4-year cap. Add a dashboard widget for contracts ending in 30/60/90 days. |
| R3 | **Probation**: PKWTT only, ≤3 months; never on PKWT (06 §3, Pasal 86/92) | **Not met** | No field | M | S–M | Add `probation_end_date`, and reject it when the type is PKWT or when it is later than join + 3 months. Add a "Probation ending" widget. |
| R4 | **NIK (KTP)**: 16 digits, unique, cross-checked against birth date and gender (06 §1) | **Not met** | Migration `…080917:11-24` has no `nik`. The comment at `:13` calls `employee_number` "NIK karyawan", which conflicts with doc 06, where NIK means the KTP number | H | M | Add `nik` (encrypted cast + `nik_hash` unique), `birth_date`, `gender`, and validators. Change the comment to "Nomor Induk Karyawan (employee ID), not the KTP NIK". |
| R5 | **NPWP**: 16 digits, `npwp_is_nik` flag (06 §1, PMK 112/2022) | **Not met** | No field | M | S | Add a nullable `npwp` (16 digits; store old 15-digit values and flag them). |
| R6 | **BPJS Kesehatan (13 digits) / BPJS TK (11 digits)** numbers (06 §1) | **Not met** | No field | M | S | Two nullable columns. Show a warning, not a hard error, when the length is wrong. |
| R7 | **PTKP**: 12 codes including K/I/0–3, fixed per tax year (06 §1) | **Partly** | `Employee.php:49` has only 8 codes. There's a select in the form (`EMP:389-393`) | L | S | Add `K/I/0`–`K/I/3`. Later, add `employee_tax_profiles(tax_year, ptkp)`. **QW** |
| R8 | Religion, marital status, KTP/domicile address, bank account, emergency contact (06 §1: needed for THR timing, PTKP and payroll transfer) | **Not met** | Form `EMP:365-394` | M | M | Add them in stages. Bank account and religion are needed before payroll and THR. |
| R9 | Org: company → branch/estate → department → position + **manager** (06 §2; plantations need estate/branch) | **Partly** | Department only, and position is free text (`EMP:149`) | M | M | Add `branches` (estate/mill/HO, **with timezone**, see R20) and `manager_employee_id`. |
| R10 | Exit data: resign submitted date, ≥30-day notice, exit type and reason, rehire flag (06 §3) | **Partly** | `end_date` exists. "Deactivate" sets it to **today** with no reason (`EMP:247-248`, modal text `EMP:411-413`) | M | M | Use an offboarding modal: last working day (default today, editable), exit type (resign/PKWT ended/PHK/retirement/death), reason, and a notice-days warning. |
| R11 | Never hard-delete people with history; keep records for 10 years (06 §3, UU KUP) | **Met** | `EMP:231-251`, plus the restrict FK in migration `2026_11_11_090000…:95-98` | — | — | — |
| R12 | Employment derived from dates (no drifting `is_active`) | **Met** | `Employee.php:16-21,120-158` | — | — | — |
| R13 | Duplicate-safe identifiers (employee no., email, machine PIN unique) | **Met** | `EMP:143-146` | — | — | — |
| R14 | Bulk employee import with dry run and error report (06 §4, every vendor) | **Not met** | Only attendance has an import | M | M | Reuse the two-step import pattern from attendance. |
| R15 | Indonesian phone normalisation | **Met** | `EMP:204-209` | — | — | — |

**Conflict, behaviour vs comment:** `EMP:247` keeps a past `end_date`, but if an employee already has a **future** planned last day (badge "Leaving 30 Nov", `EMP:337`), clicking the trash icon silently moves it to **today**. The modal says "Today becomes their last working day" without showing the planned date. Sev M, Eff S. Fix: offer "Keep planned date (30 Nov)" vs "End today". **QW**

### 1.2 Departments

| # | Requirement | Status | Evidence | Sev | Eff | Fix |
|---|---|---|---|---|---|---|
| R16 | Department CRUD with unique code; can't delete while it has people | **Met** | `DEP:40-80` | — | — | — |
| R17 | Headcount shown consistently | **Wrong** | `DEP:20` `withCount('employees')` counts **former** employees too, but the dashboard counts current only (`DASH:21`), and the link `DEP:105` opens a list of current employees, so the numbers disagree | M | S | `withCount(['employees' => fn($q) => $q->current()])`, plus a muted "+N former" note. **QW** |
| R18 | Hierarchy (parent unit), head of department, cost center (06 §2) | **Not met** | `DEP:13-15` code+name only | L | M | Add `parent_id` and `head_employee_id`. |

### 1.3 Attendance day view + clock in/out

| # | Requirement (source) | Status | Evidence | Sev | Eff | Fix |
|---|---|---|---|---|---|---|
| R19 | **Weekends and public holidays are not "Absent (A)"**. A day off with no punches is OFF (05 §1, "Day off with no punches is OFF, not A"; 02: 17 national holidays in 2026 + cuti bersama) | **Wrong** | `app/Services/AttendanceStats.php:24-34` counts every employed person without a row. Sunday 08 Nov shows **Absent 37** (`png/attendance_weekend_light_1400x800.png`). The seeder itself skips weekends (`database/seeders/AttendanceSeeder.php:26`), so the code knows they're days off | **H** | S (weekend) / M (holidays) | Add `config('hris.work_days')` (e.g. `[1,2,3,4,5]`, or 6 days for estates) and a `holidays` table seeded from the SKB 2026/2027. `forDay()` returns `absent = 0` and `day_type = 'off'/'holiday'`, and the page shows a "Libur / Hari libur nasional: …" banner. **QW (weekend part)** |
| R20 | **Timezone per site**: WIB/WITA/WIT. First Resources has estates in Riau (WIB), and in West Kalimantan (WIB) and East Kalimantan (WITA) | **Not met / Wrong for WITA sites** | One global `Asia/Jakarta` (`config/app.php:68`), web clock-in uses `now()` (`ATT:117,148`), and late is checked against a wall-clock 08:00 (`app/Models/Attendance.php:69-83`). An 08:05 WITA clock-in is stored as 07:05 and counted as on time. No timezone is shown on screen (`ATT:268`) | H | M | Add `branches.timezone`. Store UTC instants, compute `work_date` and late in the branch's timezone, and show "08:00 WITA". At the very least, show "WIB" next to every time now. **QW (label)** |
| R21 | Working hours: **40 h/week = 8 h × 5 days or 7 h × 6 days**. Saturday work is common in plantations (02, UU 27/2026 Pasal 115; 05 §2) | **Partly** | A single global 08:00–17:00 (`config/hris.php:9-10`). No work pattern, no 6-day week, no shift | M | M | Add `work_patterns` (5-day 08:00–17:00 with a 1 h break; 6-day 07:00–15:00 Mon–Fri + Sat to 12:00) assigned per employee or branch. Shifts come later (05 gap #2). |
| R22 | Late rule with tolerance (*toleransi keterlambatan*), counted per minute | **Met** | `Attendance.php:74-91`, `config/hris.php:17` | — | — | — |
| R23 | Status codes H/A/NCO/LI/EO etc. (05 §1) | **Partly** | Badges are On time/Late/Working/No clock out (`ATT:346-353`). There's no Early-out, and the export collapses late+no-clock-out into "No clock out" (`app/Services/AttendanceSpreadsheet.php:70-74`, so lateness is lost) | M | S | Compute flags independently (`late`, `nco`, `early_out`) and export them as separate columns. Add EO against `work_end`. |
| R24 | Hours worked exclude the break | **Wrong (minor)** | `Attendance.php:94-101` raw in→out (07:30–17:00 = 9.5 h) | L | S | Subtract `config('hris.break_minutes', 60)` when the span is over 4 h (≥30-min break after 4 h, doc 02). |
| R25 | Absent list: HR must see **who** is absent or not yet in (Talenta "Away", 05 §5) | **Not met** | The table only lists people who have rows (`ATT:335-365`). The absent count has no names, and the dashboard card "Not clocked in" links to this page (`DASH:62`), where those people aren't shown | H | S | Append employed-but-absent rows (greyed, badge "Belum hadir" before the cut-off, "Alpa" after), or add a tab "Hadir / Belum hadir". **QW** |
| R26 | Clock-in audit trail: source, who entered it, reason (05 gap #11; PDP Pasal 31) | **Not met** | `attendances` has no `source`/`created_by` (migration `…084858`). Punches have a `source`, web clock-ins don't | M | S–M | Add `source` (`web_admin`/`import_rows`/`machine`) and `created_by` to `attendances`. Show "Entered by Evan, 07:52" in a tooltip. |
| R27 | Corrections / editing a past day with a reason and approval (05 §2) | **Not met** | Past days are read-only (`ATT:59-64`, `:307`). The only fix is a re-import | M | M | Add "Koreksi" per row: edit in/out + a required reason, with an audit log. |
| R28 | Night shift / cross-midnight pairing (05 §3) | **Not met** | Pairing is per calendar date | L | L | Future step (shift windows). Mention it in the README as a known limit. |
| R29 | Period lock after payroll (05 §2) | **Not met** | — | L | M | Later, with payroll. |

### 1.4 Import / export of day rows

| # | Requirement | Status | Evidence | Sev | Eff | Fix |
|---|---|---|---|---|---|---|
| R30 | Template download, dry-run preview, per-row errors, confirm, transaction (06 §4, vendors) | **Met** | `ATT:167-244`; `png/import_rows_preview_light_1400x1200.png` | — | — | — |
| R31 | DD/MM/YYYY dates, `;` CSV, Excel serials | **Met** | `ATT:438` "Dates are read as day/month/year"; SpreadsheetReader | — | — | — |
| R32 | **Downloadable error report** (the vendor pattern: fix the rows, re-upload) | **Not met** | Errors are only shown in a 12-rem scroll box (`ATT:421-425`), and after saving only a count is kept (`ATT:232`, `png/import_result_light_1400x1000.png`) | M | S | Add a "Download error rows (.xlsx)" button that writes the original row + a "Keterangan error" column. **QW** |
| R33 | Monthly **recap** export (matrix 1–31 with H/S/I/A/C + totals; 05 §5) | **Not met** | The export lists raw rows only (`AttendanceSpreadsheet.php:50-77`). **Absent people and days don't appear at all** | H | M | Add "Rekap bulanan" export: NIK, Name, Dept, Hari kerja, Hadir, Telat (x/min), Alpa, Tidak absen pulang, one column per day. |
| R34 | Export filename and headers in Bahasa | **Partly** | `attendance-2026-11-10.xlsx`, headers "Employee number…" (`AttendanceSpreadsheet.php:53`) | L | S | Use `absensi-…xlsx` and Indonesian headers once the locale switch is done. |

### 1.5 Fingerprint scan import

| # | Requirement (05 §4) | Status | Evidence | Sev | Eff | Fix |
|---|---|---|---|---|---|---|
| R35 | One row per scan, duplicates normal, FILO pairing, raw punches kept, Used/Unused | **Met** | `app/Services/ScanLogImport.php`; preview text "13 scans become 3 attendance days. 10 extra scans … kept as raw data" (`png/import_scans_preview_light_1400x1100.png`); scans tooltip `ATT:354-357` | — | — | — |
| R36 | PIN ↔ employee mapping, unmapped PIN reported | **Met** | Error "PIN 77 is not linked to an employee (3 scans). Add the PIN on the employee's page under Machine PIN." | — | — | — |
| R37 | Multiple devices: key `(device_sn, pin)` + device timezone | **Not met** | Global `employees.machine_pin` | M | M | Add `attendance_devices(sn, branch_id, timezone)`. This matters for multi-estate groups (ties to R20). |
| R38 | A single tap (in only) is not a valid day (CATAPA, 05 §2) | **Partly** | A single scan becomes a day with no clock-out | L | S | Flag as NCO/"Scan tunggal" in the preview and the recap. |

### 1.6 Dashboard

| # | Requirement (06 §6, 05 §5) | Status | Evidence | Sev | Eff | Fix |
|---|---|---|---|---|---|---|
| R39 | Today: present / late / not in | **Met** (but see R19, R25) | `DASH:57-69`; `png/dashboard_light_1400x1000.png` | — | — | — |
| R40 | Headcount by dept and by status | **Met** | `DASH:71-95` | — | — | — |
| R41 | Contracts expiring 30/60/90, probation ending, new hires/leavers this month, birthdays/anniversaries, data-completeness (missing NIK/NPWP/BPJS) | **Not met** | — | M | M | Add after R2/R3/R4. A "Kontrak berakhir ≤30 hari" card is the single most HR-recognisable widget. |
| R42 | Same numbers as the attendance page | **Met** in value, **Partly** in wording | `DASH:62` "Not clocked in" vs `ATT:298` "Absent" for the same number | L | S | Use one term. Before work_start+tolerance call it "Belum hadir"; after the cut-off, "Alpa". **QW** |

### 1.7 Login / auth (registration closed) and PDP

| # | Requirement | Status | Evidence | Sev | Eff | Fix |
|---|---|---|---|---|---|---|
| R43 | Public self-registration off; accounts created by HR | **Met** | `config/fortify.php:166` commented out; login footer "No account? Ask your HR administrator." (`resources/views/pages/auth/login.blade.php:59-63`) | — | — | — |
| R44 | **Roles / least privilege**: salary, bank and NIK hidden from non-payroll users (06 §5, PDP Pasal 35/39; 03: "How do you secure salary data?" is a listed interview question) | **Not met** | Every authenticated user sees **base salary** for everyone (`EMP:314,341`) and can edit or deactivate anyone. Routes only use `auth, verified` (`routes/web.php:8`) | **H** | M | Add a `role` column (`hr_admin`, `hr_staff`, `viewer`), Gates `view-salary`/`manage-employees`, hide the salary column and field without the permission, and add a policy test. |
| R45 | Audit log of views/exports/changes of personal data (PDP Pasal 31) | **Not met** | — | M | M | `audit_logs` via model events + export event. |
| R46 | Uploaded personal-data files deleted after use | **Met** | `ATT:178-183,235,248-250` | — | — | — |
| R47 | Account self-deletion makes no sense for the only HR admin | **Wrong** | Profile page embeds `<livewire:pages::settings.delete-user-form />` (`resources/views/pages/settings/⚡profile.blade.php:129`) | M | S | Remove it. The admin can lock themselves out and the demo dies. **QW** |
| R48 | Bahasa Indonesia UI and Indonesian date format (target users are Indonesian HR admins) | **Not met** | `APP_LOCALE=en` (`.env.example:7`), no `lang/` directory, English strings throughout. Mixed date APIs: `translatedFormat` (`ATT:267`, `DASH:54`) vs plain `format('d M Y')` (`EMP:333,335,337,340`; `DASH:126`), so switching the locale would give a half-translated UI | M | M | Run `php artisan lang:publish` and add `lang/id.json` + `laravel-lang/lang` id validation. Set `APP_LOCALE=id` and use `translatedFormat` everywhere (or a `@tgl()` Blade helper). Optional: an EN/ID toggle so recruiters can read it. |

---

## PHASE 5: Usability / QoL (screen by screen)

### 5.1 Recruiter first impression

| # | Finding | Evidence | Sev | Eff | Fix |
|---|---|---|---|---|---|
| U1 | **`/` is the stock Laravel 13 welcome page** ("Let's get started", "Deploy now", giant Laravel art) | `resources/views/welcome.blade.php:53-54,114,120`; `png/welcome_light_1400x900.png` | **H** | S | `Route::redirect('/', '/login')` (or `dashboard` when logged in), or a one-screen landing page: product name, 3 feature bullets, a "Masuk demo" button, and a stack badge. **QW** |
| U2 | **Laravel logo as the app logo and favicon**, and the login page has no product name | `resources/views/components/app-logo-icon.blade.php` (Laravel SVG), `public/favicon.svg`, `png/login_light_1400x900.png` | H | S | Simple SVG mark (e.g. a leaf + "HR" monogram in palm-green), regenerated favicon/apple-touch icon, and "Mini HRIS" on the login header. **QW** |
| U3 | **No README.md** at the repo root, so a recruiter opening GitHub sees nothing | `ls *.md` in the repo root returns nothing | **H** | S | README: screenshot GIF, features, Indonesian rules implemented (late tolerance, FILO, PDP choices), known limits, how to run, demo login. **QW** |
| U4 | No demo-credentials hint on login | `login.blade.php:3-63` | M | S | When `config('app.demo')` is set, show a callout "Demo: admin@mini-hris.test / password" with a "Fill in" button. **QW** |
| U5 | Starter-kit leftovers: sidebar group heading "Platform", the Laravel brand, Settings › Appearance, Delete account (R47), passkeys/2FA blurbs in starter-kit English. HR settings live only in `.env` | `SIDEBAR:14`; `png/security_light_1400x1000.png`; `config/hris.php:9-23` | M | S | Rename to "Beranda"/"Utama", drop Delete account, keep 2FA (good security talking point). Add a real **Settings › Kehadiran** page (office hours, tolerance, work days, holidays). **QW (rename/remove)** |
| U6 | `<html class="dark">` hard-coded, so light-mode users get a dark flash; one "light" render came out fully dark | `SIDEBAR:2`; `png/dashboard_light_1400x1000.png` | L | S | Remove the static `dark` class and let `@fluxAppearance` decide. **QW** |
| U7 | Demo data is visibly random: emails don't match names (Vino Sinaga → `dalimin.nababan@…`); "Intern" with position "Senior Staff"/"Supervisor" and 3+ years' tenure; academic titles glued on ("S.E.I", "M.Pd") | `png/employees_light_1400x1000.png`; `database/factories/EmployeeFactory.php:27-31` | M | S | Build the email from the slugged name, pick the position by status, cap intern tenure at ≤12 months, strip titles from `name()`. Seed plantation positions (Mandor, Krani, Asisten Kebun, Pemanen) and estate departments. **QW** |

### 5.2 Dashboard (`png/dashboard_light_1400x1000.png`, `png/dashboard_mobile_390x1500.png`)

| # | Finding | Evidence | Sev | Eff | Fix |
|---|---|---|---|---|---|
| U8 | Colour meaning differs between pages: "Present" is green on the dashboard and black on attendance, and "Still working" is blue. Colour is the only differentiator on cards | `DASH:60` vs `ATT:295-298` | L | S | One palette: present = green, late = amber/red, absent = zinc. Add small icons. **QW** |
| U9 | Status chips "Permanent: 17 / Contract: 12 / Intern: 8" are low-contrast grey and not clickable | `DASH:90-94` | L | S | Make them links to `employees?status=…`, coloured like the list badges. |
| U10 | The "Most often late" list has no drill-down and no period selector | `DASH:97-115` | L | S | Link to that person's late days or a future profile page. |

### 5.3 Employees (`png/employees_light_1400x1000.png`, `…_add_errors…`, `…_deactivate…`, `…_mobile_390x844.png`)

| # | Finding | Evidence | Sev | Eff | Fix |
|---|---|---|---|---|---|
| U11 | **Salary column shown by default** to everyone. That's a PDP and first-impression issue for an HR reviewer | `EMP:314,341` | H | S (hide) / M (roles) | Hide it by default behind a "Tampilkan gaji" toggle that's audited, or show it only to `hr_admin` (R44). **QW (toggle)** |
| U12 | **Mobile table overflows**: at 390 px the Status badge is clipped ("Permanen…"), and salary plus the edit/delete actions are off-screen with no scroll cue | `png/employees_mobile_390x844.png` | M | M | Under `sm`, render a stacked card list (name, no., status badge, a "⋯" menu), or wrap the table in `overflow-x-auto` with a fade edge. |
| U13 | The trash icon means both "delete" and "deactivate". In an HRIS the usual action is "Nonaktifkan / Proses keluar" | `EMP:344-346`, `png/employees_deactivate_light_1400x900.png` | M | S | Use a "⋯" row menu with "Edit", "Proses keluar" and, only for records with no history, "Hapus". Use the user-minus icon for offboarding. **QW** |
| U14 | Form: no required markers. One leaked attribute name ("The department id field is required."). English framework messages. A 13-field modal whose footer is cut off at 1100 px height (Save half-visible). Field descriptions misalign the 2-column grid (Machine PIN) | `png/employees_add_errors_light_1400x1100.png`; `EMP:142-165,361-402` | M | S | Add `:attributes` (`department_id` => 'departemen'), required markers, a sticky modal footer, and sections (Data pribadi / Kepegawaian / Payroll). Move this to a full page or flyout once NIK/NPWP/BPJS are added. **QW (attributes + markers)** |
| U15 | The salary input is `type=number` with no grouping, so "13450000" is hard to verify | `EMP:384` | L | S | Text input with `inputmode=numeric`, an Alpine mask `13.450.000`, and a live "= Rp 13.450.000" hint. **QW** |
| U16 | Sort order is not in the URL (filters are), so it's lost on reload or share | `EMP:25-31` (`sortBy`/`sortDirection` lack `#[Url]`) | L | S | Add `#[Url]` to both. They're already allow-listed. **QW** |
| U17 | No bulk actions (select rows → move department / export / offboard), no employee Excel export, no employee profile page (Talenta-style tabs: Pribadi, Kepegawaian, Kehadiran, Dokumen) | `EMP:306-357` | M | M–L | Add the export first, then a profile page. Use the name cell as the link. |
| U18 | Search placeholder truncates on mobile ("…email, po") | `png/employees_mobile_390x844.png` | L | S | "Cari nama / no. / PIN". **QW** |

### 5.4 Departments (`png/departments_light_1400x800.png`)

| # | Finding | Evidence | Sev | Eff | Fix |
|---|---|---|---|---|---|
| U19 | Delete uses the browser's native `wire:confirm` while employees use a Flux modal, which is inconsistent and unstyled. Delete is offered even when the department has people, and then fails with a toast | `DEP:109,64-68` | L | S | Disable or hide delete when `employees_count > 0` and add a tooltip explaining why. Use a Flux modal. **QW** |
| U20 | The count includes former staff (R17) | `DEP:20` | M | S | See R17. |

### 5.5 Attendance day view (`png/attendance_today_light_1400x1300.png`, `…_weekend…`, `…_clockin_error…`, `…_mobile_390x1300.png`)

| # | Finding | Evidence | Sev | Eff | Fix |
|---|---|---|---|---|---|
| U21 | **No previous/next day or "Hari ini" button**. Only a native date input, which in the renders shows the US `mm/dd/yyyy` mask from the browser locale | `ATT:275-277` | M | S | `‹` `›` buttons (`subDay`/`addDay`, with next disabled on today) plus "Hari ini", next to the input. **QW** |
| U22 | **Clock-in picker is a native select with 37+ names** (400+ on a real estate). It isn't searchable, includes people already clocked in, and is the same list for clock-out | `ATT:311-315,66-71` | M | S–M | (a) Filter the list: Clock in shows only people not yet in, Clock out only people still working. (b) Add a per-row "Clock out" button in the table. (c) Search with `flux:input` + `<datalist>`, or an Alpine filtered list (Flux combobox is Pro). **QW (a+b)** |
| U23 | **The error message shows twice** ("Choose an employee first." ×2), and the buttons jump down | `png/attendance_clockin_error_light_1400x700.png`; the labelled `flux:select` already renders its error, so `ATT:320` duplicates it | L | S | Delete `ATT:320`. **QW** |
| U24 | Absent people are not listed (R25), and weekends show 37 absent (R19) | `png/attendance_weekend_light_1400x800.png` | H | S | See R19/R25. |
| U25 | Every row carries two badges (On time + Working), so the table is noisy, and the late rows (sorted by clock-in) sit at the bottom | `ATT:345-358` | L | S | One status pill (Tepat waktu / Terlambat 12 mnt / Belum pulang) and quick filters "Semua · Terlambat · Belum pulang · Belum hadir". **QW (filter)** |
| U26 | No search or department filter on the day list (fine for 37 people, unusable for 400 on an estate) | `ATT:324-368` | M | S | Search + department select in the URL, the same as on employees. |
| U27 | Mobile: the Status column (Late) is pushed off-screen, so the most important fact disappears. The header wraps "office hours 08:00–\n17:00" | `png/attendance_today_mobile_390x1300.png` | M | S | On `<sm` put the status pill under the name and merge in/out ("07:31 → –"). |
| U28 | No timezone label next to times (R20) | `ATT:268,342-343` | M | S | Use "08:00–17:00 WIB", with a column header "Masuk (WIB)". **QW** |
| U29 | Clock-in by admin proxy always records the click time. There's no way to enter the actual arrival time | `ATT:115-118` | L | M | Optional "Jam" field (default now, max now) with a required reason when it's changed, audited (R26). |

### 5.6 Import modal (`png/import_empty_…`, `import_rows_preview_…`, `import_scans_preview_…`, `import_result_…`, `import_wrong_type_…`)

| # | Finding | Evidence | Sev | Eff | Fix |
|---|---|---|---|---|---|
| U30 | The error list is readable (row + message, actionable texts such as "PIN 77 … Add the PIN on the employee's page") but capped at a small scroll box, can't be downloaded, isn't grouped, and is gone after Save | `ATT:420-426,232` | M | S | Group by message type, add a "Download rows with errors" button (R32), and keep the error list in the result callout. **QW** |
| U31 | **Default is to replace existing records.** The checkbox is unchecked, so the destructive path is the default, and "already exist" gives no detail about what changes | `ATT:458-460,416` | M | S | Use a radio group "Jika data sudah ada: ○ Timpa ● Lewati" with the safe option as default, and show 3 diffs, e.g. "EMP-0002 09 Nov: 08:20→07:55". **QW** |
| U32 | After saving, the page stays on today while the imported dates (e.g. 02–10 Nov) are elsewhere | `png/import_result_light_1400x1000.png`; `ATT:243` | L | S | Add a link "Lihat 10 Nov 2026" (`?date=to`) in the result callout. **QW** |
| U33 | The upload form re-appears above the success message after saving, which reads as "start again" | `png/import_result_light_1400x1000.png` (its "Uploading…" text is probably a static-render artefact, so verify in a browser) | L | S | After a result, show only the callout + "Import file lain" + "Tutup". |
| U34 | Long intro text, with the template/sample links inline in prose | `ATT:375-384` | L | S | Two cards: "Format harian" and "Log mesin fingerprint", each with a download button. |

### 5.7 Cross-cutting accessibility & states

| # | Finding | Evidence | Sev | Eff | Fix |
|---|---|---|---|---|---|
| U35 | Good: icon buttons have `aria-label` (`EMP:343,345`; `DEP:108-109`), loading uses `aria-busy` + opacity (`EMP:305`, `ATT:293,324`), and empty states have helpful text (`EMP:352`, `ATT:363`). Badges carry text, so meaning isn't colour-only | — | — | — | Keep. |
| U36 | Status info is colour-only on the stat cards and the red clock-in time (`ATT:342`). The late number is red-600 on white (about 4.8:1, passes AA). The red/green pills in dark mode weren't verified | `ATT:295-302` | L | S | Add icons or text ("+12 mnt"). Run axe on the dark theme. |
| U37 | Toasts are the only feedback for clock-in, so a screen-reader user may miss them | `SIDEBAR:98-102` | L | S | Also show a persistent "Terakhir: Andi masuk 07:52" line under the picker. |
| U38 | No breadcrumbs. That's fine for flat pages, but needed once there's an employee profile (U17) | — | L | S | Add `flux:breadcrumbs` on detail pages only. |
| U39 | The export-error state could not be checked visually because `html/attendance_export_error.html` is 0 bytes. The code shows a danger callout "Export failed: …" (`ATT:289-291`) | — | — | — | Re-render if needed. |

### QUICK WINS (S effort, ordered by value)
1. U1 Redirect `/` → login/dashboard, or a small landing page. 2. U3 README with screenshots + demo login. 3. U2 Own logo and favicon. 4. R19 Weekends not absent (`hris.work_days`). 5. R25/U24 List absent people on the attendance page. 6. U11 Hide salary by default. 7. R47 Remove Delete account. 8. U21 Prev/Next/Hari ini. 9. U22a+b Filtered picker + per-row Clock out. 10. U23 Duplicate error. 11. U31 Safe default "Lewati". 12. U30/R32 Download error rows. 13. R17 Department counts current only. 14. U28/R20 "WIB" labels. 15. U5 "Platform" heading, U6 `class="dark"`, U16 `#[Url]` sort, U14 attribute names + required markers, U7 realistic seed data, R7 K/I codes, U32 "Lihat tanggal" link, the future-end-date conflict in §1.1.

### Suggested order (beyond the quick wins)
R44 roles + R45 audit (the PDP talking point) → R1/R2/R3 PKWT/PKWTT + contracts + probation (UU 27/2026 talking point) → R4–R6 identity fields with masking → R19 holidays table + R21 work patterns → R33 monthly recap → R48 Bahasa locale → R20 branch timezones.
