# Mini HRIS: second code review (commit 2b2190a, "Step 3.5: fix code-review findings")

**Scope:** this review checks every finding in `docs/research/04-code-review-steps-1-3.md` against the code as it stands after 2b2190a, then looks for new or missed flaws in the files that commit changed.

**Method:**
- Read the code.
- Wrote 19 throw-away probes:
  - `scratch/Review2ProbeTest.php` (p01–p18) and `scratch/Review2Probe2Test.php` (NBSP).
  - They extend `Tests\TestCase` with RefreshDatabase and run against in-memory SQLite.
  - Most of them pin the clock to 2026-11-10 12:00.
- No project files were changed.
  - One probe crashed on its first run and left an xlsx in `storage/app/tmp`. I removed it, so the directory is back to its original state.
  - `git status` is clean.

**Abbreviations:** `ATT` = `resources/views/pages/attendance/⚡index.blade.php`, `EMP` = `resources/views/pages/employees/⚡index.blade.php`, `DASH` = `resources/views/pages/⚡dashboard.blade.php`, `SHEET` = `app/Services/AttendanceSpreadsheet.php`.

## Baseline (run 3 times)

| Check | Result |
|---|---|
| `artisan test` ×3 | 98 tests: 96 passed, 2 skipped (registration is disabled), 290 assertions, in **all 3 runs**. Times were 100 s (cold), 8.6 s and 11.4 s. No flakiness. |
| `phpstan analyse` | 0 errors |
| `pint --test` | pass |
| CI (`composer ci:check`, which runs `test`) | Runs pint --test, phpstan and the tests. |
| Leftovers | `storage/app/tmp` was empty after the 3 suite runs. `storage/framework/testing/disks/tmp-for-tests/livewire-tmp/` keeps the last run's rejected `.jpg` upload (gitignored, see T6). |

## 1. Status of the earlier findings

| ID | Finding | Status | Evidence / remaining gap |
|---|---|---|---|
| H1 | Formula injection in the export | **Fixed** | `SHEET:60-75` writes text as `StringCell`, `EMP:21` has the `NO_FORMULA` rule, and `test_export_never_writes_user_text_as_a_formula` covers it. |
| H2 | Parser chosen by client extension, 500 on a bad file | **Fixed, with a new 500 path** | Content sniffing is at `SHEET:295-316` and the catch at `SHEET:102-108`. Probe p06: a real OpenSpout `.xlsx` passes `mimes` through the page (guessed `xlsx`). **But** a non-UTF-8 byte in the employee-number cell crashes the page (see N2). |
| M1 | Client-writable ids | **Fixed** | `#[Locked]` is on `editingId` and `deletingId` (EMP:34,48) and on DEP `editingId`, with tests. Authorisation is still missing (known). |
| M2 | Sort allow-list | **Fixed** | `EMP:18,57-69,74-75`. The test is weak (see T1). |
| M3 | `?date=` crash or future date | **Fixed** | `normaliseDate()` runs in mount and in `updatedDate` (ATT:28-48), with a test. |
| M4 | Clock-in race | **Fixed** | `createOrFirst` at ATT:124. The same race still exists in import `commit()` (see N15). |
| M5 | Inactive or pre-join attendance | **Fixed, but over-corrected** | Clock-in and import now check join and end dates, but the `is_active` check wrongly rejects historical rows for people who have since left (see N1). |
| M6 | Indexes | **Fixed** | p13 `EXPLAIN`: `SEARCH attendances USING INDEX attendances_date_index`. The absent subquery uses the unique `(employee_id,date)` index, and employees use `employees_is_active_name_index`. `whereDate()` on `join_date`/`end_date` remains. It is non-sargable but **required**, because the `date` cast stores `Y-m-d 00:00:00` (p13 raw value). |
| M7 | Temp-file leak | **Fixed** | Files now go under `storage/app/tmp/<uuid>.xlsx`, are unlinked if writing fails, and are deleted after sending. Tests clean up after themselves. Remaining gap: nothing sweeps the directory if a download is aborted mid-send. |
| M8 | No transaction | **Fixed** | `DB::transaction` at SHEET:203. |
| L1 | "Late 0 min" | **Fixed** | `startOfMinute()` at `Attendance.php:652,659`, with a test. |
| L2 | Mutable/immutable mix | **Fixed** | Uses `Date::parse` with `Date::use(CarbonImmutable)`, and the docblocks are corrected. |
| L3 | `nextNumber()` | **Fixed on SQLite only** | Correct past 9999, and `EMP-12A` gives EMP-0013 (p13). Breaks on MySQL and Postgres (see N4). |
| L4 | Normalisation | **Fixed** | Upper/lower/trim, `+62` becomes `0`, empty phone becomes NULL, with tests. Rows saved before this commit with mixed-case emails can still slip past `unique` on SQLite (minor). |
| L5 | Empty page after delete | **Fixed** | Tested. |
| L6 | LIKE wildcards | **Fixed on SQLite only** | `escape '\'` is a syntax error on MySQL (see N4). |
| L7 | Export range and silent errors | **Mostly fixed** | `date_format`, `before_or_equal:today`, the 366-day cap, throttle and the flash callout are in place (p17 shows the callout). Gaps: a `to`-only request is accepted, and the redirect loses `?date` (see N8). |
| L8 | Upload / handle cleanup | **Partially fixed** | Uploads are deleted on confirm, cancel and modal close (p10: gone after confirm), and the `fopen` handling is fixed. **Rejected uploads** (validation failure) and abandoned tabs stay in `livewire-tmp` until Livewire's 24 h cleanup (p10: `rejected upload still on disk: true`). |
| L9 | phpstan errors, no CI gate | **Fixed** | 0 errors, and CI runs lint, types and tests. |
| L10 | Department delete race, empty state | **Fixed** | `QueryException` is caught, `#[Locked]` is added, and there is an empty state with a test. |
| L11 | UX polish | **Partially fixed** | Done: dashboard, loading opacity, mobile columns, empty states. Not done: the employee picker is still a native select, dates are not localised to `id`, and the import **preview `sample` is computed but never rendered** (ATT:192, see N7). |

## 2. New or missed findings

There are no new HIGH findings.

### MEDIUM

#### N1. `is_active` is mixed into "employed on date X", which breaks history for anyone who has left
- **Where:**
  - `Employee::employedOn()` (`app/Models/Employee.php:555-563`) and `isEmployedOn()` (`:566-571`) require `is_active = true` even for past dates.
  - `SHEET:148` also rejects every row for an inactive employee.
  - The seeder uses `isEmployedOn`, so leavers get **no** seeded history at all, which contradicts the "history is kept" story.
- **Evidence:**
  - **p01:** an employee resigned on 2026-11-06 (`is_active=false`, `end_date=2026-11-06`). Importing their fingerprint row for 2026-11-03 gives `Employee EMP-0001 is inactive.` This is the normal month-end payroll backfill after a resignation, and it is now impossible.
  - **p02:** two people were employed on 2026-11-03, one of whom left on 11-09, and neither has a row. The attendance stats for 2026-11-03 show `absent: 1`.
    - Historical reports change after someone resigns.
- **Fix:**
  - For date-based checks, use only `join_date <= d AND (end_date IS NULL OR end_date >= d)`.
  - Keep `is_active` for "can clock in today" only, or derive it from `end_date`.
  - When deactivating without an end date, require one (delete() already sets one).
  - In `analyze()`, drop the `! $employee->is_active` arm; the end-date arm already covers it.
  - Add tests for a leaver backfill and for a past-day absent count after a resignation.

#### N2. A non-UTF-8 byte in a CSV cell crashes the import page with a 500
- **Where:** `SHEET:145` interpolates the raw `$number` into the error message. `ATT:187-193` stores it in the `#[Locked] $preview`, and Livewire `json_encode`s the snapshot.
- **Evidence:**
  - A Windows-1252 (ANSI) CSV whose employee-number cell holds a non-breaking space (`EMP-0001\xA0`, which Excel produces when data is pasted from web or PDF) or an en-dash (`0x96`) throws **`JsonException: Malformed UTF-8 characters`** (Probe2, p07).
  - A plain ANSI CSV with accented names in another column works fine (p07 `ansi analyze`: 1 new, 0 errors). **So the binary check does not reject legitimate ANSI files**, contrary to the suspicion in the brief.
  - A UTF-8 NBSP is not crashing but is not trimmed either: `Employee EMP-0001  not found.`
- **Fix:**
  - In `readRows()`, when `! mb_check_encoding($start, 'UTF-8')`, read with `new CsvOptions(FIELD_DELIMITER: $d, ENCODING: 'Windows-1252')` (OpenSpout converts to UTF-8). Alternatively, apply `mb_convert_encoding($cell, 'UTF-8', 'Windows-1252')` per cell.
  - Normalise cells with `preg_replace('/^[\s\x{00A0}\x{FEFF}]+|[\s\x{00A0}\x{FEFF}]+$/u', '', ...)`.
  - As a last line of defence, use `mb_scrub()` on any file text placed into messages.

#### N3. The dashboard's "Not clocked in" count disagrees with the attendance page
- **Where:** `DASH:14-21` computes `absent = employed − rows->count()`. The row count includes people who are not `employedOn` today.
- **Evidence (p03):** A and B are employed, A clocks in, and HR then "removes" A, which deactivates A with end_date today. The dashboard shows `{employed:1, present:1, absent:0}`, while the attendance page shows `absent:1`. B is wrongly reported as present-or-accounted-for.
- **Fix:** reuse the attendance page query, `Employee::employedOn(today())->whereDoesntHave('attendances', fn ($q) => $q->where('date', $d))->count()`. Better still, move the stats to one shared method (a `DailyAttendanceStats` service) used by both pages. Add a dashboard test with a non-employed person who has a row.

#### N4. Raw SQL that only works on SQLite (MySQL is the Indonesian job-market default)
- **Search, `Employee.php:544`:** `"{$column} like ? escape '\\'"` compiles to `escape '\'` (p13). With MySQL's default `sql_mode`, the backslash escapes the closing quote, so the literal is unterminated and you get a syntax error. Every search breaks.
  - **Fix:** use a portable escape character: `$like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%'` with `like ? escape '!'`.
  - On Postgres, LIKE is case-sensitive, so use `lower(col) like lower(?)` or `ilike`.
- **`nextNumber()`, `Employee.php:578`:** `CAST(... AS INTEGER)` is not a valid MySQL cast type. The MySQL manual lists only `SIGNED [INTEGER]` / `UNSIGNED [INTEGER]`. So "Add employee" returns a 500 on MySQL.
  - On Postgres, `'12A'::integer` raises "invalid input syntax".
  - **Fix:** branch on `DB::getDriverName()` (`SIGNED` for MySQL), or do it in PHP: `->pluck('employee_number')->map(fn ($n) => (int) preg_replace('/\D.*/', '', substr($n, 4)))->max()`. A `REGEXP '^EMP-[0-9]+$'` filter also works.
  - Add a `mysql` job to CI (`services: mysql`) so this class of bug gets caught.

#### N5. `is_active` never follows a future `end_date`, and re-activation fails silently
- **Where:** `EMP:163-166` sets `is_active = false` only when the saved `end_date` is already in the past. Nothing re-checks it later.
- **Evidence (p11):**
  - With `end_date = 2026-11-12`, at 2026-11-20 the employee still has `is_active: true` and still appears in the "active" list.
  - `employedOn` already excludes them, so the dashboard shows "Employees on payroll" = 0 against headcount = 1, because headcount (DASH:28) and status (DASH:36) use `is_active` only.
  - Editing a leaver and switching "Active" back on saves with **no error**, and `is_active` stays `false` (p11).
- **Fix:**
  - Either derive "active" from dates (an `active()` scope = `employedOn(today())`, used everywhere), or add a daily scheduled command that deactivates people whose end date has passed.
  - In `save()`, when `is_active` is true and `end_date` is in the past, add a validation error ("Clear the last working day to re-activate").

### LOW

#### N6. `confirmImport` gives no useful error when the upload has vanished or changed
- **Where:** `ATT:197-215`.
- **Evidence (p05):** after the livewire-tmp file is gone (24 h cleanup, or a server restart on ephemeral disks), Save shows the **success** toast "0 rows saved." and `importResult {created:0, errors:1}`. The actual error ("could not be read") is never displayed.
- **Also:**
  - The re-analysis is never compared with the preview, so if the file or the DB changed, the user is not told that the numbers differ.
  - `file` is not locked (it can't be), so `$wire.upload('file', …)` after the preview swaps the file without a new preview. The server re-validates the content, so this only bypasses the preview step.
- **Fix:** store `hash_file('sha256', ...)` of the file in the locked preview. In confirm, abort with an error if `! $this->file?->exists()` or the hash differs. Show `$analysis['errors']` when nothing was saved, and use the `warning` toast variant when 0 rows were saved.

#### N7. The preview UI can mislead the user
- **Save button ignores "Keep existing":** `ATT:380-381` always shows `Save {new + replace} rows`.
  - p10: with 1 existing row and "Keep existing" ticked, the button reads "Save 1 rows" and then saves 0.
  - "1 rows" is also ungrammatical.
  - **Fix:** use `wire:model.live="skipExisting"`, a label of `$preview['new'] + ($skipExisting ? 0 : $preview['replace'])`, and `Str::plural`. Disable the button when the count is 0.
- **Sample rows are never shown:** `preview['sample']` is built (ATT:192) but never rendered.
  - p15: a US-locale CSV (`11/09/2026`, meaning 9 Nov) is silently parsed as **11 Sep 2026** by `d/m/Y`.
  - **Fix:** render the 5 sample rows and the min–max date range in the preview so a wrong date order is visible. Optionally flag a file whose dates fall outside the last ~2 months.

#### N8. Export validation gaps
- **Evidence (p04):** `?to=2026-11-01` with no `from` passes validation. `from` defaults to today, so the export runs inverted (11-10 → 11-01). The result is a 200 with an empty file named `attendance-2026-11-10-to-2026-11-01.xlsx`.
- **Also (p17):** the error redirect goes to `/attendance` without `?date=`, so the user loses the day they were viewing.
- **Fix:**
  - Use `'from' => ['required_with:to', ...]`, or apply the defaults first and then validate the resolved dates.
  - Redirect with `route('attendance.index', ['date' => $request->query('from')])`, or use `back()`.

#### N9. Rejected uploads are never deleted
- **Where:** `ATT:179-182`.
- **Evidence:** p10 shows `rejected upload still on disk: true`. The personal-data rationale from L8 applies to every upload, not only valid ones.
- **Fix:** wrap the validate call, `try { $this->validate(...) } catch (ValidationException $e) { $this->file?->delete(); $this->reset('file'); throw $e; }`.

#### N10. Common fingerprint export formats are not supported
- **Where:** `SHEET:313-314` detects only `;` and `,` as delimiters, even though `mimes` accepts `txt`.
- **Evidence (p07):**
  - A tab-separated `.txt` gives "Missing column(s): employee_number, date, clock_in".
  - Excel's "Unicode Text" (UTF-16LE with BOM) gives "could not be read".
- **Fix:**
  - Add `\t` to the delimiter detection (count `\t`, `;` and `,` and take the maximum).
  - Detect the BOMs `FF FE` / `FE FF` and transcode (`mb_convert_encoding($data, 'UTF-8', 'UTF-16LE')`) to a temp file before the NUL check.

#### N11. Import edge cases
- **Future clock-in accepted (p15):** on 2026-11-10 at 12:00, a row for today with clock-in 23:00 is accepted, so a future clock-in is saved.
  - **Fix:** if `$date->isToday()`, reject times after `now()`.
- **Template can fail its own import (p16):** the template's first sample row uses the previous weekday. If the first active employee joined today, importing the template fails with "Date is before … join date".
  - **Fix:** choose the sample from `employedOn(today()->subWeekday())`.

#### N12. Employee date rules
- **No future join date (p12):** `join_date` must be `before_or_equal:today` (EMP:147), so HR cannot add a new hire before their first day. `employedOn` was explicitly written to support future joiners.
  - **Fix:** allow a future join date (maybe up to 6 months ahead).
- **End date can cut off existing history (p18):** an `end_date` earlier than existing attendance is accepted (end 2026-11-01 while a row exists for 11-09). Those rows then count as "present" for someone who wasn't employed.
  - **Fix:** add an `after_or_equal` rule against `max(attendances.date)`, or show a warning.

#### N13. A race between delete and clock-in can silently erase history
- **Where:** the attendance FK uses `cascadeOnDelete()` (`2026_11_10_084858_create_attendances_table.php:13`), and EMP:199-215 counts rows, then deletes.
- **Impact:** a clock-in that lands between the count and the delete is deleted along with the employee, with no error.
- **Fix:** switch the FK to `restrictOnDelete()` in a migration, then catch `QueryException` and deactivate instead.

#### N14. The dashboard's "most late" list
- **Where:** `DASH:52-63`.
- **Issues:**
  - The range `subDays(30)..today` is **31 days**, but the label says 30.
  - It ranks by count only (ties are broken by insertion order: p14 shows five employees at 25×, picked by id), not by minutes.
  - It includes people who have been deactivated.
  - It loads every row of the window into PHP. Measured at 40 × 25 rows: 8 queries and ~93 KB, which is fine now. At 300 employees it would be ~6–7k models per dashboard load.
- **Fix:**
  - Use `subDays(29)`.
  - Do it in SQL: `whereRaw("time(clock_in) > ?", [deadline])->groupBy('employee_id')->selectRaw('count(*) times, ...')`, or store a `late_minutes` column when the row is written.
  - Order by `times desc, minutes desc`.
  - Filter to `employedOn`.

#### N15. Import `commit()` race
- **Where:** `SHEET:212` uses `updateOrCreate`, which does a select and then an insert.
- **Impact:** a clock-in between the two raises `UniqueConstraintViolationException` and rolls back the whole import with a 500. The `skipExisting` decision also comes from the earlier analysis, so a row created in the meantime is overwritten even when "Keep existing" is ticked.
- **Fix:**
  - With `skipExisting`, use `Attendance::insertOrIgnore` (or `createOrFirst`).
  - Otherwise use `Attendance::upsert($rows, ['employee_id', 'date'], ['clock_in', 'clock_out', 'updated_at'])`. Note that `upsert` bypasses the `date` mutator, so pass `Y-m-d` strings.

#### N16. Accessibility and small UX items
- **Visual-only loading states:** `wire:loading.class="opacity-50"` (ATT:258,289, EMP:266) only changes opacity. Add `wire:loading.attr="aria-busy"`.
- **Stale result callout:** after "Choose another file", the previous `importResult` callout stays visible. Also reset `importResult` in `cancelImport`.
- **Callout disappears quickly:** the export-error callout is session flash only, so it vanishes on the first Livewire interaction. That's acceptable, but a toast would be more consistent.
- **Checked and OK:** the icon buttons have `aria-label`, and status is shown as text, not colour alone.

### Checked and found OK (suspicions from the brief that did not reproduce)
- **The `replaces` detection does not over-count.** The `whereIn × whereIn` query over-fetches rows, but `has($id|date)` filters to exact pairs. p08: crossed pairs give 2 new and 0 replaced.
- **`wire:close="cancelImport"` is safe after a successful import.** The file is already deleted and `null`. Closing deletes the pending upload (p10: the file is gone after confirm). The close event also fires harmlessly when `openImport` resets.
- **`skipExisting` is honoured by `commit`.** p10 result: `skipped: 1`. Only the button label is wrong (N7).
- **No stale computed values after clock-in.** p09: stats go from 0 present to 1 present, 1 late and 1 working within the same component.
- **No N+1 queries.** Dashboard: 8 queries, attendance: 5, employees: 4, with 1,000 attendance rows (p14). The `isLate()` loops run in memory only.
- **`whereDate` on `join_date`/`end_date` is correct.** Its use is required because the `date` cast stores `Y-m-d 00:00:00` (a plain `where('join_date', '<=', 'Y-m-d')` would be wrong on SQLite).
- **The binary-file check accepts ANSI CSVs.** It rejects only control characters or NUL bytes in non-UTF-8 input, so Windows-1252 text passes (p07).
- **Midnight and timezone.** `today()` and `now()` use the app timezone. A page left open overnight just shows yesterday read-only. The clock-in panel is hidden, and the server methods always use `today()`.

## 3. Test quality

| # | Issue | Fix |
|---|---|---|
| T1 | `test_junk_sort_values_are_ignored` passes partly for the wrong reason. It asserts `sortBy` *stays* `'phone'`. On SQLite, an unknown `sortBy` never crashed even before the fix; only the direction did. It never checks that the list falls back to `employee_number` order. | Create employees whose name order differs from number order, then `assertSeeInOrder([...numbers])`. |
| T2 | `test_upload_preview_then_confirm_through_the_page` doesn't assert that the upload was deleted. Nothing tests `cancelImport` or `wire:close`, `skipExisting` through the page, a vanished file, or the Save count. | Add `assertFalse(file_exists($path))` and tests for N6, N7 and N9. |
| T3 | The dashboard test covers only the happy path. No test covers a present-but-not-employed person (N3), past-day absent counts after a resignation (N1), or a leaver backfill (N1). | Add regression tests along with the fixes. |
| T4 | Latent time bomb: `AttendanceImportExportTest` pins the clock to 2026-11-10, but `EmployeeFactory` uses faker's `dateTimeBetween('-8 years', '-1 month')`. That uses the **real** clock, not Carbon's test-now. Employees created without an explicit `join_date` (e.g. through `Attendance::factory()`) can end up joining *after* the pinned date once the real date is well past 2026. It is harmless today because those tests don't validate employment. | Compute factory dates from `now()`, e.g. `now()->subDays(fake()->numberBetween(30, 2900))`. |
| T5 | `test_export_rejects_bad_or_huge_ranges` misses the `to`-only case (N8). | Add `['to' => '2026-11-01']`. |
| T6 | `test_upload_rejects_other_file_types` leaves the fake `.jpg` in `storage/framework/testing/.../livewire-tmp` (gitignored). This is the same root cause as N9. | Fixed by N9, or call `Storage::disk('tmp-for-tests')->deleteDirectory('livewire-tmp')` in tearDown. |
| T7 | No flaky tests found. Three identical runs. The time-sensitive tests use `travelTo`. `random_bytes` in the corrupt-file test is made deterministic by the appended `\x00`. | — |

## Probe files
`C:/Users/LEGION/AppData/Local/hermes/cache/scratch/Review2ProbeTest.php` (p01–p18) and `Review2Probe2Test.php` (NBSP). To run them, from the project root: `php vendor/bin/phpunit -c phpunit.xml <file>`. Each probe prints its finding as a `[PROBE]` line.
