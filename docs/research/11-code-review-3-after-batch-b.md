# Code review 3 (after batch B) and end-to-end check

Two reviewers (code + probes, and end-to-end/data integrity) plus a real browser test on Herd.

## Status after the fixes (commit "Review 3 fixes")

| Finding | Status |
|---|---|
| F0 tests failed on weekends | Fixed: every test starts on a fixed Tuesday (`tests/TestCase.php`) |
| F1 typed correction lost at the next clock-out | Fixed: typed day rows are saved as `manual` punches and win in `PunchPairing` |
| F2 viewers could upload files | Fixed: `_startUpload`/`_finishUpload`/`updatingFile` authorise; uploads capped at 5 MB, 20/min (`config/livewire.php`) |
| F3 demo logins on a real install | Fixed: `HRIS_DEMO=false` by default; the seeder skips demo data in production |
| F4 late on days off | Fixed in `WorkTime::lateMinutes()` |
| F5 keep-existing undone by a clock-out | By design: the file's scans are kept as raw data, so the next clock-out pairs with them (the machine's earlier scan is the truth). The checkbox now says so. A typed row with keep-existing changes nothing. |
| F6 clock-out in the same second as a machine scan | Fixed: an app clock-out replaces that scan |
| F7 keep-existing changed updated_at | Fixed: query-builder upsert |
| F8 bad HRIS_WORK_START silently "never late" | Fixed: clear error; dead `Attendance::workStart()` removed |
| F9 HRIS_WORK_DAYS=1-5 meant Monday only | Fixed: ranges supported, junk ignored |
| F10 unknown role = 500 | Fixed: falls back to viewer |
| F11 role migration made everyone admin on re-run | Fixed: only the first existing user becomes admin |
| F12 hris:user edge cases | Fixed: --name applied, last admin protected, role case-insensitive |
| F13 read-only banner on settings pages | Fixed |
| F14 index migration rollback on MySQL | Fixed: skipped on MySQL (it indexes foreign keys itself) |
| F15 home page hard-coded 08:00 | Fixed |
| Browser: changing your email locked you out | Fixed: the login email is set by HR, read-only on the profile page |
| Browser: "5 extra scans" looked wrong | Fixed: the preview names the scans already saved |
| E2E: `?search=%FF` gave a 500 | Fixed: `ScrubInvalidUtf8` middleware |
| E2E: employee dates stored as `Y-m-d 00:00:00` | Not a bug today (all queries use whereDate); tidy up with the next employee migration |

End-to-end data check on the seeded database: 38 of 39 invariants passed (the one above).
Dashboard numbers match the attendance page and the export row count matches the database.

---

# Rev3 code review: Batch A (9137288) + Batch B (7fec4de)

Reviewed `git diff 321a5fe..HEAD` plus probes. No project files were changed, git status is clean, and
`storage/app/tmp` is empty afterwards.
The probes are in this folder. Run them from the project root with
`"$P" vendor/bin/phpunit --bootstrap vendor/autoload.php <probe>`. Their outputs are in `probe_*.out`.

## Gate results (Saturday/Sunday 2026-11-14/15, local)
| check | result |
|---|---|
| `artisan test` run 1 | **FAILED**: 185 passed, 3 failed, 2 skipped (`suite1.txt`) |
| `artisan test` run 2 | **FAILED**: the same 3 (`suite2.txt`) |
| `composer ci:check` | **FAILED**: the same 3 (`cicheck.txt`) |
| phpstan | passed, 0 errors (`phpstan.txt`) |
| pint --test | passed (`pint.txt`) |
| migrate:rollback --step=3 + migrate on a copy of database.sqlite | runs, but see F11 (`migrate_rollback.out`) |

---

## Findings

### F0 (medium) The test suite fails every Saturday and Sunday, so CI is red 2 days a week
- Evidence: `suite1.txt`, `suite2.txt`, `cicheck.txt`:
  `AttendanceTest::test_page_shows_the_day_and_counts` (:121, absent 0 != 1),
  `DashboardTest::test_dashboard_shows_todays_numbers_and_headcount` (:46),
  `HardeningTest::test_absent_count_skips_people_not_employed_that_day` (:274, 0 != 2).
- Root cause: Batch A made absent = 0 on days off (`app/Services/AttendanceStats.php:35`), but these three
  older tests use `travelTo(today()->setTime(...))`, which keeps the real weekday. On a weekend "today" (or
  "today - 7") is a day off.
- Fix: pin them to a weekday, for example `$this->travelTo(CarbonImmutable::parse('2026-11-10 10:00'))` (as
  WaterfallFixesTest does), or set `config(['hris.work_days' => '1,2,3,4,5,6,7'])` in their setUp. Also grep the
  other tests for `today()` combined with absent or working-day assertions.

### F1 (medium) HR's typed correction (day-per-row import) is silently lost at the next web clock-out
- Probe: `ProbeDomainTest::test_p1_*` and `test_p1b_*` (`probe_domain.out`):
  - Web clock-in at 07:50, then HR imports the day row `EMP-0001,2026-11-10,07:30` (replace). The day shows
    in=07:30. After the web clock-out at 17:00 it shows **in=07:50** out=17:00, so 07:30 is gone.
  - With a machine scan at 07:45 instead of the web clock-in: after the clock-out, **in=07:45**.
- Root cause: `app/Services/AttendanceClock.php:70-72` turns `$day->clock_in` into a punch only when the day has
  *no* punches. `recalculate()` (:82-101) then pairs from the punches alone and ignores the times the day-row
  import stored. `AttendanceSpreadsheet::commit()` (:343) updates the day but adds no punch, and `linkPunches()`
  marks every old punch unused. The next scan upload for that day also re-pairs over the correction, although
  its preview does say "replace".
- Fix:
  - (a) Preferred: in `commit()`, also store the typed times of daily-layout rows as punches
    (`source='manual'`, state 0/1), and let `PunchPairing` give manual punches priority.
  - (b) Minimal: in `clockOut()`, add a punch for `$day->clock_in` whenever no punch has that time (not only when
    there are no punches). This keeps a typed clock-in but still loses a typed clock-out.
  - Add a regression test: web clock-in, then day-row correction, then web clock-out keeps 07:30.

### F2 (medium) A viewer (the public demo login) can upload files up to 12 MB to the server
- Probes: `ProbeAuthTest::test_a1_*` and `ProbeUploadTest` (`probe_auth.out`, `probe_upload.out`):
  - A viewer calling `_startUpload` on `pages::attendance.index` gets `upload:generatedSignedUrl`.
  - A viewer POST of an **11 MB** file to `/livewire-…/upload-file` returns 200, and
    `livewire-tmp/<name>.csv` plus `.json` are stored.
  - `set('file', …)` as a viewer gives a `TemporaryUploadedFile`.
- Root cause: `resources/views/pages/attendance/⚡index.blade.php:22,29`. `WithFileUploads::_startUpload()` and
  `_finishUpload()` have no authorization. Only `analyzeImport()` and `confirmImport()` check `manage-hr`.
  Livewire's default upload rule is `max:12288` (12 MB) with a 60/min throttle, and leftover files are only
  cleaned 24 h later, on another upload. With `HRIS_DEMO=true` the viewer password is public, so anyone can fill
  the disk at about 720 MB per minute per IP.
- Fix:
  - In the component:
    `use WithFileUploads { _startUpload as private startUploadFromTrait; }` and
    `public function _startUpload($n, $i, $m) { $this->authorize('manage-hr'); $this->startUploadFromTrait($n, $i, $m); }`.
    Do the same for `_finishUpload`, or use an `updatingFile()` hook that authorizes.
  - Publish `config/livewire.php` with `temporary_file_upload.rules => ['required', 'file', 'max:5120']` and a
    tighter throttle.

### F3 (medium) Insecure defaults: a known admin password and a demo banner can end up on a real install
- Evidence:
  - `.env.example` adds `HRIS_DEMO=true`.
  - `composer setup` copies `.env.example`, then runs `db:seed --force` in any environment.
  - `database/seeders/DatabaseSeeder.php:21-28` creates `admin@mini-hris.test` / `password` with role **admin**.
  - `welcome.blade.php:32-46` and `login.blade.php` then publish those credentials on the public home and login
    pages.
- `config/hris.php:34-36` says demo mode is "never for a real company", yet it is the default. Even on the
  intended public demo, the HR/admin login is published too, so any visitor can edit or delete the demo data.
  `Role.php` says the public demo login should be the viewer.
- Fix:
  - Set `HRIS_DEMO=false` in `.env.example`.
  - Seed the demo users only when `app()->environment('local')` or `config('hris.demo')` is on.
  - Show only the viewer login on public pages, or reset the demo nightly.
  - In the README, say to remove the demo users (or not seed them) before going live.

### F4 (low/medium) Lateness is counted on days off
- Probe: `ProbeMiscTest::test_m1_*`. For a 5-day company, a Sunday overtime shift starting at 09:00 gives
  `forDay(Sunday)` = `late:1`. The dashboard "most late" list counts it (1 time, 60 min), and the export row has
  status **"Late"** with 60 late minutes.
- Root cause: `app/Support/WorkTime.php:45-56`. `lateMinutes()` never checks `isWorkingDay()`. Batch A added
  the working-day rule for absent (`AttendanceStats.php:35`) but not for late.
- Fix: in `WorkTime::lateMinutes()`, return 0 when `! self::isWorkingDay($date)`. That is one place, and it fixes
  the stats, mostLate, the export and the page badge together.

### F5 (low) "Keep existing records" is undone by the next web clock-out
- Probe: `test_p2_*`.
  - Web clock-in at 07:50, then a scan file with 07:20 is imported with keep-existing. The day stays 07:50
    (`skipped:1, scans:1`).
  - After the web clock-out the day shows **in=07:20**.
- Root cause: `AttendanceSpreadsheet.php:330-350` saves the file's scans even for kept days, and a later
  `AttendanceClock::recalculate()` re-pairs them. Same family as F1.
- Fix: skip the punches of days that are kept (`$exists && $skipExisting`), or say in the checkbox label that
  the new scans are still stored.

### F6 (low) A web clock-out in the same second as a machine scan says "clocked out", but there is no clock-out
- Probe: `test_p3_*`.
  - Web clock-in at 08:00, then machine scan 08:20:00 imported, then web clock-out at 08:20:00. Status is `ok`,
    but **out=NULL, hours=NULL**. The toast reads "X clocked out.  hours today."
  - A second clock-out 30 s later is accepted again (`ok`, out=08:20:30).
- Root cause: `AttendanceClock::punch()` (:104-110) uses `firstOrCreate`, so the machine punch (import, state 0)
  wins. `PunchPairing::pair()` then finds no explicit web out, and the gap is under `min_work_minutes`.
  `clockOut()` returns `ok` without checking `clock_out`.
- Fix: for the out-punch, use `updateOrCreate([...], ['source' => 'web', 'state' => 1])`, because a web
  clock-out is authoritative. Or return `ok` only when `$day->clock_out` is set.

### F7 (low) "Keep existing" still changes `updated_at` of the kept rows
- Probe: `test_p5_*`. `updated_at` goes from 09:00 to 10:00 while the result says `skipped:1` and clock_in is
  unchanged.
- Root cause: `AttendanceSpreadsheet.php:343`. Eloquent's `upsert()` always adds `updated_at` to the update
  columns.
- Fix: use `DB::table('attendances')->upsert(...)`, adding the created_at and updated_at values by hand and
  updating only `['employee_id']` when keeping.

### F8 (low) A bad `HRIS_WORK_START` silently means nobody is ever late; `Attendance::workStart()` disagrees
- Probe: `test_p8_*`.
  - `work_start='8'` or `'garbage'` gives `lateMinutes(08:30)=0`, because `strtotime()` returns false and
    `WorkTime.php:49-51` returns 0.
  - `'0800'`, `'8 AM'` and `'8am'` work in WorkTime, but `Attendance::workStart()` (`Attendance.php:70-73`)
    throws `DateMalformedStringException`.
- `workStart()` has no callers (dead code), and it contradicts the "rules in one place" idea.
- Fix: delete `workStart()`. Validate `hris.work_start` against `^\d{1,2}[:.]\d{2}$`, or throw a clear config
  exception, instead of returning 0.

### F9 (low) `HRIS_WORK_DAYS=1-5` silently means "Monday only"
- Probe: `test_p8_*`. `'1-5'` gives `[1]` and `'0,7'` gives `[7]`. `'mon,tue'` and `''` fall back to Mon–Fri.
- Root cause: `WorkTime.php:24`, because `intval('1-5')` is 1.
- Fix: support `a-b` ranges, or ignore and log any token that isn't `^[1-7]$`.

### F10 (low) A role string the enum doesn't know gives a 500 on every page for that user
- Probe: `test_a3_*`. With `role='manager'`, GET /dashboard returns 500 with `ViewException: "manager" is not a
  valid backing value for enum App\Enums\Role` (from the layout's `@cannot`).
- `hris:user odd@x.test --role=admin` does repair it (exit 0, role=admin).
- Root cause: the `'role' => Role::class` cast (`User.php:50`) plus the gates (`AppServiceProvider.php:38-39`).
- Fix: a DB `CHECK (role in (...))` constraint (or validation wherever the role is written), plus a safe
  fallback. For example, a gate closure that uses `Role::tryFrom($user->getRawOriginal('role')) ?? Role::Viewer`.

### F11 (low) Rolling back and re-running the role migration makes every user an admin, viewers included
- Evidence: `migrate_rollback.out`. Before: `{"admin@…":"admin","viewer@…":"viewer"}`; after
  `migrate:rollback --step=3` and `migrate`: `{"admin@…":"admin","viewer@…":"admin"}`.
- Root cause: `database/migrations/2026_11_12_090000_add_role_to_users.php:20`.
- Fix: promote only the users that existed before the roles release (e.g. `where('created_at', '<', <release
  date>)`), or only the first user. Print who was promoted, and let `hris:user` grant the rest.

### F12 (low) `hris:user` edge cases
- Probe: `test_a4_*`.
  - For an existing user, `--name="Ignored Name"` is silently ignored (the name stays "Dewi").
  - The only admin can be demoted, leaving 0 admins.
  - `--role=HR` in capitals is rejected.
- Root cause: `app/Console/Commands/CreateHrisUser.php:48-52,42`.
- Fix:
  - Warn, or apply `--name`, for existing users.
  - Refuse to demote the last admin.
  - Lower-case `--role`.

### F13 (low) Viewers see "you can't change anything" on the settings pages, where they can change things
- Probe: `test_a5_*`. GET /settings/profile as a viewer shows the read-only banner, yet the viewer changed their
  own name successfully. Password and 2FA work the same way.
- Root cause: `resources/views/layouts/app.blade.php:3-7`. The banner is in the shared layout.
- Fix: show it only on the HR pages (pass a flag or use a section), or reword it: "you can't change HR data".

### F14 (low, not verified: no MySQL here) The index migration's `down()` will likely fail on MySQL
- `2026_11_11_180000_index_punches_attendance_id.php:23` drops `attendance_punches_attendance_id_index`.
- The MySQL manual says the automatic FK index "might be silently dropped later if you create another index that
  can be used to enforce the foreign key constraint". After `up()`, the explicit index is the FK's index, so
  `DROP INDEX` fails with "needed in a foreign key constraint". SQLite rollback works (see the gate table).
- Fix: in `down()`, skip it on MySQL (`if (DB::getDriverName() === 'mysql') return;`), or drop and re-add the
  foreign key around the index drop.

### F15 (cosmetic) The home page hard-codes "late after 08:00"
- `welcome.blade.php` feature card. The office start time is configurable (`HRIS_WORK_START`); use
  `config('hris.work_start')`.

---

## Checked and fine
- **Salary leaks for viewers:** none found.
  - /employees HTML and Livewire state contain no salary digits (`test_a6_*`).
  - The edit form is filled only after `authorize`.
  - Search doesn't cover salary.
  - Forcing `sortBy=base_salary desc` from the browser falls back to employee_number order.
  - The dashboard shows no salary.
  - The export has no salary column (Employee number, Name, Department, Date, In, Out, Hours, Late, Status).
- **Server-side authorization:** every data-changing Livewire action checks `manage-hr` (clockIn, clockOut,
  openImport, analyzeImport, confirmImport, employees create/edit/save/confirmDelete/delete, departments
  create/edit/save/delete).
  - `cancelImport` and `restartImport` only touch the caller's own component state.
  - `editingId`, `deletingId`, `preview` and `importResult` are `#[Locked]`.
  - The employees `updated()` hook only resets the page.
- **Guests:** export, template and sample-scans are behind `auth` + `verified`. The gates' `User $user`
  signature makes them deny guests. The template and sample routes expose only data a viewer already sees.
- **Fortify:**
  - Registration is off.
  - Password reset only `forceFill`s the password.
  - The profile form fills only validated name and email, so `role` can't be mass-assigned there even though
    it is `#[Fillable]`.
  - The DB default of `viewer` applies to any other creation path.
- **Clock-in concurrency:** `createOrFirst` inside `DB::transaction` uses a savepoint, which is safe on PG.
  `lockForUpdate()` is a no-op on SQLite, not an error.
- **linkPunches:** its whereIn × whereIn scope re-touches other days of the same people but recomputes the same
  values (`test_p7_*`: is_used flags identical before and after).
  - The correlated UPDATEs read `attendances` while updating `attendance_punches` (different tables, valid on
    MySQL).
  - `a.date = work_date` and `clock_in = punched_at` compare the same `Y-m-d[ H:i:s]` strings that every write
    path stores.
- **Upsert conflict targets:** both match unique indexes, (employee_id, date) and (employee_id, punched_at).
  `analyze()` never yields the same employee+date or employee+second twice, so the counts and PG's "cannot
  affect row a second time" error are not an issue.
- **Pairing edge cases:**
  - A web clock-out superseded by a later machine scan: the later one becomes clock_out, and a 2nd web clock-out
    answers "already". Fine.
  - A web clock-out earlier than the clock-in is not reachable, because the day-row import rejects times later
    than now.
- **Attendance page:** the query count stays constant with rows: 8 queries for 5 and for 45 rows
  (`test_m2_*`; the listener was registered twice, so the raw 16 is doubled).
  - Changing the date resets pagination.
- **WorkTime:**
  - `'08:00'`, `'8:00'`, `'08.00'` and `'08:00:00'` all work.
  - An overnight next-day clock-out gives 8.0 h.
  - The timezone is the app's (Asia/Jakarta, no DST).
- **Export:**
  - Ordered by date, clock_in, id.
  - `cursor()` keeps memory flat on SQLite and PG. On MySQL, PDO buffers the result set, but as plain rows that
    is acceptable at 31 days.
  - Dates go in as text, and `safeText` blocks formulas.
  - The department inner join is safe because `department_id` is NOT NULL and restrictOnDelete.
- **`register_shutdown_function`:** fine for PHP-FPM. Note that every export adds one closure, which would pile
  up in a long-running worker (Octane or queue).
- **Migrations:** `migrate:rollback --step=3` and `migrate` run cleanly on SQLite. `git status` is clean and
  `storage/app/tmp` is empty after all runs.
- **Static checks:** phpstan 0 errors, pint clean.
