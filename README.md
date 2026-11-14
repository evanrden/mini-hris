# Mini HRIS

An HR system for Indonesian companies, built with Laravel 13 and Livewire 4. It covers employees,
daily attendance and imports straight from fingerprint machines, using the rules Indonesian HR
teams actually work with.

I built it as a portfolio project while applying for HRIS developer roles. The scope follows
research into nine Indonesian HRIS products (Talenta, CATAPA, Gadjian, LinovHR and others) and
the 2026 labour rules. That research is in [`docs/research`](docs/research/README.md).

![Dashboard](docs/screenshots/dashboard.png)

## What it does

**Employees and departments**
- Employee number, machine PIN, department, position, employment status, PTKP tax status, salary.
- Joining and leaving are dates, not a switch. A leaver gets a last working day and keeps their
  history; an employee with attendance can't be deleted, only deactivated.
- Search, filters and sorting stay in the URL, so a filtered list can be bookmarked.

**Attendance**
- Clock in and clock out, late after the start time plus a tolerance (`HRIS_LATE_TOLERANCE`).
- 5- or 6-day weeks (`HRIS_WORK_DAYS`); days off are never counted as absent.
- Dashboard with today's numbers, headcount per department and who was late most often.

**Fingerprint machine import**
- Reads the formats Indonesian offices get from their machines: ZKTeco `attlog.dat` (no header,
  tab separated), BioTime exports, Fingerspot scan logs, and Indonesian `NIK / Tanggal / Jam` files.
- One row per scan. The first scan of the day is the clock in, the last is the clock out
  ("first in, last out", as CATAPA does). A second tap a few minutes later is not a clock out.
- Every raw scan is kept, so HR can always see what the machine recorded. A morning file and an
  evening file combine into one day, and importing the same file twice changes nothing.

**Excel and CSV**
- Import shows a preview first ("12 new, 3 already exist, 2 with errors"), with row numbers for
  every problem, and saves everything in one transaction or nothing.
- Handles Indonesian Excel's `;` CSV files, old ANSI files and UTF-16 machine exports.
- Exports never contain spreadsheet formulas, so a name like `=HYPERLINK(...)` stays plain text.

**Roles**
- Admin, HR and a read-only viewer. Viewers don't see salaries (personal data under UU PDP 27/2022).
- Every action that changes data is checked on the server, not only by hiding a button.

| Attendance with fingerprint scans | Read-only viewer, salaries hidden |
|---|---|
| ![Attendance](docs/screenshots/attendance.png) | ![Viewer](docs/screenshots/viewer-employees.png) |

## How it's built

```
Livewire pages (resources/views/pages)
    -> services (app/Services)       AttendanceSpreadsheet, ScanLogImport, AttendanceClock, AttendanceStats
    -> rules (app/Support)           WorkTime (late, hours, working days), PunchPairing (scans -> in/out)
    -> Eloquent models (app/Models)  Employee, Department, Attendance, AttendancePunch, User
    -> PostgreSQL                    (SQLite works too, for a quick try and the fast test run)
```

A few decisions worth knowing about:
- **One rule, one place.** Lateness, hours and working days live in `WorkTime`; pairing scans lives
  in `PunchPairing`. The screen, the dashboard and the Excel export all use them, so they can't disagree.
- **Imports are two steps.** `analyze()` reads the file and saves nothing; `commit()` saves in one
  transaction. On confirm the file is checked again (and its hash compared), so the preview can't be
  tampered with. The commit is set-based: 20,000 scans take about 4 seconds and 120 queries.
- **File type comes from the content**, not the file name, so a renamed photo is rejected cleanly.
- Livewire properties that must not change from the browser are `#[Locked]`; sort columns are an allow-list.

Code quality checks: PHPUnit (209 tests), PHPStan and Laravel Pint, all run by `composer ci:check`.
GitHub Actions runs every test on both SQLite and PostgreSQL. Four code reviews and their fixes are in
`docs/research` (files 04, 07, 08-10 and 11).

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
HRIS_DEMO=false
```

Run the checks with `composer ci:check` (or `php artisan test`). `composer test:pgsql` runs the
tests on PostgreSQL.

## What's next

- National holidays and cuti bersama, so they don't count as absent
- Monthly attendance recap per employee
- Leave requests (cuti, izin, sakit) with approval
- A basic payslip with PPh 21 (TER) and BPJS
- Time zones per site (WIB, WITA, WIT) for estates outside Jakarta
- Indonesian language

## License

MIT. See [LICENSE](LICENSE).
