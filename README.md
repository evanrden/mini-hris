# Mini HRIS

An HR system for Indonesian companies, built with Laravel 13, Livewire 4 and PostgreSQL. It covers
employee records, daily attendance, imports straight from fingerprint machines, the national
holiday calendar and the monthly attendance recap that payroll works from.

I built it as a portfolio project while applying for HRIS developer roles. The scope follows
research into nine Indonesian HRIS products (Talenta, CATAPA, Gadjian, LinovHR and others) and
the 2026 labour and tax rules. That research is in [`docs/research`](docs/research/README.md).

![Dashboard](docs/screenshots/dashboard.png)

## What it does

**Employees and departments**
- Employee number, machine PIN, department, position, PTKP tax status, salary, NIK, NPWP,
  BPJS numbers and bank account.
- Status follows UU 27/2026: a PKWT contract needs an end date and has no probation; a PKWTT
  probation is at most 3 months. Contracts, internships and probations about to end show up on
  the dashboard.
- The NIK is checked (16 digits, valid province code, birth date that matches the record), stored
  encrypted, and can still be searched in full by HR through a keyed hash.
- Records missing NIK, BPJS or bank details are flagged, so payroll doesn't find out on payday.
- Joining and leaving are dates, not a switch. A leaver keeps their history; an employee with
  attendance can't be deleted, only given a last working day.

**Attendance**
- Clock in and clock out, late after the start time plus a tolerance (`HRIS_LATE_TOLERANCE`).
- 5- or 6-day weeks (`HRIS_WORK_DAYS`). Weekends and holidays never count as absent or late.
- Each day shows who hasn't clocked in yet, with a quick clock in for HR.

**Holidays**
- The 2026 and 2027 national holidays and cuti bersama from the SKB 3 Menteri come with the app.
- Companies that work through cuti bersama can say so (`HRIS_CUTI_BERSAMA_OFF=false`).
- HR can add company days off, like the company anniversary.

**Monthly recap (rekap absensi)**
- One row per employee: working days, present, times late and minutes, absent, hours, rate.
- A 1–31 day grid with the usual codes: H present, T late, A absent, L worked on a day off.
- Exports to Excel in the same layout. A month for 1,000 people takes about 0.25 s and 5 queries.

**Fingerprint machine import**
- Reads ZKTeco `attlog.dat` (no header, tab separated), BioTime exports, Fingerspot scan logs and
  Indonesian `NIK / Tanggal / Jam` files.
- The first scan of the day is the clock in and the last is the clock out ("first in, last out",
  as CATAPA does). A second tap a few minutes later is not a clock out.
- Every raw scan is kept. A morning file and an evening file combine into one day, and importing
  the same file twice changes nothing.

**Excel and CSV**
- Import shows a preview first ("12 new, 3 already exist, 2 with errors") with row numbers for
  every problem, then saves everything in one transaction or nothing.
- Handles Indonesian Excel's `;` CSV files, old ANSI files and UTF-16 machine exports.
- Exports never contain spreadsheet formulas, so a name like `=HYPERLINK(...)` stays plain text.

**Roles**
- Admin, HR and a read-only viewer. Viewers never see salaries, NIK or bank numbers (personal
  data under UU PDP 27/2022).
- Every action that changes data is checked on the server, not only by hiding a button.

| Monthly recap | Holiday calendar |
|---|---|
| ![Monthly recap](docs/screenshots/recap.png) | ![Holidays](docs/screenshots/holidays.png) |
| **Attendance with fingerprint scans** | **Read-only viewer, salaries hidden** |
| ![Attendance](docs/screenshots/attendance.png) | ![Viewer](docs/screenshots/viewer-employees.png) |

## How it's built

```
Livewire pages (resources/views/pages)
    -> services (app/Services)       MonthlyRecap, AttendanceStats, AttendanceSpreadsheet,
                                     ScanLogImport, AttendanceClock, HolidayCalendar
    -> rules (app/Support)           WorkTime (late, hours, working days), PunchPairing,
                                     EmploymentRules (UU 27/2026), IndonesianId (NIK)
    -> Eloquent models (app/Models)  Employee, Department, Attendance, AttendancePunch, Holiday, User
    -> PostgreSQL                    (SQLite works too, for a quick try and the fast test run)
```

A few decisions worth knowing about:
- **One rule, one place.** Lateness, hours and working days live in `WorkTime`. The attendance
  page, the dashboard, the recap and the Excel exports all use it, so they can't disagree.
- **Imports are two steps.** `analyze()` reads the file and saves nothing; `commit()` saves in one
  transaction. On confirm the file is checked again and its hash compared, so the preview can't be
  tampered with. 20,000 scans take about 4 seconds.
- **The recap works on plain rows.** It loads the month in a few queries and counts in PHP, instead
  of one query or one model per employee per day.
- **File type comes from the content**, not the file name, so a renamed photo is rejected cleanly.
- Livewire properties that must not change from the browser are `#[Locked]`; sort columns are an
  allow-list.

Checks: 295 PHPUnit tests, PHPStan and Laravel Pint, all run by `composer ci:check`. GitHub
Actions runs every test on both SQLite and PostgreSQL.

## Running it locally

You need PHP 8.3+, Composer and Node.js. On Windows, [Laravel Herd](https://herd.laravel.com) is the
easiest way.

```bash
git clone <this repository> mini-hris
cd mini-hris
composer setup      # installs packages, creates .env and the SQLite database, seeds demo data, builds assets
php artisan serve   # or open http://mini-hris.test with Herd
```

That runs on SQLite, which needs nothing else installed. The app is built for **PostgreSQL**
(16 or newer). To use it, create two databases (`mini_hris`, and `mini_hris_test` for the tests),
set `DB_CONNECTION=pgsql` and the `DB_*` lines in `.env`, then run `php artisan migrate:fresh --seed`.

Demo logins (all data is fake, made with an Indonesian name generator). Set `HRIS_DEMO=true` in
`.env` to also show them on the home and login pages:

| Role | Email | Password |
|---|---|---|
| Admin | `admin@mini-hris.test` | `password` |
| Read-only viewer | `viewer@mini-hris.test` | `password` |

On a real install (`APP_ENV=production`) the seeder skips these demo logins, so no known
password ever reaches a live system. Public sign-up is closed because HR creates the accounts.
To add a user, or change someone's role:

```bash
php artisan hris:user dewi@company.co.id --name="Dewi Lestari" --role=hr   # asks for the password
```

To try the fingerprint import, log in as admin, open **Attendance → Import** and download the
sample log from the import window.

Settings are in `.env` (see `config/hris.php` for what each one does):

```
HRIS_WORK_START=08:00
HRIS_WORK_END=17:00
HRIS_LATE_TOLERANCE=0
HRIS_WORK_DAYS=1,2,3,4,5
HRIS_MIN_WORK_MINUTES=60
HRIS_CUTI_BERSAMA_OFF=true
HRIS_DEMO=false
```

Each September the government publishes next year's holidays. Add them to
`database/seeders/HolidaySeeder.php` and run `php artisan db:seed --class=HolidaySeeder`.

Run the checks with `composer ci:check` (or `php artisan test`). `composer test:pgsql` runs the
tests on PostgreSQL.

## What's next

- Leave requests (cuti, izin, sakit) with approval, shown in the recap
- Overtime by the legal formula (wage / 173)
- A payslip with PPh 21 (TER and the December recalculation) and BPJS, using the 2026 rates
- Time zones per site (WIB, WITA, WIT) for estates outside Jakarta
- Indonesian language

## License

MIT. See [LICENSE](LICENSE).
