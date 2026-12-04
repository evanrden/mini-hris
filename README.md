# Mini HRIS

An HR system for Indonesian companies, built with Laravel 13, Livewire 4 and PostgreSQL. It covers
employee records, daily attendance, imports straight from fingerprint machines, the national
holiday calendar, leave, overtime, the monthly attendance recap, and payroll with payslips.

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

**Leave (cuti, izin, sakit)**
- The 15 leave types of UU 27/2026 with their limits: annual leave, long rest every 5 years,
  sick leave, menstrual, maternity (3 months, plus 3 with a doctor's letter), paternity, wedding,
  bereavement and the rest. Types are filtered by gender.
- The balance is a ledger: 12 days on each work anniversary, taken from the grant that expires
  first, so the unused days on any date are exact for the payout when someone leaves (Pasal 232(4)).
  Taking long rest forfeits that year's annual leave (Pasal 118(4)).
- HR sees the working days, the balance before and after, and every legal problem before saving.
- Doctor's letters are stored privately and only HR can open them.

**Overtime (lembur)**
- Pay by UU 27/2026: (basic + fixed allowance) ÷ 173, 1.5× then 2× on working days, and the
  Pasal 125 tables for rest days and holidays (5- and 6-day weeks, the shortest day).
- Paid time is the approved time or the clocked time, whichever is less, by the minute.
- Checks the limits (4 h a day, 18 h a week), the employee's agreement (Pasal 116(1)), interns
  and leave days; warns when a meal is owed (4 h or more).
- A month report with an Excel export that shows each request's bands, rate hours and pay.

**Payroll and payslips (penggajian, slip gaji)**
- One run per month: calculate as often as needed, then lock (months lock in order, once the
  month's last working day is over, so every absent day is counted), then mark paid. Someone who
  joins after the last working day starts on the next month's payroll.
- A locked or paid month stays as it was paid: its attendance, leave, holidays and paid overtime
  can't change. Overtime approved after its month was locked is paid in the next open month as
  "Overtime from October 2026". A last working day recorded after its month was paid gets a final
  settlement in the next open month: the yearly tax redone for January to the exit month (the
  last tax period stays that month, PMK 168/2023), the unused leave, no salary or BPJS, and what
  to correct in Coretax. Only an admin can unlock, with a reason that stays in the history; a paid month is final.
- Pay from what the app already knows: pro-rated for joiners and leavers, absent days and unpaid
  leave at a 21st of the wage (PP 36/2021 Pasal 17), long sickness at 75/50/25% and maternity
  months 5-6 at 75% (UU 27/2026), approved overtime, plus THR, bonuses and deductions HR adds
  (only the kinds PP 36 Pasal 63 allows, at most half the pay).
- BPJS on the monthly wage with the JP cap of that month, and no JP after the JP pension age
  (PP 45/2015: 59 in 2025-2027) unless the employee put the pension off; PPh 21 by TER, with the yearly
  calculation in December and in a leaver's last month (PMK 168/2023), interns at the Pasal 17
  rate, a married woman on her own PTKP unless her husband has no income, and unused annual
  leave paid out on exit with its final tax (PP 68/2009).
- A company that starts mid-year enters each person's pay and tax of the months before
  ("Tax before Mini HRIS"), so December's yearly tax covers the whole year; until then no refund
  is paid.
- Each payslip shows how every line was worked out and why the payroll needs a second look
  (a basic wage under 75%, missing months, deductions over the limit). PDF download.
- Files for a locked month: payroll summary with totals per department, the bank transfer list
  (CSV), BPJS contributions per programme, and the Coretax e-Bupot 21 BPMP as the XML Coretax
  imports (and as the official converter's Excel sheet), listing who is left out and why.

| Payroll for a month | A payslip, line by line |
|---|---|
| ![Payroll](docs/screenshots/payroll.png) | ![Payslip](docs/screenshots/payslip.png) |
| **Leave requests** | **Overtime requests** |
| ![Leave](docs/screenshots/leave.png) | ![Overtime](docs/screenshots/overtime.png) |

**Monthly recap (rekap absensi)**
- One row per employee: working days, present, times late and minutes, absent, leave, sick,
  permission, hours, overtime and the attendance rate.
- A 1–31 day grid with the usual codes: H present, T late, A absent, C leave, S sick, I permission,
  L worked on a day off, and ½C / ½A for half days of leave.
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
- Admin, HR and a read-only viewer. Viewers never see salaries, payroll, overtime pay, NIK, bank
  numbers, leave reasons or doctor's letters (personal data under UU PDP 27/2022). Payslips show
  only the last 4 digits of a bank account.
- Every action that changes data is checked on the server, not only by hiding a button.
- The demo data is the same on every fresh seed (a fixed random seed), so these screenshots match
  a new install; only the dates follow today.

| Monthly recap | Holiday calendar |
|---|---|
| ![Monthly recap](docs/screenshots/recap.png) | ![Holidays](docs/screenshots/holidays.png) |
| **Attendance with fingerprint scans** | **Read-only viewer, salaries hidden** |
| ![Attendance](docs/screenshots/attendance.png) | ![Viewer](docs/screenshots/viewer-employees.png) |

## How it's built

```
Livewire pages (resources/views/pages)
    -> services (app/Services)       MonthlyRecap, AttendanceStats, AttendanceSpreadsheet,
                                     ScanLogImport, AttendanceClock, HolidayCalendar,
                                     LeaveService, LeaveBalances, LeaveCalendar,
                                     OvertimeService, OvertimeCalculator, OvertimeReport,
                                     PayrollService, PayrollCalculator
    -> rules (app/Support)           WorkTime (late, hours, working days), OvertimeRules, PayrollRules,
                                     PunchPairing, EmploymentRules (UU 27/2026), IndonesianId (NIK)
    -> Eloquent models (app/Models)  Employee, Department, Attendance, AttendancePunch, Holiday,
                                     LeaveType, LeaveRequest, LeaveBalanceEntry, OvertimeRequest,
                                     PayrollRun, Payslip, PayslipLine, PayrollItem, User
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

- **Leave and overtime are worked out, not typed in.** Approved leave comes from one place
  (`LeaveCalendar`), so the attendance page, the dashboard and the recap agree; overtime pay is
  calculated from the attendance when it's needed, so a late import of the scans is included.

Checks: 532 PHPUnit tests, PHPStan and Laravel Pint, all run by `composer ci:check`. GitHub
Actions runs every test on both SQLite and PostgreSQL, and `composer audit` reports known
problems in the packages. The legal rules each have tests with worked examples, and the tests
were checked by planting bugs to make sure they fail.

All data in this repository is made up: the demo company, the NIK and NPWP numbers in the seeds
and tests are built from an area code and a date (fake, but the right shape), never copied from
a real person.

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
HRIS_ANNUAL_LEAVE_DAYS=12
HRIS_LEAVE_EXPIRY_MONTHS=12
HRIS_SHORT_DAY=            # 6-day weeks: the shortest working day (6 = Saturday)
HRIS_MIN_WAGE=0            # the UMK/UMP: overtime floor, BPJS Kesehatan floor, interns' BPJS base (0 = off)
HRIS_OVERTIME_ROUND_UP=0   # round paid overtime minutes up to this step (0 = by the minute)
HRIS_JKK_CLASS=very_low    # BPJS JKK risk class: very_low 0.24% ... very_high 1.74%
HRIS_COMPANY_NPWP=         # the company's NPWP (16 digits), needed for the Coretax file
HRIS_COMPANY_ID_TKU=       # 22 digits; empty = NPWP + 000000 (the head office)
HRIS_DEMO=false
```

Annual leave is given on work anniversaries by `php artisan hris:grant-leave`, scheduled daily.
On a server, run the scheduler (`* * * * * php artisan schedule:run`); without it, the leave page
catches up once a day.

Each September the government publishes next year's holidays. Add them to
`database/seeders/HolidaySeeder.php` and run `php artisan db:seed --class=HolidaySeeder`.

Run the checks with `composer ci:check` (or `php artisan test`). `composer test:pgsql` runs the
tests on PostgreSQL.

## Putting it online

The app runs on any PHP 8.4+ host with PostgreSQL: a small VPS with nginx and PHP-FPM, a
platform like Render, Railway or Fly, or anything that runs the `Dockerfile` in this repository
(Node builds the assets, Composer installs PHP, FrankenPHP serves it).

### The quick way: Render's free plan

1. Push this repository to GitHub and sign up at [render.com](https://render.com) (no card for
   the free plan).
2. **New → Blueprint**, pick the repository. Render reads `render.yaml`: one web service and one
   PostgreSQL database, both free.
3. It asks for `APP_KEY`. Generate one locally with `php artisan key:generate --show` and paste
   it (`base64:...`). Keep it: NIKs, NPWPs and bank accounts are encrypted with it.
4. First deploy takes about five minutes. The container migrates, seeds the demo data
   (`HRIS_DEMO=true` in the blueprint) and serves the site; log in with the demo accounts shown
   on the login page.

What "free" costs you: the service sleeps after 15 minutes without traffic, so the first visit
after a quiet spell takes about a minute, and a free database expires 30 days after it is
created. For a demo link on a CV that is usually fine; moving to a paid plan, Railway or Fly is
a change of environment values, not of code.

### No card at all: a Hugging Face Space and a Neon database

Render asks some new accounts for a card to verify them, even for free services. This route
needs no card anywhere, only two e-mail sign-ups:

1. **Database:** sign up at [neon.com](https://neon.com), create a project in Singapore and copy
   the connection string (`postgresql://user:password@host/dbname?sslmode=require`).
2. **Space:** sign up at [huggingface.co](https://huggingface.co), then **New Space** → name it
   `mini-hris`, SDK **Docker**, visibility **Public**, hardware **CPU basic (free)**.
3. In the Space's **Settings → Variables and secrets**, add the values from the checklist below:
   `APP_KEY`, `APP_URL` (`https://<user>-mini-hris.hf.space`), `DB_CONNECTION=pgsql`, `DB_URL`
   (the Neon string), `HRIS_DEMO=true`, `HRIS_TRUSTED_PROXIES=*`, `SESSION_SECURE_COOKIE=true`,
   `HRIS_BLIND_INDEX_KEY`, `PASSKEYS_USER_HANDLE_SECRET`.
4. Create a write token at [huggingface.co/settings/tokens](https://huggingface.co/settings/tokens),
   save it as `deploy/huggingface/token.txt` (git-ignored), and run:

   ```bash
   deploy/huggingface/push-space.sh <your-hf-username>
   ```

   The script pushes the code with the Space's own `README.md` (the YAML block Hugging Face
   needs), and the Space builds the same `Dockerfile`.

A free Space sleeps after a long quiet spell and wakes on the next visit, and its disk is wiped
on every restart, so uploaded sick-note letters do not survive — the rest of the data lives in
Neon.

### Any other host, step by step

The checklist below is what the code expects; `.env.example` has the same values ready to copy.

1. **The basics.** `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` with `https`,
   `LOG_LEVEL=warning` and `LOG_STACK=daily` (a failed query's message can hold names, so logs
   shouldn't be kept for ever). `php artisan key:generate` once; keep that `APP_KEY` safe, because
   NIKs, NPWPs and bank accounts are encrypted with it. Set `HRIS_BLIND_INDEX_KEY` and
   `PASSKEYS_USER_HANDLE_SECRET` once as well: both fall back to `APP_KEY`, and changing them
   later hides every NIK from the search (fix with `php artisan hris:rehash-nik`) and invalidates
   saved passkeys. In production, new passwords are also checked against the Have I Been Pwned
   list, so the server needs outbound HTTPS.
2. **Behind https.** Set `HRIS_TRUSTED_PROXIES` to the proxy in front of the app: `127.0.0.1`
   when only the local nginx reaches PHP, or `*` on a platform whose edge is the only way in
   (Render, Fly, Spaces). It is **empty by default**, because trusting every proxy lets a visitor
   choose their own IP and claim their request was https. Without it set, pages on an https site
   load their CSS and JS over http and the browser blocks them. Also set `SESSION_SECURE_COOKIE=true`.
   Every response carries `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` and
   `Permissions-Policy`, plus HSTS once the request really is https.
3. **Database and cache.** PostgreSQL 16+, then `php artisan migrate --force`. Sessions, cache and
   the queue use the database, so no Redis is needed.
4. **Files.** Leave letters are uploaded files: with `FILESYSTEM_DISK=local` they live in
   `storage/app/private` and disappear on a container redeploy, so use S3, R2 or Spaces
   (`FILESYSTEM_DISK=s3`) on a platform. `storage/` and `bootstrap/cache/` must be writable;
   PHP's `upload_max_filesize` and nginx's `client_max_body_size` need to be at least 5 MB.
5. **Mail.** `MAIL_MAILER=log` means nobody ever receives a password-reset link. Point it at a
   real SMTP service, or create logins with `php artisan hris:user` instead.
6. **The nightly job.** `php artisan hris:grant-leave` gives out annual leave on each work
   anniversary. One cron line runs it (and the demo reset) at the right time:
   `* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1`.
7. **Build and cache.** `npm ci && npm run build`, then `php artisan config:cache route:cache
   view:cache` (or `optimize`). PHP needs `pdo_pgsql`, `zip` and `xmlwriter` (the Excel and
   Coretax files); check with `php -m` on the server, because some platform builders leave them out.
8. **A public demo.** Set `HRIS_DEMO=true` only with the fake demo data: it shows the shared
   logins on the login page, blocks changing their password, name, two-factor and passkeys, and
   lets `php artisan hris:demo-reset` put the data back every night. Never on a real company's
   install.
9. **Before and after each deploy.** `composer ci:check` (tests, PHPStan, Pint) and
   `composer audit` for known problems in the packages.

## What's next

- The yearly Coretax slips (BPA1, and BP21 for interns and leave payouts)
- An attendance cut-off (e.g. the 20th) for companies that pay before the month ends
- Income from a previous employer in the yearly tax (needs that employer's bukti potong)
- Severance (uang pesangon) by the reason for leaving
- Time zones per site (WIB, WITA, WIT) for estates outside Jakarta
- Indonesian language
- Employee logins (ESS), so employees request leave and agree to overtime themselves
- A Content-Security-Policy header (Livewire and Alpine need the CSP build first)

## License

MIT. See [LICENSE](LICENSE).
