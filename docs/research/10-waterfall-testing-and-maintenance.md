# Mini HRIS – Waterfall review, part C: Verification (Phase 4) + Maintenance (Phase 6)

Repo: `C:/Users/LEGION/Documents/mini-hris` at `321a5fe` (branch `main`, **no git remote configured**), reviewed 2026-11-11.
Everything below was run in scratch clones (`scratch/mini-hris-copy`, `scratch/mh-clone`). The real project was not touched and `git status` there is still clean.
Raw evidence lives in `scratch/wfC/` (verify.log, fresh.log, junit1..3.xml, mutations.json, mutate.py, mutate.log). The clones are deleted at the end. `scratch/wfC/` (evidence + `mutate.py`) is kept.

Severity: **S1** blocks the goal (recruiter/deploy) · **S2** real gap · **S3** polish. Effort: **XS** <15 min · **S** <1 h · **M** half a day · **L** a day or more.

---

## PHASE 4 – VERIFICATION

### 4.1 Suite, static analysis, style (evidence: wfC/verify.log)

| Check | Result |
|---|---|
| `artisan test` run 1 (cold) | 145 tests: 143 passed, 2 skipped (Registration, because it is disabled). 458 assertions. 107 s phpunit, 182 s wall |
| run 2 | same result, 18.8 s |
| run 3 | same result, 18.0 s |
| Flakiness | **none**: identical pass/skip counts in all 3 runs, plus a 4th run in the fresh clone (143/2, 85 s cold) |
| `phpstan analyse` (level 7, larastan) | 0 errors |
| `pint --test` | passed |
| Coverage driver | none (no xdebug or pcov), so there are no coverage numbers. The mapping below was done by hand |

The cold/warm gap (107 s vs 18 s) is Blade/Livewire view compilation plus Defender scanning on the first run. In the cold run, `test_upload_preview_then_confirm_through_the_page` took 22.7 s, the export test 17.8 s and the dashboard visit 12.3 s. Warm, no test takes more than 1 s (slowest: export 0.98 s, seeder 0.52 s). **No test is slow in itself.** Flakiness: 0 failures in the 3 dedicated runs. The mutation runs did surface one flaky test (T8). CI always runs cold, so expect about 1–2 min there.

### 4.2 Behaviour → test map (untested items in **bold**)

| Unit | Covered by | Untested behaviour |
|---|---|---|
| `Attendance::isLate/minutesLate` | AttendanceTest (07:55, 08:00, 08:20), HardeningTest late_tolerance, seconds | **`hris.work_start` other than 08:00** (e.g. a 07:00 plantation shift) is never tested. `workStart()` is only tested indirectly |
| `Attendance::hoursWorked` | clock_out_records_hours_worked | **rounding**, and the overnight case (clock out after midnight is impossible today: undocumented) |
| `Employee::normalisePin/search/employedOn/current/former/isEmployedOn/startsLater/isCurrent` | ScanLogImportTest pin test, HardeningTest search, SecondReviewTest employment tests | see mutations M17–M20, M25. **`former()` is only reached through the showFormer toggle** |
| `AttendanceStats::forDay` | Dashboard, SecondReview "same numbers" | – |
| `AttendanceStats::mostLate` | SecondReview most_late_covers_exactly_30_days… | **tolerance inside mostLate is untested (M03 survived)**, and so is `$limit` |
| `AttendanceSpreadsheet::export/template/sampleScans/analyze/commit/import` | AttendanceImportExportTest, SecondReviewTest | **transaction rollback (M12)**. The **366-day boundary** is only tested far from the edge (2024→2026) |
| `SpreadsheetReader::parseTime/parseDate/parseDateTime/combine/mapHeader/cleanCell` | only indirectly, through import tests | **no unit tests**: Excel fraction `<0`/`>=1`, serial dates, the alias table |
| `ScanLogImport::layout/analyze/state` | ScanLogImportTest (ZKTeco, BioTime, Fingerspot, Indonesian) | **duplicate-window boundary and a custom `HRIS_SCAN_DUPLICATE_MINUTES` (M10 survived)**, and **`layout()` returning null for an unknown header** |
| `AttendanceExportController` | export / bad ranges / one end / back to same day | **`throttle:20,1` never asserted** |
| `User::initials` | none (starter kit) | **untested** (trivial) |
| Employees page: `sort`, `create/edit/save`, `confirmDelete/delete`, `mustCoverAttendance`, `normalisePhone`, `updated()` resetPage | EmployeeManagement, Hardening, SecondReview | **status filter (`employment_status`) has 0 tests**, **sort direction toggle (asc→desc)**, **`#[Locked] deletingId` (M08 survived)**, `updated()` resetting the page on filter change |
| Departments page: create/edit/save/delete | EmployeeManagement, Hardening (unique code, locked id, empty state) | **the FK-refusal branch in `delete()`** (race) |
| Attendance page: `mount/updatedDate/normaliseDate`, `clockIn/clockOut`, `openImport/analyzeImport/confirmImport/cancelImport/restartImport`, `rowsToSave` | AttendanceTest, Hardening, SecondReview, import tests | **`openImport` resetting state**, and the toast text for "already clocked out" is not asserted |
| Dashboard: `today/headcount/byStatus/recentJoiners/mostLate` | DashboardTest, SecondReview | **`byStatus` (0 tests)**, the `recentJoiners` ordering and limit |
| Cross-cutting | – | **No authorisation model**: every verified user is a full HR admin and no test pins that down. **The suite only runs on SQLite**, while production will probably use MySQL |

### 4.3 Mutation testing (mini-hris-copy, one mutation at a time, HRIS test classes, `--stop-on-failure`)

| # | Mutation | File | Result | Killed by / why it survived |
|---|---|---|---|---|
| M01 | isLate > becomes >= | `Attendance.php` | ✅ caught | `AttendanceTest::test_exactly_eight_is_not_late` |
| M02 | tolerance ignored in isLate | `Attendance.php` | ✅ caught | `HardeningTest::test_late_tolerance` |
| M03 | mostLate tolerance ignored | `AttendanceStats.php` | ❌ **survived** | No test has a late clock-in inside the tolerance window that mostLate should skip |
| M04 | day-per-row import: isFuture check removed | `AttendanceSpreadsheet.php` | ✅ caught | `AttendanceImportExportTest::test_bad_rows_are_skipped_and_reported_with_row_numbers` |
| M05 | scan import: isFuture check removed | `ScanLogImport.php` | ✅ caught | `ScanLogImportTest::test_days_outside_employment_or_in_the_future_are_rejected` |
| M06 | URL date: future allowed | `⚡index.blade.php` | ✅ caught | `HardeningTest::test_bad_or_future_date_in_the_url_falls_back_to_today` |
| M07 | #[Locked] dropped on attendance preview | `⚡index.blade.php` | ✅ caught | `AttendanceImportExportTest::test_preview_cannot_be_changed_from_the_browser` |
| M08 | #[Locked] dropped on employee deletingId | `⚡index.blade.php` | ❌ **survived** | Only editingId (employees, departments) and preview are tested as locked. A forged deletingId would let the browser choose which employee to delete |
| M09 | #[Locked] dropped on attendance importResult | `⚡index.blade.php` | ⚠️ **wrong-reason kill, counted as survived** | The only failure was `AttendanceTest::test_seeder_fills_several_days_and_can_run_twice` with `UNIQUE constraint failed` (attendance_punches). That has nothing to do with the mutation. It is a **flaky test** (see T8). No test tries to set `importResult` |
| M10 | duplicate window >= becomes > | `ScanLogImport.php` | ❌ **survived** | No scan exactly 5 min after the first one. A 5-min gap stops counting as a clock out |
| M11 | duplicate window ignored (any 2nd scan = out) | `ScanLogImport.php` | ✅ caught | `ScanLogImportTest::test_zkteco_attlog_first_scan_is_clock_in_last_is_clock_out` |
| M12 | DB::transaction removed from commit() | `AttendanceSpreadsheet.php` | ❌ **survived** | No test makes commit() fail halfway, so a partial import would go unnoticed |
| M13 | mb_scrub removed from cleanCell | `SpreadsheetReader.php` | ❌ **survived** | Without mb_scrub, `preg_replace(/u)` returns null on bad bytes, so the whole cell silently becomes ''. The test only asserts 'not found' and no crash, which still holds |
| M14 | mb_scrub removed from preview file name | `⚡index.blade.php` | ❌ **survived** | No upload with a non-UTF-8 file name (e.g. from an ANSI zip) |
| M15 | hash check skipped on confirm | `⚡index.blade.php` | ✅ caught | `SecondReviewTest::test_confirm_with_a_vanished_upload_saves_nothing_and_says_so` |
| M16 | FILO replaced by trusting machine state flags | `ScanLogImport.php` | ✅ caught | `ScanLogImportTest::test_analyze_previews_scans_without_saving` |
| M17 | employedOn end_date clause removed | `Employee.php` | ✅ caught | `HardeningTest::test_a_past_last_working_day_makes_the_employee_a_former_employee` |
| M18 | employedOn end_date >= becomes > | `Employee.php` | ❌ **survived** | Nothing tests someone whose end_date == the day (last working day counts as employed) |
| M19 | isEmployedOn end_date gte becomes gt | `Employee.php` | ❌ **survived** | Same last-day boundary for isEmployedOn (clock-in on the last working day would be refused) |
| M20 | normalisePin keeps leading zeros | `Employee.php` | ✅ caught | `ScanLogImportTest::test_machine_pin_is_normalised_unique_and_searchable` |
| M21 | storePunches never marks used scans | `AttendanceSpreadsheet.php` | ✅ caught | `ScanLogImportTest::test_zkteco_attlog_first_scan_is_clock_in_last_is_clock_out` |
| M22 | storePunches marks used even when kept | `AttendanceSpreadsheet.php` | ❌ **survived** | The keep-existing test asserts the attendance times, but not that the new scans stay is_used=false |
| M23 | storePunches does not reset is_used | `AttendanceSpreadsheet.php` | ❌ **survived** | No test re-imports a day whose used scans change, then checks that the old ones get unmarked |
| M24 | export max range >= becomes > | `AttendanceExportController.php` | ❌ **survived** | The range test uses 1,043 days, far from the 366 limit |
| M25 | former() < becomes <= | `Employee.php` | ❌ **survived** | Nothing tests end_date == today. Today's leaver would disappear from the list a day early |
| M26 | clockOut whereNull guard removed | `⚡index.blade.php` | ✅ caught | `HardeningTest::test_clocking_out_twice_keeps_the_first_time` |
| M27 | day-per-row: replaced punches not unmarked | `AttendanceSpreadsheet.php` | ✅ caught | `ScanLogImportTest::test_a_day_per_row_import_unmarks_the_scans_it_replaces` |
| M28 | delete uploaded file after confirm removed | `⚡index.blade.php` | ✅ caught | `SecondReviewTest::test_uploads_are_deleted_after_saving_and_after_cancel` |

**Mutation score: 15/28 = 54 %** (16 killed by the suite, minus 1 wrong-reason kill (M09); 13 survived). All of the requested categories were covered. Strong: lateness rule, future-date guards, `#[Locked]` preview, hash check on confirm, FILO pairing, employedOn clause, PIN normalising, clock-out race guard, upload deletion. Weak: **boundaries** (the 5-min window, the last working day, end_date == today, the 366-day export), **failure paths** (transaction, mb_scrub), and **is_used bookkeeping when a day is kept or re-imported**. None of the survivors is a bug in the current code; each one is a regression the suite would not catch.

Method: `wfC/mutate.py` applies one exact-string mutation (pattern count must be 1), runs `artisan view:clear` and then `artisan test --stop-on-failure --filter '(AttendanceImportExportTest|AttendanceTest|DashboardTest|EmployeeManagementTest|HardeningTest|ScanLogImportTest|SecondReviewTest)'`, and finally `git checkout -- .`. The copy was verified clean at the end.

### 4.4 Test design review

| # | Finding | Sev | Effort |
|---|---|---|---|
| T1 | **Time pinning is mostly good.** The 3 import suites pin `now()` to 2026-11-10 12:00 in setUp. The clock-in tests use `travelTo(today()->setTime(..))`. Tests without a pin only use past literal dates (`2026-01-05`) or relative ones, so there is no midnight or weekday flakiness. Only nit: pinning to a 2026 date while other tests use real `today()` mixes two styles. A shared `freezeWorkday()` helper in TestCase would make this explicit | S3 | XS |
| T2 | **Duplicated helpers** `sheet()`, `employee()`, `xlsx()`, `file()/csv()`, `tempFiles` + tearDown unlink appear in AttendanceImportExportTest, ScanLogImportTest and SecondReviewTest (3 copies, with slightly different signatures). Extract a `tests/Concerns/MakesImportFiles` trait | S3 | S |
| T3 | **Test classes are named after the process, not the feature** (`HardeningTest`, `SecondReviewTest`). A recruiter or reviewer can't find "the scan import tests". Move the tests into `Employees/…`, `Attendance/…`, `Import/…` | S3 | S |
| T4 | **Wrong-reason / weak passes.** (a) The export range test uses ranges far from the 366-day limit, so an off-by-one survives (M24). (b) `test_loading_regions_set_aria_busy` asserts a raw markup string, which is brittle. (c) The `expectException(CannotUpdateLockedPropertyException)` tests are correct, but only 3 of the 5 locked props are covered (M08). (d) `test_confirm_with_a_changed_file_saves_nothing` is a good one: it asserts both the error and `Attendance::count() === 0` | S2 | S |
| T5 | Starter leftovers: `tests/Unit/ExampleTest` (`assertTrue(true)`) and `Feature/ExampleTest`. Delete the first and keep the `/` 200 check | S3 | XS |
| T6 | There are no unit tests at all (`tests/Unit` holds only the example). The pure functions `SpreadsheetReader::*` and `Employee::normalisePin` are ideal fast unit tests | S2 | S |
| T7 | Seeder test (`test_seeder_fills_several_days_and_can_run_twice`) is good, but `AttendanceSeeder` itself takes **19 s** on a fresh DB (row-by-row `AttendancePunch::create`). Wrap it in a transaction / bulk insert so the nightly demo reset is fast | S3 | S |

| T8 | **Flaky test found by mutation run M09:** `test_seeder_fills_several_days_and_can_run_twice` failed once (`UNIQUE constraint failed`, AttendanceTest.php:129) in about 33 runs. `AttendanceSeeder` picks random clock-in/out seconds and `AttendancePunch::create`s them. On the second run, a random timestamp can match a run-1 punch of the same employee, which breaks the `(employee_id, punched_at)` unique index. Re-seeding also leaves the run-1 scans linked and `is_used=true`, so the day shows 4 'used' scans. Fix: delete that day's punches before re-creating them (or `insertOrIgnore`), and `fake()->seed()` in the test | **S2** | XS |

### 4.5 CI (`.github/workflows/tests.yml`, `.github/dependabot.yml`)

What it does: ubuntu-latest, PHP **8.5** (setup-php, `coverage: none`), Node **22**, `composer setup` (composer install → .env → key:generate → migrate --force → `npm install` → `npm run build`), then `composer ci:check` (config:clear → `pint --parallel --test` → `phpstan analyse` → `artisan test`). The actions are pinned by SHA, and all 3 SHAs exist on GitHub (API returned 200). `persist-credentials: false` and `permissions: contents: read` are good practice.

**Would it pass on GitHub now? Probably yes, but it has never run, because the repo has no remote.** The same steps all succeeded on a fresh Windows clone. On Linux the ⚡ file names are fine, and the Linux-only optional deps (`@tailwindcss/oxide-linux-x64-gnu`, `lightningcss-linux-x64-gnu`) install there. setup-php's default `memory_limit=-1` covers phpstan, which needs `--memory-limit=1G` locally.

| # | Gap | Sev | Effort |
|---|---|---|---|
| C1 | **No GitHub remote / never pushed**, so there is no green badge and nothing for a recruiter to see | S1 | XS |
| C2 | No composer/npm cache (`actions/cache` on `vendor`/composer cache dir, `setup-node cache: npm`). Every run downloads everything | S3 | XS |
| C3 | Uses `npm install` instead of `npm ci` (lockfile drift) | S3 | XS |
| C4 | No MySQL job. The suite proves SQLite only, but the deploy target is MySQL. Add a matrix job with a `mysql:8` service and `DB_CONNECTION=mysql` | S2 | S |
| C5 | No `composer audit` / `npm audit --omit=dev` step. Dependabot only watches `github-actions`; add the `composer` and `npm` ecosystems | S3 | XS |
| C6 | No `concurrency:` cancel-in-progress and no `timeout-minutes` | S3 | XS |
| C7 | `.gitattributes` still export-ignores `.github/workflows/browser-tests.yml` (a file that doesn't exist) **and `README.md`** (see M-G3) | S3 | XS |
| C8 | `composer.json` `allow-plugins` still lists `pestphp/pest-plugin` (Pest isn't used) | S3 | XS |

### 4.6 Ranked tests to add

| Rank | Test name (suggested class) | Kills / covers | Effort |
|---|---|---|---|
| 1 | `AttendanceStatsTest::test_most_late_ignores_lateness_within_tolerance` | M03 (survived) | XS |
| 2 | `ScanLogImportTest::test_a_scan_exactly_the_duplicate_window_after_the_first_is_a_clock_out` + `test_duplicate_window_follows_config` | M10 (survived) | XS |
| 3 | `EmployeeLockedStateTest::test_deleting_id_cannot_be_set_from_the_browser` | M08 (survived) | XS |
| 4 | `ImportTransactionTest::test_a_failing_row_rolls_back_the_whole_import` (force a DB error on row 2, assert 0 rows) | M12 | S |
| 5 | `AttendanceExportTest::test_export_accepts_366_days_and_rejects_367` | M24 boundary | XS |
| 6 | `LateRuleTest::test_work_start_from_config_decides_who_is_late` (07:00 shift) | untested config | XS |
| 7 | `EmployeeListTest::test_status_filter_shows_only_that_employment_status` + `test_sort_toggles_direction` | untested branches | XS |
| 8 | `DashboardTest::test_headcount_by_employment_status` + `test_recent_joiners_newest_first_limited` | byStatus 0 tests | XS |
| 9 | CI job `mysql` running the whole suite (not one test, but the highest-value addition for deploy) | portability | S |
| 10 | `SpreadsheetReaderTest` (unit): `test_parse_time_rejects_excel_fractions_outside_a_day`, `test_parse_date_reads_excel_serials`, `test_map_header_matches_indonesian_aliases` | pure functions | S |
| 11 | `AttendanceExportTest::test_export_is_rate_limited_after_20_requests` | throttle | XS |
| 12 | `AccessTest::test_unverified_user_cannot_open_hris_pages` (and later `test_demo_user_cannot_write`) | auth/demo | S |
| 13 | `ImportCleanupTest::test_upload_is_deleted_after_confirm` (if M28 survives) | personal data | XS |

---

## PHASE 6 – MAINTENANCE

### 6.1 Fresh-clone reproducibility (scratch/mh-clone, evidence: wfC/fresh.log)

**There is no `README.md` in the repo root**, so "from README alone" fails at step 0. A stranger has to guess from `composer.json` (`composer setup`). The steps below are what a README should say. Each one was run and verified:

| # | Step | Result | Time |
|---|---|---|---|
| 1 | `git clone` + `composer install` | OK (done in the earlier attempt) | ≈ 8.5 min on Windows/Defender |
| 2 | `php -r "file_exists('.env') \|\| copy('.env.example','.env');"` | OK | 0 s |
| 3 | `php artisan key:generate` | OK | 24 s (cold) |
| 4 | `php artisan migrate --force` | OK. It creates `database/database.sqlite` by itself (5 migrations) | 3 s |
| 5 | `php artisan db:seed --force` | OK: 1 user `admin@mini-hris.test`, 40 employees, 553 attendance rows. **`composer setup` does NOT seed**, so after `composer setup` there is no login at all | 22 s (AttendanceSeeder 19 s) |
| 6 | `npm ci` | OK, 118 packages, 0 vulnerabilities | 22 s |
| 7 | `npm run build` (`vp build`, vite-plus) | OK, `public/build/manifest.json`, CSS 420 kB (43 kB gzip) | 3 s |
| 8 | `php artisan test` | 143 passed, 2 skipped | 101 s cold |
| 9 | In-app render (kernel handle, no server): `/`, `/login`, `/dashboard`, `/employees`, `/departments`, `/attendance`, `/attendance/template`, `/attendance/sample-scans` | all **200** as the seeded admin (email already verified) | – |

Reproducible: **yes**. Documented: **no**. Note: `/` serves the stock 64 KB Laravel welcome page.

### 6.2 Docs for a recruiter

| # | Item | Sev | Effort |
|---|---|---|---|
| D1 | **Write `README.md`**: one-line pitch ("Indonesian HRIS: employees, attendance, fingerprint-machine import"), a GIF or 3 screenshots (dashboard, attendance with late badges, import preview), a feature list, an "Indonesian rules implemented" section (toleransi keterlambatan, First-In-Last-Out fingerprint pairing, ZKTeco/BioTime/Fingerspot formats, `;` CSV from Indonesian Excel, employment by join/end date, PDP-safe fake data), stack badges, a CI badge + "145 tests", quick start (the 8 steps above), demo login, links to `docs/research/README.md` and the code reviews, and a roadmap (leave, payroll PPh 21 TER/BPJS) | **S1** | S |
| D2 | Architecture section: Livewire SFC pages → Services (`AttendanceSpreadsheet`, `ScanLogImport`, `SpreadsheetReader`, `AttendanceStats`) → Eloquent models. Two-step import (analyze → hash-checked commit in a transaction). Security choices (`#[Locked]`, sort allow-list, formula-injection guard, `mb_scrub`). A small mermaid diagram is enough | S2 | S |
| D3 | `docs/screenshots/` folder (none exist) | S2 | S |
| D4 | No LICENSE file (composer says MIT). Add one or say "all rights reserved" | S3 | XS |
| D5 | `composer.json` still says `"name": "laravel/livewire-starter-kit"`, "The official Laravel starter kit for Livewire". Rename to `evan/mini-hris` with a real description | S3 | XS |
| D6 | Document "how a new HR user gets a login" (see 6.3 G5) | S2 | XS |

### 6.3 Configuration

| # | Finding | Sev | Effort |
|---|---|---|---|
| G1 | **`.env.example` has none of the `HRIS_*` keys** read by `config/hris.php` (`HRIS_WORK_START=08:00`, `HRIS_WORK_END=17:00`, `HRIS_LATE_TOLERANCE=0`, `HRIS_SCAN_DUPLICATE_MINUTES=5`), so nobody knows they exist. Add them with comments | S2 | XS |
| G2 | `APP_TIMEZONE=Asia/Jakarta` is in `.env.example` and is also the default in `config/app.php`. Good. `APP_FAKER_LOCALE=id_ID` is good (the config default is `en_US`, but the example overrides it). `APP_LOCALE=en`: the UI is English, which is fine for a portfolio. If you keep it, say so in the README; otherwise add an `id` translation later | S3 | – |
| G3 | `APP_URL=http://localhost:8000`, but you develop on Herd `mini-hris.test`. Opening the site on the wrong host breaks the session cookie (419). Mention both in the README | S3 | XS |
| G4 | **Mail:** `MAIL_MAILER=log`. Fortify password reset and email verification are enabled (`Features::resetPasswords()`, `emailVerification()`) and the HRIS routes use the `verified` middleware. In production, reset links land in `laravel.log`, and a new user can never verify. Configure SMTP (Resend/Mailtrap/SES/Brevo) plus a real `MAIL_FROM_ADDRESS`, or turn verification off for the demo | S2 | S |
| G5 | **New HR user with registration closed:** there is no user-management page and no artisan command. Today the only way is `tinker` (and you must also set `email_verified_at`, or the user is stuck on the verify screen). Add `php artisan hris:user {email} {name}` (prompts for a password, marks the address verified) or an admin "Users" page | S2 | S |
| G6 | Production `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning` (Railway: `LOG_CHANNEL=stderr`), `SESSION_SECURE_COOKIE=true`, consider `SESSION_ENCRYPT=true`, `BCRYPT_ROUNDS=12` (OK). Change the demo password from `password` everywhere except the public demo | S2 | XS |
| G7 | **Trusted proxies:** `bootstrap/app.php` `withMiddleware` is empty. Behind Railway's or Nginx's TLS proxy without `$middleware->trustProxies(at: '*')`, Laravel builds `http://` URLs (mixed content) and the **signed Livewire upload URL fails validation**, which breaks the attendance import | **S1 (deploy)** | XS |
| G8 | **Upload size:** the app allows 5 MB (`max:5120`), but **Herd's PHP has `upload_max_filesize=2M`** (`post_max_size=8M`). Files of 2–5 MB already fail locally with a generic Livewire upload error, and default PHP builds on a VPS do the same. Set `upload_max_filesize=8M` / `post_max_size=10M` (+ nginx `client_max_body_size 10m`) | S2 | XS |

### 6.4 Dependencies (read-only, in mh-clone)

| Command | Result |
|---|---|
| `composer audit` | **No security vulnerability advisories found** |
| `npm audit --omit=dev` | **0 vulnerabilities** (all packages are under `dependencies`, so `--omit=dev` covers everything) |
| `npm audit` | 0 vulnerabilities |
| `composer outdated --direct` | minor/patch: laravel/framework 13.40.0→13.42.0, fortify 1.41.0→1.42.0, tinker 3.0.2→3.1.0, pail 1.2.7→1.3.0, pint 1.32.1→1.32.2, sail 1.69.0→1.70.0, collision 8.9.5→8.9.6. Major: phpunit 12.5.43→13.4.6 (hold) |
| `npm outdated` | @laravel/passkeys 0.2.0→0.4.1 (0.x, so expect breaking changes), vite-plus / vite-plus-core 1.4.0→1.6.0. The Linux-only optionals show MISSING on Windows (expected) |

| # | Item | Sev | Effort |
|---|---|---|---|
| P1 | `composer update` for the 7 minor/patch packages, then re-run the suite. Hold phpunit 13 | S3 | XS |
| P2 | `@rollup/rollup-linux-x64-gnu` is pinned to `4.9.5` in `optionalDependencies`, an old starter-kit pin that vite-plus doesn't need. Remove it, or leave it (harmless) | S3 | XS |
| P3 | Add Dependabot for `composer` and `npm` (only `github-actions` is configured) | S3 | XS |
| P4 | `.npmrc` sets `ignore-scripts=true` + `audit=true`, which is good supply-chain hygiene. Keep it, and mention it in the README | – | – |

### 6.5 Git hygiene

| # | Finding | Sev | Effort |
|---|---|---|---|
| H1 | No generated files are committed: `public/build`, `vendor`, `node_modules`, `.env`, `*.sqlite*`, `storage/app/*` (incl. `tmp/`) are all ignored. 161 tracked files, nothing secret. Good | – | – |
| H2 | Line endings: `.gitattributes` has `* text=auto eol=lf`, and the index is all LF. With `core.autocrlf=true`, 4 files are CRLF in the working tree (3 docs/research `.md` and the attendance ⚡ page) but don't show as modified. No action needed. To silence warnings, set `git config core.autocrlf input` (or false) for this repo | S3 | XS |
| H3 | **⚡ file names** (11 tracked Livewire SFCs): fine on Linux/ext4, GitHub and Railway (which build from git). Risks: older zip tools / Windows Explorer extracting a non-UTF-8-flagged zip, FTP deploys, and `git status` showing `\342\232\241` (set `core.quotepath=false`). Livewire 4 doesn't require the emoji (`make:livewire --emoji=false` / config), so renaming to `index.blade.php` would remove the risk. Optional | S3 | S |
| H4 | `.gitattributes` export-ignores `README.md` and a non-existent `browser-tests.yml`. Once a README exists, it would be **left out of `git archive` zips**. Remove both lines | S3 | XS |
| H5 | No remote. Create a GitHub repo and push `main` | S1 | XS |
| H6 | `docs/samples/mesin-absensi-contoh.csv` holds only fake `EMP-000x` data. OK for PDP | – | – |

### 6.6 Deployment checklist (Railway or VPS + MySQL)

1. **Database:** run the suite against MySQL 8 first (CI C4). The code already avoids `CAST AS INTEGER` and uses `escape '!'`. Check `utf8mb4` + `utf8mb4_unicode_ci`, check that the unique `(employee_id,date)` and `(employee_id,punched_at)` indexes migrate, and check `whereDate` on the string work-date columns.
2. **Build:** `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`, `php artisan migrate --force`, then `config:cache route:cache view:cache event:cache`. Railway: set these in the build/deploy commands (Railpack/Nixpacks PHP) and make sure PHP 8.5 is available. Otherwise pin `php ^8.3` and test on 8.4.
3. **Writable dirs:** `storage/` and `bootstrap/cache/` must be writable by the PHP user (VPS: `chown -R www-data storage bootstrap/cache`). `storage/app/tmp` is created at runtime (0755) for exports, and Livewire uploads go to `storage/app/private/livewire-tmp`. Railway's disk is **ephemeral**, which is fine for these temp files but not for anything permanent. Add a scheduled cleanup (`livewire:configure-s3-upload-cleanup` doesn't apply to local disks, so write a small `schedule` task that deletes `tmp/*` older than 1 h), because downloads that fail mid-way leave files behind.
4. **PHP limits:** `upload_max_filesize ≥ 6M`, `post_max_size ≥ 8M`, nginx `client_max_body_size 10m` (G8). `memory_limit 256M` for big XLSX reads.
5. **HTTPS:** `trustProxies(at: '*')` (G7), `APP_URL=https://…`, `SESSION_SECURE_COOKIE=true`, HSTS on the VPS. Use `/up` as the health check.
6. **Env:** `APP_KEY` generated once and stored as a secret, `APP_DEBUG=false`, real SMTP (G4), `QUEUE_CONNECTION=database` is fine (nothing is queued today) or use `sync`, `CACHE_STORE=database`, `SESSION_DRIVER=database`.
7. **Scheduler:** a cron line `* * * * * php artisan schedule:run` (VPS) or a Railway cron service, for the demo reset and the tmp cleanup.
8. **Backups** (VPS): nightly `mysqldump` off the server. Not needed for the demo DB.
9. **Public demo safety:**
   - **Nightly reset**: scheduled `migrate:fresh --seed --force` at 03:00 WIB (fix the 19 s seeder first, T7).
   - **Read-only or locked demo user**: the starter kit lets any logged-in user change the password and email, enable 2FA or passkeys, or **delete the account** on `/settings/*`. One visitor can lock every recruiter out of the shared demo login. Hide or block those for the demo user (a Gate/middleware `demo` flag) and block writes or HR deletes, or allow writes and rely on the nightly reset, with a "demo data resets nightly" banner.
   - **PDP (UU 27/2022 Pelindungan Data Pribadi):** only Faker `id_ID` data, no real NIK/NPWP/phone numbers. Say so on the login page and in the README. Never import real attendance files into the demo, add `robots.txt` `Disallow: /` / `noindex`, and keep the login throttle (Fortify: 5/min per email+IP, already in place).
10. **Monitoring:** `LOG_CHANNEL=stderr` on Railway. Optional: Sentry/Nightwatch.

### 6.7 "Recruiter impressed in 2 minutes" polish list (ranked)

1. **Push to GitHub with a README** (pitch, GIF, features, Indonesian rules, quick start, demo login), the **CI badge green**, and "145 tests · PHPStan level 7 · Pint" badges. (S1, S)
2. **Live demo URL** (Railway) with the demo login printed on the login page and a "fake data, resets nightly" banner. (S1, M)
3. Replace the stock Laravel welcome page at `/` with a small landing page (or redirect to `/login`). The first screen currently says "Laravel". (S2, XS)
4. Screenshots: dashboard (today's numbers, most-late list), attendance (late badges, scan tooltip), the two-step import preview with row errors. (S2, S)
5. An "Indonesian HR rules" section linking `docs/research/02-payroll-and-labour-rules-2026.md`, plus a roadmap: Leave → Overtime → Payroll (PPh 21 TER, BPJS) → Payslip PDF. (S2, XS)
6. A "Security & data quality" section: `#[Locked]`, formula-injection guard, upload hash check, UTF-8 scrubbing, personal-data files deleted. Interviewers love this, and it already exists in the code. (S2, XS)
7. Rename the test classes by feature and delete the example tests (T3, T5). (S3, S)
8. Fix the starter-kit identity in `composer.json`, `.gitattributes` and `allow-plugins` (D5, H4, C8). (S3, XS)
9. Add `hris:user` command / Users page (G5): shows you thought about how HR gets an account. (S2, S)
10. LICENSE plus a short CHANGELOG showing the step-by-step commits (Step 1 … 3.6 + two code reviews). (S3, XS)

---

## Top 10 overall (severity × effort)

| Rank | Item | Ref | Sev | Effort |
|---|---|---|---|---|
| 1 | Create a GitHub remote, push `main`, get CI green, add badges | C1/H5 | S1 | XS |
| 2 | Write a root `README.md`: pitch, screenshots/GIF, features, Indonesian rules, verified 8-step quick start, demo login, docs links, architecture. Remove `README.md export-ignore` | D1/D2/H4 | S1 | S |
| 3 | Add `trustProxies(at: '*')` + HTTPS env before any Railway/VPS deploy (otherwise Livewire signed uploads and URLs break) | G7 | S1 (deploy) | XS |
| 4 | Fix the flaky seeder test (random punch timestamps collide with the unique index when the seeder runs twice). Re-seeding also leaves stale `is_used` scans. Use `insertOrIgnore`/delete the day's punches first, and seed Faker | T8 | S2 | XS |
| 5 | Kill the 13 surviving mutants with the ranked tests in 4.6 (boundaries: 5-min window, last working day, end_date == today, 366 days; transaction rollback; deletingId lock; mostLate tolerance; is_used when kept/re-imported) | 4.3/4.6 | S2 | S |
| 6 | Public demo safety: nightly `migrate:fresh --seed`, block settings/password/delete-account for the shared demo login, fake-data/PDP banner, noindex | 6.6 #9 | S2 | M |
| 7 | Upload limits: Herd PHP `upload_max_filesize=2M` < the app's 5 MB rule. Set 8M/10M locally and in production (+ nginx) | G8 | S2 | XS |
| 8 | Account lifecycle: `hris:user` command (verified email) or a Users page; real SMTP for reset/verify; document it | G4/G5 | S2 | S |
| 9 | Add a MySQL CI job, plus composer/npm caching, `npm ci` and audit steps; extend Dependabot to composer+npm | C2–C5 | S2 | S |
| 10 | Add the `HRIS_*` keys to `.env.example`, rename `composer.json` away from the starter kit, replace the stock welcome page, apply the 7 minor dependency updates | G1/D5/6.7#3/P1 | S3 | XS |
