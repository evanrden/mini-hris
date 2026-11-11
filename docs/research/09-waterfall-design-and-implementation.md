# Mini HRIS: waterfall review, part B (Design + Implementation)

Scope: HEAD `321a5fe` (step 3.6), with 3.5b and 3.6 as the focus. Nothing in the project was modified, and `git status` is clean. Probes and data live in `C:/Users/LEGION/AppData/Local/hermes/cache/scratch/wfB/`:

| File | What it is |
|---|---|
| `ProbeBugsTest.php` → `probe_bugs.log` | 14 behaviour probes (in-memory SQLite, RefreshDatabase) |
| `seed_perf.php` | Scale seed: 1,000 employees, 238,171 attendances, 587,369 punches, 116 MB |
| `ProbePerfTest.php`, `ProbePerfFixTest.php` → `probe_perf.log` | Timings on the seeded copy |
| `micro.php` | Per-row cost breakdown of the export |
| `suite.txt`, `phpstan.txt`, `pint.txt` | Quality-gate output |

Quality gates on HEAD:
- `artisan test`: 145 tests, 143 passed, 2 skipped (registration is off).
- phpstan: 0 errors.
- `pint --test`: passed.

Run the probes from the project root:
`"$P" vendor/bin/phpunit --bootstrap vendor/autoload.php <scratch>/wfB/ProbeBugsTest.php`

For the perf probes, also set `DB_DATABASE=<scratch>/wfB/perf.sqlite` (seed it first with `seed_perf.php`).

Severity scale: **H** = data loss, outage or wrong pay at realistic scale. **M** = wrong numbers or a broken flow in a common case. **L** = edge case, message or UX.

---

## Top 10 (for the parent summary)

1. **H. A 20,000-scan import commits in 43.9 s with 39,260 queries** (4 per employee-day). The confirm request also re-runs analyze (2.8 s), so it goes past a 30 s `max_execution_time`, and the whole transaction rolls back. → B1
2. **H. Export is CPU-bound in PHP.** One month (20k rows) takes 16.1 s, 366 days take 269 s. The cause is per-row Carbon work (`minutesLate`+`hoursWorked` = 6.5 s per 20k rows) plus OpenSpout (4.3 s), not SQL. A fatal timeout also leaves the half-written xlsx in `storage/app/tmp`. → B2
3. **M/H. A scan import silently overwrites a web clock-in.** In p05, a web clock-in at 07:30 became 07:50, and the 12:05 lunch scan became the clock out. A later web clock-out is then refused. → B3
4. **M. The double-tap window is measured from the first scan to the last one.** A second tap 7 minutes later (07:45 → 07:52) becomes the clock out: 0.1 h worked instead of "No clock out". → B4
5. **M. The `Waktu` header (time-only in Indonesian exports) is treated as a full date-time,** so every row fails. BioTime 8 headers (`Employee ID`, `Punch Date`, `Punch Time`) and `Emp No.` aren't recognised either. → B5
6. **M. Weekends and holidays count as absent.** On Sunday the dashboard shows 4 of 4 "Not clocked in". Night shifts split into a 22:00 "840 min late" day plus an orphan 06:01 day. → B6, B7
7. **M (portability). Deleting an employee catches a `QueryException` inside the same transaction.** On PostgreSQL the failed DELETE aborts the transaction, so the fallback UPDATE fails. The modal also says "Delete" for an employee who has punches. → B8
8. **Design. Before the monthly recap or payslip:** move lateness, hours and employment rules into one calculator (they are duplicated today in `Attendance` and `AttendanceStats::mostLate`), add a working-day calendar, and make imports and exports set-based or queued. → D3, D4
9. **Design. Schema gaps to fix before the next steps:**
   - `attendance_punches(attendance_id)` has no index (EXPLAIN shows a full scan).
   - `join_date`/`end_date` are stored as `Y-m-d 00:00:00`, which forces `whereDate`, and MySQL can't use the index for that.
   - The global `machine_pin` breaks with several devices.
   - No salary history.
   - No user↔employee link.
   → D1
10. **Time zone: WIB is global.** For a WITA site, scans in the last hour are rejected as "later than now" (p13), and web clock-ins are recorded in WIB. Add a site or device timezone before multi-site or plantation demos. → D7

---

## PHASE 2: DESIGN

### D1. Data model and constraints

| # | Sev | Finding | Evidence | Fix |
|---|---|---|---|---|
| D1.1 | M | `attendance_punches.attendance_id` has no index. SQLite and PostgreSQL don't index FKs (MySQL InnoDB does). It is used by the attendance page eager load `punches:id,attendance_id,...` and by `AttendancePunch::where('attendance_id', …)->update()` in `commit()` (AttendanceSpreadsheet.php:306). | `probe_perf.log`: `EXPLAIN punches by attendance_id: ["SCAN attendance_punches"]` (587k rows) | `$table->index('attendance_id')` in a new migration. |
| D1.2 | M | `employees.join_date`/`end_date` use the `date` cast, which SQLite stores as `Y-m-d 00:00:00`. Attendance and punches store a plain `Y-m-d` through a mutator. Because of this every employment query needs `whereDate` (Employee.php:124-144). On MySQL that is `date(col)`, which can't use `employees_end_date_name_index`. | Schema dump after re-migrate; doc 07 already notes the reason for `whereDate` | Use the same `Attribute` mutator as `Attendance::date()` (store `toDateString()`), add a one-off data migration `update employees set join_date = substr(join_date,1,10)`, then switch to plain `where`. Do this before the recap and payroll, which will run these scopes per period. |
| D1.3 | M | **The machine PIN is globally unique** (`employees.machine_pin` unique, string(20)). ZKTeco and Fingerspot PINs are per device. Two sites that both enrol someone as "12" collide. Doc 05 recommends `attendance_devices` + `device_user_maps(device_id, machine_pin, employee_id) unique(device_id, machine_pin)`. | create_attendance_punches.php:22 | Fine for one device. Before ADMS push or multi-site, add `attendance_devices` and `device_user_maps`. Keep `employees.machine_pin` as the "default device" mapping. |
| D1.4 | M | **Unknown-PIN scans are dropped** (`attendance_punches.employee_id` NOT NULL, and analyze only reports them). When HR later adds the PIN, the file has to be uploaded again. Compared with doc 05, the table also lacks `device_id`, the raw `machine_pin`, `verify_mode`, `raw_line` and `import_batch_id`, and its unique key is `(employee_id, punched_at)` instead of `(device_id, machine_pin, punched_at)`. | migration :25-38; ScanLogImport.php:123-127 | Add `import_batches` now: it also solves the progress and timeout problem in B1. Make `employee_id` nullable, add `machine_pin` + `device_id`, and keep unknown scans so they can be re-linked when a PIN is assigned. |
| D1.5 | L | The same concept has two names: `attendances.date` vs `attendance_punches.work_date`. | migrations | Rename to `work_date` before the recap (the recap will join both tables). |
| D1.6 | M | **`attendances` can't represent non-present days.** `clock_in` is NOT NULL, and there is no `status_code`, `source`, `created_by`, `is_locked` or `shift`. Leave, holidays, NCI (no clock in) and period locking all need these. | create_attendances_table.php | Before leave/recap, either add `status` (H/A/I/S/C/OFF…), `source` and `locked_at`, with nullable `clock_in`, or move to doc 05's `attendance_days`. Doing it now is cheaper than after the recap depends on the shape. |
| D1.7 | M | **Money is stored correctly as integer rupiah** (`unsignedBigInteger base_salary`, cast `integer`, validated 0..1e9). But there is no **salary history**: payroll for past months, and corrections after a raise, would use today's salary. | create_employees_table.php:21 | Before the payslip step: `employee_salaries(employee_id, effective_from, base_salary BIGINT, allowances…)`, payslip lines snapshotted as integer rupiah, and rates (BPJS %, TER %) as `decimal(7,4)` or basis points. Never floats. Floor or round exactly as DJP specifies. |
| D1.8 | M | **There is no link between `users` and `employees`.** Roles, leave approval (approver = user) and ESS all need one. | migrations | Add `employees.user_id` (nullable unique FK) or `users.employee_id` in the roles step, before leave + approval. |
| D1.9 | OK | FK actions are consistent: `employees→departments` restrict, `attendances→employees` restrict, `punches→employees` restrict, `punches→attendances` set null. The unique keys `(employee_id, date)` and `(employee_id, punched_at)` match the import logic. Other indexes: `attendances.date`, `punches(work_date, employee_id)`, and `employees(end_date, name)`, `(department_id, employment_status)`. | schema dump in the session log | — |
| D1.10 | L | Timestamps are naive local (`DATETIME` / PG `timestamp without time zone`). That is fine for one timezone, but **Eloquent JSON serialises them as UTC** (`"punched_at":"2026-11-09T00:45:12.000000Z"` for 07:45:12 WIB, p03). Any future API or JS chart will show 7-hour shifts unless it converts back. | probe_bugs.log p03 | Override `serializeDate()` in a base model to emit local `Y-m-d H:i:s`, or document it in the API. Never change `APP_TIMEZONE` once data exists. |

### D2. Migration reversibility (scratch copy of the real DB: 40 employees, 554 attendances, 1,171 punches)

| Command (with `DB_DATABASE=<scratch>/rollback.sqlite`) | Result |
|---|---|
| `migrate:rollback --step=3` | OK: 120000 31 ms, 090000 77 ms, 160000 30 ms. Employees 40, `is_active` restored for 37. |
| `migrate` | OK. 3 employees get an `end_date` back. |
| `migrate:reset` | OK. Only `migrations` and `sqlite_sequence` remain. |
| `migrate` (from empty) | OK. Schema identical to before. |

Notes:
- Rolling back `120000` drops all punches. That's expected, but it means raw data is lost, so never roll it back in production.
- `090000` up does `end_date = date(updated_at)` for inactive employees. Rows with a NULL `updated_at` stay NULL, which silently turns them "current" again (L).
- `090000` down restores `is_active` only from `end_date < today`, so a future end date is lossy. Acceptable.
- On MySQL, `dropForeign` + `foreign()` on `attendances` works, and the FK index stays. Not run on MySQL or PG here.

### D3. Service boundaries

| # | Sev | Finding | Fix |
|---|---|---|---|
| D3.1 | M | **`AttendanceSpreadsheet` (403 lines) does 6 jobs:** xlsx export, import template, sample attlog generator, import orchestration and layout routing, day-per-row parsing (`analyzeDaily`), and persistence of attendance + punches (`commit`/`storePunches`). | Split it into `AttendanceExport`, `ImportSamples` (template + sample log), `DailyRowParser`, `ScanLogImport` (parsing only), `PunchPairing` (FILO, duplicate window, day assignment: reusable by web clock-in, ADMS push and corrections) and `AttendanceImporter` (set-based commit, import batch). |
| D3.2 | M | **`analyzeDaily` and `ScanLogImport::analyze` duplicate the same steps:** load all employees and key them (number vs PIN), skip blank rows, clean cells, check the employment window, check for the future, cap error labels. They have already drifted. The daily check rejects any future *date*. The scan check only tests `$last->isFuture()` and has different message wording (AttendanceSpreadsheet.php:228-241 vs ScanLogImport.php:170-175). | Extract `EmployeeDirectory` (byNumber/byPin, one query) and `EmploymentGuard::problem(Employee, date): ?string`, and call both from each parser. |
| D3.3 | M | **"Late" is implemented twice:** `Attendance::isLate`/`minutesLate` (model, Carbon) and `AttendanceStats::mostLate` (raw rows, own arithmetic, AttendanceStats.php:63-74). Shifts, holidays and the recap will change the rule in one place and miss the other. | One pure `Lateness::minutes(dateString, clockInString, shift)` using integer timestamps, called by the model, the stats, the export and the recap. It also fixes the export speed (B2). |
| D3.4 | M | **Business rules live in Livewire pages:**<br>- `clockIn`/`clockOut` (attendance/⚡index:107-158)<br>- delete-or-deactivate with a transaction (employees/⚡index:231-264)<br>- `mustCoverAttendance`<br>- phone normalisation<br>- employee-number assignment | Move them to actions (`ClockIn`, `ClockOut`, `OffboardEmployee`, `SaveEmployee`) before roles + audit log. Policies and audit writes then sit in one place, and ESS/API can reuse them. |
| D3.5 | L | `AttendanceStats::forDay` defines absent as "employed minus present", with no notion of a working day (see B7). | Inject a `WorkCalendar` (weekly pattern + `holidays`) in the holiday step. |

### D4. Performance at scale (1,000 employees, 238k attendances, 587k punches; SQLite, PHP 8.5 CLI, opcache off, Windows)

| Operation | Time | Peak mem | Queries | Verdict |
|---|---:|---:|---:|---|
| `AttendanceStats::forDay(today)` | 139 ms | +2.8 MB | 2 | OK |
| `AttendanceStats::mostLate(30)` | 315 ms | +11.7 MB | 2 | OK (≈20k rows in PHP; grows linearly) |
| GET /dashboard | 544 ms | +13.1 MB | 8 | OK |
| GET /attendance?date=yesterday | **2,024 ms** | +40 MB | 6 | **Slow: 4.1 MB HTML** |
| …same with a `punches(attendance_id)` index | 2,026 ms | +43 MB | 6 | Rendering dominates, not SQL |
| GET /employees | 109 ms | +1.6 MB | 4 | OK (paginated, `withCount` uses the covering index) |
| GET /employees?search=andi&showFormer=1 | 54 ms | +1 MB | 4 | OK |
| Export 1 month (20,328 rows, 796 KB) | **16,086 ms** | +7.7 MB | 63 | **Too slow** |
| Export 366 days (238k rows, 9.3 MB) | **268,785 ms** | +6.5 MB | 717 | **Unusable** |
| Same export with `cursor()` + preloaded employees | 17.9 s / 225 s | +3.7 MB | 3 | SQL isn't the cause |
| Scan import `analyze()` 20,000 lines | 2,830 ms | +50.5 MB | 3 | Memory is linear |
| Scan import `commit()` 20,000 lines (9,815 days) | **43,920 ms** | +2.9 MB | **39,260** | **Times out on the web** |
| Re-analyze the same file (all known) | 5,436 ms | +52.7 MB | 3 | |
| Re-commit the same file (all replace) | 37,542 ms | +0.1 MB | 29,445 | |

Export cost per 20k rows (`micro.php`):

| Step | Time |
|---|---:|
| Hydrate | 604 ms |
| `date` accessor | 237 ms |
| `isLate()` | 1,166 ms |
| `minutesLate()+hoursWorked()` | **6,522 ms** |
| OpenSpout write (constant strings) | 4,257 ms |

Holding 20k hydrated models plus the accessor caches also went past 128 MB (a fatal error in the first `micro.php` run). So the coming monthly recap must not load a month of `Attendance` models.

Extrapolation (inferred, not run): a 5 MB upload (the app's limit) holds about 150k scans, so analyze would need about 375 MB. That is past the default `memory_limit=128M` and gives a fatal error.

### D5. MySQL / PostgreSQL portability

| # | Sev | Finding | Fix |
|---|---|---|---|
| D5.1 | M | Employee delete runs `try { delete } catch (QueryException) { … update }` inside **one** `DB::transaction` (employees/⚡index:239-251). On **PostgreSQL** the failed DELETE puts the transaction into `25P02 in_failed_sql_transaction`, so the UPDATE throws and the page returns 500. On SQLite/MySQL it works (p10). Reasoned from PG semantics; no PG instance was available. | Wrap the delete in a nested `DB::transaction()` (Laravel uses a savepoint), or check `attendances()->exists() \|\| punches()->exists()` and skip the delete attempt. |
| D5.2 | L | `insertOrIgnore` (AttendanceSpreadsheet.php:324) becomes MySQL `INSERT IGNORE`. That downgrades **any** error to a warning: FK violations, invalid datetimes, truncation. PG `ON CONFLICT DO NOTHING` only skips conflicts. | Analyze already removes known duplicates, so a plain chunked `insert` inside the transaction works (re-catch the unique violation). Or use `upsert(..., ['employee_id','punched_at'], ['updated_at'])`. |
| D5.3 | L | On MySQL, `whereDate()` on `join_date`/`end_date` is non-sargable (`date(col)`). | D1.2 |
| D5.4 | L | Ordering differs: SQLite `ORDER BY name` is BINARY (case-sensitive), MySQL's default collation is case-insensitive. | Cosmetic; note it in tests. |
| D5.5 | OK | `lower(col) like ? escape '!'`, `selectRaw('employment_status, count(*) as total')`, `DB::raw('date(updated_at)')`, nullable-unique `machine_pin`, `unsignedTinyInteger state`, and the bool `is_used` are all portable. The `CAST` was removed in 3.5b. | — |
| D5.6 | M | The tests only ever run on SQLite. | Before deploy, add a CI job (GitHub Actions service container) running the suite on MySQL 8 (the planned target) and ideally on PG 16. |

### D6. Security design

| # | Sev | Finding | Fix |
|---|---|---|---|
| D6.1 | known/H | There are no roles. Every logged-in user sees and sorts by `base_salary` (employees/⚡index:314,341), can import or overwrite attendance, and can delete or offboard employees. | Roles step: policies (`viewSalary`, `manageAttendance`, `manageEmployees`, `runPayroll`). Hide the salary column and remove `base_salary` from `SORTABLE` for non-payroll roles. Gate the routes and every Livewire action, not only the menu. |
| D6.2 | M | **CPU-amplification DoS.** `/attendance/export` is throttled at 20/min, but one 366-day export costs about 4.5 CPU-minutes. `analyzeImport`/`confirmImport` (≈47 s each at 20k rows) have no throttle at all; only Livewire's upload endpoint is throttled. | Cap synchronous exports at about 31 days and queue larger ones. Use `RateLimiter::attempt('import:'.$userId, 5, …)` in the import actions and queue the commit (B1). |
| D6.3 | M | **Temp-file leak.** `writeXlsx()` removes the file on `Throwable`, but "Maximum execution time exceeded" is a fatal error, not a Throwable. A timed-out export (B2) therefore leaves personal data in `storage/app/tmp`. | Add a scheduled prune (`Schedule::call` deleting `storage/app/tmp/*` older than 1 h), and fix B2. |
| D6.4 | L | Upload handling is good: extension allow-list, content sniffing, 5 MB cap, the file is deleted on reject, cancel and confirm, there is a hash check at confirm, and raw scans stay out of the Livewire state. Mismatch: CLI `upload_max_filesize=2M` while the app allows 5 MB. Check Herd's web php.ini and the deploy php.ini (`post_max_size` too). | Document it in the deploy checklist. |
| D6.5 | M | Starter-kit 2FA and passkeys are on, and registration is off (good). 2FA is optional for everyone. | When roles land, require confirmed 2FA (or a passkey) for HR and payroll roles via middleware. Require password confirmation before a salary or payroll export. |
| D6.6 | M | There is no audit log. Salary, attendance overwrites (B3) and imports are untraceable. `punches.source` is the only provenance. | Add `audit_logs` (actor, action, subject, old→new, ip) before payslip. Write `created_by`/`source` on attendance. |
| D6.7 | L | `.env`: `APP_DEBUG=true`, `LOG_LEVEL=debug`. That's fine locally. | Deploy checklist: debug off, `SESSION_SECURE_COOKIE=true`, HTTPS, `php artisan config:cache`, and queue workers (B1/B2). |

### D7. Time zone

- `APP_TIMEZONE=Asia/Jakarta` is the only timezone. All "now/today" decisions use WIB: future-scan rejection, today's clock-in, `isToday`, the dashboard.
- **WITA (UTC+8: Bali, Sulawesi, Kalimantan Selatan/Timur, which includes many plantations) and WIT (UTC+9: Maluku, Papua):** machines record local wall-clock time.
  - **p13:** with the server at 14:30 WIB (15:30 WITA), a WITA scan at 15:29 is rejected: "has a scan on 2026-11-11 that is later than now (2 scans skipped)".
  - A web clock-in by a WITA employee at 07:30 local is stored as 06:30 and judged against 08:00 → never late. A 09:05 WITA clock-in is stored as 08:05 → 5 min instead of 65.
- **Fix (before multi-site):** `sites(timezone)`, then `employees.site_id` and `attendance_devices.timezone`. Keep storing naive site-local wall time (that is what payroll reads). Compute "now" per site (`now($site->timezone)`) for the future checks and web clock-in, and show the site time on the page.

### Design changes to do BEFORE the next steps

| Before… | Change |
|---|---|
| holiday calendar | `WorkCalendar` (weekly pattern + holidays) used by `AttendanceStats` (B7). Store employee dates as `Y-m-d` (D1.2). |
| monthly recap | One `Lateness`/hours calculator with integer math (D3.3, B2). Rename `date`→`work_date` (D1.5). Add attendance `status`/`source` and nullable `clock_in` (D1.6). Add a punches `attendance_id` index (D1.1). Aggregate with `toBase()` rows, never a month of models. Decide the night-shift day boundary (`day_start`, B6). |
| leave + approval | User↔employee link (D1.8). Actions layer (D3.4). |
| payslip | Salary history + integer payslip snapshots (D1.7). Audit log (D6.6). |
| roles + audit | Policies on every Livewire action, salary hidden by permission, 2FA required for HR (D6.1, D6.5). |
| deploy (MySQL) | MySQL CI run (D5.6). Savepoint fix (D5.1). Bulk or queued import and export plus a queue worker (B1/B2). tmp prune (D6.3). Site timezone if any non-WIB site (D7). |

---

## PHASE 3: IMPLEMENTATION (bugs found with probes)

| # | Sev | Bug | Evidence | Root cause | Fix |
|---|---|---|---|---|---|
| **B1** | **H** | A 20k-scan import takes 43.9 s and 39,260 queries to commit. The confirm request re-runs analyze (≈2.8–5.4 s) first, so it goes past PHP's 30 s web limit and the transaction rolls back. | probe_perf.log | `commit()` loops per employee-day: `createOrFirst`, optional `update`, `insertOrIgnore`, 2 UPDATEs (AttendanceSpreadsheet.php:281-343). | Set-based commit in chunks of 500 days: one `insert` of all new punches, `Attendance::upsert($rows, ['employee_id','date'], ['clock_in','clock_out','updated_at'])` (or `insertOrIgnore` when skipExisting), then link with `UPDATE attendance_punches SET attendance_id = (select id from attendances a where a.employee_id = p.employee_id and a.date = p.work_date)` and `is_used = punched_at in (clock_in, clock_out)` per chunk. Better still, run it as a queued `ImportAttendanceJob` with an `import_batches` row for progress and errors. |
| **B2** | **H** | Export of 1 month: 16 s. 366 days: 269 s. | probe_perf.log, micro.php | Per-row Carbon: `minutesLate()` re-runs `isLate()`, and each calls `workStart()` → `setTimeFromTimeString(config(...))`. Carbon 3's `diffInMinutes` is slow. OpenSpout object overhead adds 4.3 s per 20k. `lazy()` adds 717 queries with eager loads, which is not the main cost. | Compute with `toBase()` rows and integer timestamps: `start = strtotime("$date $workStart")`, `late = max(0, intdiv(in - start, 60))`, `hours = round((out - in) / 3600, 1)`. Preload the 1,000 employees once. Cap synchronous exports at 31 days, queue larger ones (or stream CSV). |
| **B3** | M/H | A web clock-in is overwritten by a later scan import, and a lunch scan becomes the clock out. Steps: web clock-in at 07:30 → import a midday file (07:50, 12:05) → stored 07:50–12:05, "updated 1". The web clock-out at 17:00 is then refused ("Already clocked out at 12:05"). No punch exists for the web clock-in. | p05 | Web clock-in writes only `attendances`. Pairing merges only `attendance_punches`. "Replace" is the default. The preview's `replaces` flag doesn't say that a web entry is lost. | Make the web clock-in/out write `AttendancePunch(source='web')` and recompute the day from **all** punches (FILO over every source). For today's date, leave `clock_out` empty unless the last scan is after `work_end - tolerance`. Warn in the preview when replacing a non-import row. |
| **B4** | M | The double-tap window is measured from the first scan to the last: 07:45 + 07:52 (forgot to scan out) → clock out 07:52, 0.1 h. Exactly 5:00 apart (07:00 → 07:05) → clock out too. 4:59 → none. | p02 | `$first->diffInMinutes($last) >= $window` (ScanLogImport.php:185). | Collapse scans that fall within `scan_duplicate_minutes` of the *previous* scan, then require `out - in >= hris.min_work_minutes` (new config, e.g. 60). Otherwise no clock out, with an "NCO" flag. Add a boundary test at exactly 5:00. |
| **B5** | M | `ID Absen;Nama;Tanggal;Waktu` with a time-only `Waktu` → every row "Scan date/time is not valid". BioTime 8 export (`Employee ID, First Name, …, Punch Date, Punch Time, Punch State`) and `Emp No.` → "Missing column(s)". | p06 | `'waktu'` sits in the `datetime` aliases (ScanLogImport.php:37). `when()` doesn't fall back to `date + datetime-cell`. Aliases are missing. | In `when()`: `parseDateTime($dt) ?? (isset($c['date']) ? combine($cells[$c['date']], $dt) : null)`. Move `waktu`/`jam` to `time`. Add `employee id`, `emp no.`, `personnel id`, `punch date`, `punch time`, `punch state`. |
| **B6** | M | A night shift across midnight: 22:00:05 → day 1 "late 840 min, no clock out", 06:01 → day 2 "on time, no clock out". A 00:00:00 scan works (77: 00:00–17:00, 17 h). | p01 | Documented limitation: `work_date = punched_at date`. It still corrupts `mostLate` and any recap. | Minimum: `hris.day_start` (e.g. 04:00); scans before it belong to the previous work_date (CATAPA "No Shift Attendance", doc 05). Full fix: shifts with `crosses_midnight`. |
| **B7** | M | Weekends count as absent: Sunday `forDay` = `{employed:4, present:0, absent:4}`, dashboard "Not clocked in 4". | p08 | `absent = employed − present`, with no working-day check (AttendanceStats.php:26-34). | The holiday-calendar step: return `absent = 0` and `is_working_day = false` on off days. The dashboard shows "Day off". |
| **B8** | M | An employee with punches but no attendance: the confirm modal says "Delete this employee?". On SQLite the restrict FK is caught and the end date is set (`exists: true, end_date: 2026-11-11`). On PG it would be a 500 (D5.1). | p10 | `deleting()` counts only `attendances`. Delete uses try/catch without a savepoint. | `withCount(['attendances','punches'])`. Treat any history as "deactivate". Nested transaction or a pre-check. |
| **B9** | M | A WITA scan in the last hour is rejected as future (see D7). | p13 | Global WIB `now()`. | Site/device timezone. |
| **B10** | L/M | A date-only value in a date-time column (xlsx serial `46335`, an integer) imports as a 00:00:00 scan: clock in 00:00, never late. | p07 | `parseDateTime()` accepts an int (or a float without a fraction) as midnight (SpreadsheetReader.php:214-218). | Reject integer or whole-number values in `parseDateTime` unless a separate time column exists. Show "Time is missing". |
| B11 | L | `known_scans` counts in-file duplicates as "already saved" (an empty DB shows known 1). | p03 | `count($day['rows']) - count($new)` (ScanLogImport.php:187). | Count `rows - unique scans` as "duplicates in file", separately from `unique - new`. |
| B12 | L | `mustCoverAttendance` ignores punches. A join date moved to 2026-01-01 is accepted although a punch exists on 2025-03-03. | p12 | Only `attendances` min/max are checked (employees/⚡index:183-197). | Also check `min/max(work_date)` of punches. |
| B13 | L | Headerless detection looks only at line 1. A 25-digit PIN on line 1 rejects the whole file ("Missing column(s)"), while the same PIN on line 2 is just "not linked". UTF-16LE **without** a BOM gives "could not be read". | p06 | `layout()` checks `$rows->first()` only. The encoding sniff needs a BOM. | Check the first 5 non-empty lines and detect UTF-16 by the NUL-every-other-byte pattern. |
| B14 | L | Header-only files (daily or scan) return no error and an empty preview. | p06 | No "no data rows" check. | Add the error "The file has a header but no rows." |
| B15 | L | With "keep existing" and identical times, punches are linked but none is marked `is_used`, even when they equal the kept clock in/out. | p11 | `storePunches(..., $kept=true)` skips marking. | Mark punches whose `punched_at` equals the kept record's times. |
| B16 | L | The attendance page renders every row plus a 1,000-option `<select>`: 4.1 MB HTML, 2 s. | probe_perf.log | No pagination, and the picker isn't searchable. | Paginate the table (50 per page) and use a search input for the employee picker. Build the scan tooltip lazily. |
| B17 | L | MySQL `INSERT IGNORE` hides errors. | D5.2 | | |

### Checked and fine (no bug)
- **Same second twice with different states:** stored once, with the first state (`state: 0`). Unique `(employee_id, punched_at)` works (p03).
- **`storedScans` keys and `punched_at` string formats:** both sides are `Y-m-d H:i:s`. Raw DB values are `"2026-11-09 07:45:12"`. Morning + evening uploads merge to 07:45:12–17:03:00 with the correct `is_used` flags. Re-importing the morning file previews 4 scans, known 1 (p04).
- **Edge-case inputs:** PIN `0` and `00` match the employee with PIN 0. CRLF + UTF-8 BOM, UTF-16LE with a BOM, the padded ZKTeco attlog and ragged rows all work. A `No` row-number column with a header works. `Employee number,Date,Time` is correctly treated as a scan log keyed by employee number. States 6/255 become `null` (p06). Excel numeric PIN cells and serial date-time floats parse (p07).
- **Sample scan log:** works on a Monday (uses Friday) with only 1 PIN (p09).
- **No N+1 queries** (4 employees): /attendance 7 queries, /employees 4, /dashboard 8, /departments 1 (p14). The same counts hold at 1,000 employees (perf table).
- **`git status`** is clean. `storage/app/tmp` is empty after all probes.
