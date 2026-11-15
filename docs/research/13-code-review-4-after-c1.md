# Code review 4: after Batch C1 (Nov 2026)

Three checks of b4fa7f8..0c2b047: A = code bug hunt, B = end-to-end and data integrity (PostgreSQL), C = live browser click-through on Herd (admin + viewer).

## C. Browser click-through (parent)
- **High:** after switching a new employee to Contract (PKWT), typing the contract end date also fills the hidden probation field (the input is morphed and keeps its old wire:model binding). Save is then refused with an error on a field that is not shown, so HR is stuck.
- **Medium:** errors arrive in two rounds: field validation first, then the UU 27/2026 contract rules.
- **Low:** dashboard card dates wrap on narrow screens.
- OK: Needs attention card, badges, missing-data filter, full-NIK search, add/edit with decrypted values, viewer page source has no NIK, bank number or salary.

---

# Mini HRIS: code bug hunt b4fa7f8..HEAD (0c2b047), Batch C1 focus

Reviewer A (code). No project files changed. Probes: `rev4a/ProbeC1Test.php`, `rev4a/ProbeC1bTest.php`
(run with `phpunit -c phpunit.xml <file>`, on SQLite in memory and on PostgreSQL `mini_hris_test`).

## Checks run
| Check | Result |
|---|---|
| `artisan test` SQLite, 3 runs | 242 tests: 240 passed, 2 skipped (Fortify registration), every run. Run 2 hit a scratch SQLite file because of the env leak (see Process note); run 3 was clean, in memory |
| `artisan test` PostgreSQL (`DB_CONNECTION=pgsql DB_DATABASE=mini_hris_test`) | 240 passed, 2 skipped |
| phpstan | 0 errors |
| pint --test | passed |
| migrate, then rollback --step=1, migrate, rollback --step=2, migrate (scratch SQLite file, one employee row) | all OK. The indexes `employees_nik_hash_unique` and `employees_contract_end_date_index` are dropped and created again cleanly, and the row survives |

## High
None found.

## Medium

### M1. The 3-month probation cap is too loose at month ends (Carbon month overflow)
- Evidence: `app/Support/EmploymentRules.php:425` uses `$join->addMonths(3)`, and Carbon's `addMonths` overflows into the next month by default. Probe results:
  - join 2026-11-30, probation ends 2027-03-02: **no error** (3 months + 2 days)
  - join 2026-08-31, probation ends 2026-12-01: **no error**
  - join 2026-11-10, probation ends 2027-02-10: no error; 2027-02-11: error
- Impact: HR can save a probation longer than UU 27/2026 Pasal 92 allows. The counting also differs from PKWT (`addYears(4)->subDay()`) and from the factory (`addMonths(3)->subDay()`). "3 months" means 3 months + 1 day for typical joins, and up to 3 extra days at month ends.
- Fix: `$join->addMonthsNoOverflow(self::PROBATION_MAX_MONTHS)->subDay()`, so the last day is the day before the 3-month anniversary, as for PKWT. Add tests for joins on 30 Nov and 31 Aug.

### M2. The NIK is not checked against the birth date when gender is empty
- Evidence: `⚡index.blade.php:319`: `if ($birth && $this->gender && ! nikMatches(...))`. In the probe, a woman's NIK (born 05-03-1995) saved with birth date 1980-01-01 and no gender gives no error.
- Impact: payroll gets a birth date that contradicts the NIK. Gender is optional while the birth date is filled in, so this is easy to hit.
- Fix: when gender is blank, accept the NIK if it matches as either M or F. Better: derive gender from the NIK (day > 40 = F), then fill it in or check it.

### M3. The NIK blind index depends on APP_KEY, so a key rotation silently breaks NIK search and the duplicate check
- Evidence: `IndonesianId.php:385`: `hash_hmac('sha256', $nik, config('app.key'))`. Probe: after rotating the key with `app.previous_keys = [old]`, decryption still works (reads back `3174014503950009`), but `search(..., byNik: true)` returns `[]`. `validNik()` would miss the old rows in the same way, so duplicate NIKs become possible.
- Impact: Laravel's documented key rotation (APP_PREVIOUS_KEYS) keeps encrypted data readable, so nothing warns that the index is now stale.
- Fix: use a dedicated key (`config('hris.nik_hash_key')` from `NIK_HASH_KEY`, falling back to app.key), and/or add an `hris:rehash-nik` command that decrypts and rehashes every row. Document it in the README next to APP_KEY.

## Low

### L1. A duplicate-NIK race gives a 500 instead of a form error
- Evidence: `validNik()` checks `exists()`, then `updateOrCreate` (line 263) inserts. The probe writes a matching hash between validation and insert and gets `UniqueConstraintViolationException ... employees_nik_hash_unique` on both SQLite and PostgreSQL, uncaught.
- Impact: two HR users would have to save the same NIK at the same moment, so it's unlikely, but the result is an error page. email, employee_number and machine_pin have the same gap from before C1; C1 adds another unique column.
- Fix: catch `UniqueConstraintViolationException` around `updateOrCreate` and throw `ValidationException::withMessages(['nik' => 'Another employee already has this NIK.'])` (map by constraint name).

### L2. An invalid birth date also produces a misleading NIK error
- Evidence: birth date `1995-02-31` with a valid NIK gives two errors: "birth date must be a valid date" and "Digits 7-12 of the NIK don't match". The cause is `CarbonImmutable::parse`, which rolls 31 Feb over to 3 Mar (`⚡index.blade.php:318`).
- Fix: cross-check only when the birth date is a real date (`checkdate`, or a strict `createFromFormat('!Y-m-d')` plus a round-trip check).

### L3. A last working day after the PKWT end date is accepted without a warning
- Evidence: a contract ending 2027-11-01 with last working day 2028-06-01 saves with no error. `EmploymentRules::check` never looks at `end_date`.
- Impact: in Indonesian law, a PKWT worker who keeps working past the contract term is generally treated as PKWTT, and HR gets no hint.
- Fix: for `contract`, require `end_date <= contract_end_date`, or show a warning to extend the contract or switch to PKWTT.

### L4. Contract employees from before C1 can't be edited until someone makes up an end date
- Evidence: a legacy row (`contract`, join 2025-01-06, `contract_end_date` null) with only the phone edited fails with `{"contract_end_date":["A contract (PKWT) needs an end date."]}`. Former employees are blocked the same way.
- Impact: any real data from before C1 (e.g. in the user's PostgreSQL DB) blocks small edits. The rule itself is correct.
- Fix: accept it and say so in the release notes, or flag "contract without end date" on the dashboard or the missing-data filter. Possibly skip the rule for former employees.

### L5. `incomplete()` doesn't limit itself to current employees, although its docblock says it does
- Evidence: `Employee.php:209-223` has no `current()`. Probe with one former and one current incomplete employee: `incomplete()` = 2, `current()->incomplete()` = 1. The list with "Show former" + "Only missing payroll data" shows 2, but the Incomplete badge (blade line 486) appears only on the current one, so the former row shows no reason.
- Fix: put `->current()` inside the scope, or fix the docblock, and keep the list, the badge and the dashboard on the same rule.

### L6. An empty string in an encrypted field counts as filled for `incomplete()`
- Evidence: `$e->update(['nik' => ''])` stores the ciphertext of `''` and sets `nik_hash` to null. `incomplete()` uses `whereNull` and misses the row, while `missingData()` uses `blank()` and flags it. The form turns `''` into null, so only factories, tinker or a future import can do this.
- Fix: in the `saving` hook (or a mutator), turn `''` into null for the 5 encrypted fields.

### L7. Query-builder updates skip encryption and the hash
- Evidence: `Employee::whereKey($id)->update(['nik' => '3174014503950003'])` stores the **plaintext** NIK and sets `nik_hash` to null.
- Impact: this is normal Laravel behaviour, but a future bulk import or fix-up script could write plaintext personal data.
- Fix: add a comment or rule ("always save through the model"), and a test for the future employee import.

### L8. Personal data that isn't encrypted stays in toArray/JSON
- Evidence: `toArray()` still includes `gender`, `birth_date`, `bank_name` and `bank_account_name`. Nothing exposes it today: there is no JSON API, Livewire stores models as ids only, and the export has no employee personal data. But the `$hidden` comment says personal data is "never included".
- Fix: add `birth_date` and `bank_account_name` to `$hidden` before any API or export is added, or reword the comment.

### L9. The plaintext NIK and bank number stay in HR's Livewire snapshot after Cancel
- Evidence: after `edit()`, the snapshot JSON contains the plaintext NIK. Cancel (`flux:modal.close`) doesn't call `resetForm()`, so the values ride along on every later request from that tab.
- Impact: HR only, and unavoidable while the form is open, but they stay longer than needed.
- Fix: reset the form when the modal closes (`wire:close` on the modal calling a public reset method, or `x-on:close`).

### L10. The dashboard lists cut off at 8 without saying so
- Evidence: `⚡dashboard.blade.php` `attention()` uses `->limit(8)` for contracts and for probation, with no "+N more" and no matching list filter.
- Impact: when more than 8 contracts are ending, HR doesn't see the rest.
- Fix: show the total and link to a list filter (e.g. `?status=contract&ending=30`).

### Info
- An internship or contract can't end on its join day ("must be after the join date"), so a one-day contract is impossible. Probably intended.
- `nikLooksValid` accepts impossible days such as 31 Feb (`3174013102000001` passes). The check is deliberately lenient, and the birth-date cross-check catches this once a birth date is entered.
- `AttendanceSpreadsheet.php:40` maps an import header "nik" to employee_number (NIK = Nomor Induk Karyawan). Now that NIK means the KTP number in the app, a file with a KTP-NIK column would be matched as employee numbers. Consider removing the alias or documenting it.
- The `contractEndingWithin`, `current` and `former` scopes use `whereDate`, which becomes `"col"::date` on PostgreSQL, so the new `contract_end_date` index can't be used. A plain `where()` works on date columns. Not a problem at this size.

## Checked and OK
- **Viewer:** `edit`, `save`, `create`, `confirmDelete` and `delete` all return 403, and the snapshot has no NIK. `updatedEmploymentStatus` can't be called directly (Livewire throws `DirectlyCallingLifecycleHooksNotAllowedException`). A full-NIK search finds 0 for a viewer and 1 for HR, also with spaces ("3174 0145 0395 0001"). `?incomplete=1` is ignored for viewers. The "Needs attention" card is hidden. The list HTML contains no NIK or bank number.
- **Hidden fields and errors:** `$hidden` strips nik, nik_hash, npwp, both BPJS numbers and bank_account_number. Validation messages never echo the values. SQL in exceptions and logs contains only the ciphertext and the hash.
- **Encryption and the hash:** saving the same NIK again is not dirty, so the hash stays the same. Changing the NIK changes the hash, and clearing it sets the hash to null. Ciphertext is 228 characters, stored in `text` columns, which is fine on SQLite, PostgreSQL and MySQL.
- **NIK digits:** Feb 29 man (`290200`), woman born on the 31st (`71`), and day 40 and province 99 rejected all behave correctly. Normalisation strips spaces, dots and dashes and keeps letters: the old NPWP `12.345.678.9-012.345` becomes 15 digits and is accepted, and `123/456-789` is rejected.
- **PKWT limits:** for a 2026-11-10 join, an end date of 2030-11-09 is OK and 2030-11-10 is rejected. A join on 2026-10-27 has no cap; a join on 2026-10-28 is capped. A 2028-02-29 join can end 2032-02-28, and 2032-02-29 is rejected. Probation is rejected for PKWT and interns, and a permanent employee with a contract end date is rejected. Switching to permanent clears `contract_end_date`. An invalid join date (2026-02-30) stops at validation, before EmploymentRules runs, with no exception.
- **Scopes:** `contractEndingWithin(30)` gives the same result on SQLite and PostgreSQL. It includes today and +30 days and excludes +31 days and anyone with a last working day. The incomplete filter plus sort works on PostgreSQL. The dashboard needs 11 queries.
- **Migration:** up and down are correct, and rollback plus re-migrate works with data present.
- **277f643 and d813675** (PostgreSQL switch, clock-out replacement, plurals, department-delete message, absolute settings redirect, seeder guard and transaction, export messages): no issues found, and the suite passes on both databases.

## Process note
In one terminal call I used `export DB_CONNECTION=sqlite DB_DATABASE=.../rev4a/mig.sqlite`, and the export persisted in the shared shell. One `artisan test` run (run 2) used that scratch file, and so, per the parent, did Herd for a few minutes. I unset the variables (`env | grep -c ^DB_` = 0) and reran the suite cleanly (run 3). No finding depends on mig.sqlite.


---

# Mini HRIS: end-to-end and data-integrity check (HEAD 0c2b047)

Reviewer B, Sun 15 Nov 2026. Data: PostgreSQL `mini_hris_review`, seeded twice and then probed.

Probes (scratch only):
- `inv.sql`: SQL invariants.
- `nik.php`: tinker script that decrypts every NIK.
- `RoutesProbeTest.php`: 38 paths x 5 roles, on the real clock.
- `FlowsProbeTest.php`: Livewire flows inside DatabaseTransactions. Badge edges use the pinned clock, Tue 10 Nov 2026.

Raw output is in `routes_out.txt`, `flows_*.txt` and the rendered pages in `html/`.

---

## High

### H1. Seeded employees have no `nik_hash`, so NIK search and the duplicate-NIK check don't work on the demo data
- **Evidence**
  - `select count(nik), count(nik_hash) from employees` on the review DB gives **38 NIKs, 0 hashes**. The real app DB `mini_hris` gives the same 38 / 0 (read-only SELECT).
  - Probe on the real clock, logged in as hr: searching EMP-0001's full NIK finds **0** employees.
  - Giving EMP-0002 the NIK of EMP-0001 in the form saves with **no error**. Two employees then share one NIK.
  - A NIK entered through the form works: the hash is set, search finds it, and changing or clearing the NIK keeps the hash in step. So only seeded rows, or rows written without model events, are affected.
- **Cause**
  - `database/seeders/DatabaseSeeder.php:11` uses `WithoutModelEvents`. The `saving` hook that fills `nik_hash` (`app/Models/Employee.php`, `booted()`) therefore never runs.
  - Editing a seeded employee doesn't repair it either (from reading the code). The encrypted cast compares decrypted values, so an unchanged NIK isn't dirty and the hook skips it.
- **Impact**
  - In the demo, "search by full NIK", one of the C1 headline features, finds nobody.
  - HR can give a second employee someone else's NIK. The unique index doesn't help, because `nik_hash` is NULL.
  - Any future bulk path has the same hole: import, `DB::table` insert, `saveQuietly`.
- **Fix**
  - Set the hash where the NIK is set: an `Attribute` mutator on `nik` that also writes `nik_hash`. That works with or without events. At minimum, drop `WithoutModelEvents` from DatabaseSeeder.
  - Backfill the existing rows once (migration or `hris:` command).
  - Add a test that runs `DatabaseSeeder`, asserts `count(nik) = count(nik_hash)`, and checks that a seeded NIK is found by search.

## Medium

### M1. `/employees?department=abc` returns 500 on PostgreSQL
- **Evidence:** `routes_out.txt` shows **500** for viewer, hr and admin, with `SQLSTATE[22P02] invalid input syntax for type bigint: "abc"`. Every other path returns 200, 302 or 404 for every role.
- **Cause:** `resources/views/pages/employees/⚡index.blade.php:118` passes the raw `#[Url]` string to `where('department_id', ...)`. SQLite compares loosely; PostgreSQL throws. The same value can also be sent through the Livewire select, which gives a 500 on the update request.
- **Impact:** an edited or mangled shared link shows an error page instead of the list. The default test run uses SQLite, so the suite doesn't catch it.
- **Fix:** in `mount()` and `updatedDepartment()`, keep the value only if it passes `ctype_digit` and the department exists; otherwise set it to `''`. Add a PostgreSQL test.

### M2. The seeder's demo cases keep a salary band from a different status
- **Evidence:** EMP-0005 (PKWT) earns Rp 3,700,000, EMP-0038 (PKWT) Rp 3,800,000, and EMP-0017 (intern) Rp 9,600,000.
- **Cause:** `EmployeeSeeder.php:31-36` overrides `employment_status`, but `EmployeeFactory::definition()` has already chosen the salary from the random status. Salary isn't a closure, unlike `probation_end_date` and `contract_end_date`.
- **Impact**
  - The highlighted "Contract ends" row shows a PKWT worker paid below the Jakarta UMP (Rp 5,396,761 in 2025).
  - An intern earns more than many permanent staff.
  - The payroll step will compute PPh 21 and BPJS on these numbers.
- **Fix:** make `base_salary` a closure on the final status in the factory, the same way the date fields work.

## Low

### L1. "Only missing payroll data" with "Show former employees" lists former staff without saying why
- With `showFormer` on, the `incomplete()` scope also returns former employees (`⚡index.blade.php:116-117`). The Incomplete badge is only drawn for current ones (`:486`).
- The scope's docblock says "Current employees", but the scope doesn't filter on that.
- Today both counts are 2, but only because no former seeded employee has missing data.
- **Fix:** apply `current()` inside the scope, or show the badge for former employees too.

### L2. The delete/deactivate dialog doesn't pluralise
- `⚡index.blade.php:608` reads "This employee has {n} attendance records and {m} scans", which gives "1 attendance records and 1 scans".
- **Fix:** use `Str::plural()` on both nouns.

### L3. "Needs attention" wording on the dashboard
- "Contracts ending (30 days)" also lists internships, and contracts that have already ended ("Vanesa Novitasari ended 12 Nov"). Suggested label: "Contracts and internships ending". Suggested text for ended ones: "ended 12 Nov (3 days ago)".
- The probation column shows only "23 Nov", while contracts show "27 Nov (12 days)". Use the same format in both.
- Both lists stop at 8 (`limit(8)`) with no "and N more" line, so a 9th contract silently disappears.
- The rows don't link to the employee.

### L4. Switching the status in the form throws away the original date
- Probe: edit an employee whose probation ends 2026-11-23, switch the status to Contract and back to Permanent. The probation field is now empty, and the date is lost unless the user cancels.
- **Fix:** remember the loaded value and restore it when the status is switched back.

### L5. Internship length has no upper limit
- Probe: an intern whose end date is 5 years ahead saves with no error.
- PKWT has a 4-year cap and PKWTT probation a 3-month cap, but internships have none. Pemagangan under Permenaker 6/2020 is at most 1 year.
- **Fix:** add the limit to `EmploymentRules`, if research doc 06 agrees.

### L6. Seed data doesn't look realistic in places
- EMP-0028/0031 are described as "two new hires" in the docblock, but joined in Oct 2020 and Feb 2021. On the dashboard this reads as staff with 5 years' service and no NIK.
- `left()` creates 3-year internships (EMP-0034 lasted 1,090 days).
- Interns are 30–41 years old, because every birth date comes from the same 21–55 age range.
- Every non-BCA account has 13 digits, but BRI accounts have 15 and BNI/BSI have 10 (cosmetic).

### L7. A PKWT that starts next week can show on the dashboard as "ending"
- Probe: a contract running 17 Nov – 30 Nov shows "Starts 17 Nov" on the list, but "30 Nov (20 days)" on the dashboard.
- **Fix (optional, edge case):** exclude `startsLater()` hires, as the probation query already does.

---

## Checked and OK

**Seeding**
- `migrate:fresh --seed` ran twice on PostgreSQL with no errors and the same counts: 2 users, 6 departments, 40 employees.
- Attendance (520 vs 521) and punches (1164 vs 1188) differ between runs because absences and double taps are random.
- `db:seed` on an already-seeded DB prints the friendly warning, exits 0 and changes nothing.

**SQL invariants, 0 violations each**
- clock_out is after clock_in.
- Attendance and punches fall within join..end.
- No weekend attendance, and no punch without an attendance record.
- Employee number, machine PIN and email are unique.
- All roles are valid.
- nik_hash is unique (but empty, see H1).
- PKWT: always a contract end date, never probation.
- PKWTT: never a contract end date; probation within 3 months of joining.
- Interns: never probation.
- The contract end date is after the join date.
- The last working day is on or after the join date and not after the contract end date.

**NIK, checked with tinker on all 38 rows**
- Every NIK decrypts, has 16 digits, passes `nikLooksValid`, matches the birth date and gender, and is unique.
- BPJS Kesehatan numbers have 13 digits and KPJ numbers 11.
- `toArray()` hides all the sensitive fields.

**Encryption at rest**
- The raw nik, npwp, bpjs_* and bank_account_number columns all hold `eyJpdi...` ciphertext.

**Demo cases against the real today (15 Nov)**
- EMP-0005: contract ends in 12 days.
- EMP-0017: internship ends in 25 days.
- EMP-0038: contract ended 3 days ago; still employed.
- EMP-0012: probation ends in 8 days.
- EMP-0028/0031: identity, BPJS and bank data missing.
- The list badges and the dashboard both show exactly these.

**Routes x roles**
- Guests go to /login; unverified users go to /email/verify.
- Viewer, hr and admin get 200 on every page and export.
- settings/security goes to the password confirm page; /register is 404.
- No 500 except M1.

**No data leaks in the HTML**
- Viewer, guest and unverified pages contain no NIK, NPWP, BPJS or bank number, no "Rp ", no "Base salary" and no "Needs attention".
- The viewer's Livewire snapshot has empty form fields.
- For all roles: no raw `{{`, `@can`, "Whoops", "Exception" or "1 days", and no duplicate element ids. The only hits were on the M1 error page.

**Livewire flows as hr**
- Adding a PKWT, a PKWTT and an intern with full data works: the hash is set and the stored values are ciphertext.
- Errors appear where expected: PKWT over 4 years, PKWT without an end date, probation of 3 months + 1 day, NIK not matching the birth date, account number without a bank.
- A NIK typed with spaces is accepted.
- Changing a NIK updates the hash: the old NIK finds 0, the new one finds 1.
- Clearing a NIK nulls both columns, and the row then shows "Missing: NIK".
- Switching the status clears the date that no longer applies.
- Full-NIK search finds 1 as hr (also with spaces) and 0 as viewer.
- Viewer `create` returns 403. A viewer's `?incomplete=1` is ignored.

**Badge edge dates, clock pinned to 10 Nov**
- Ends in 1 day: "11 Nov (1 day)", singular correct.
- Ends in 30 days: shown. Ends in 31 days: not shown.
- Ends today: "ends today". Ended yesterday: "ended 09 Nov".
- Probation ends today: badge, and on the dashboard.
- Probation ends in 14 days: on the dashboard. In 15 days: badge only.
- Hire starting next week, with probation: "Starts 17 Nov" only.
- Last working day set while on a contract: "Leaving 15 Nov", not on the dashboard.

**Dashboard vs list**
- "Missing payroll data 2" matches `?incomplete=1` (2 employees).
- Headcount 37 matches "37 current employees found".
- The viewer's dashboard has no "Needs attention" card.

## Housekeeping
- No project files were changed; `git status --short` is empty. The M1 500s were written to `storage/logs/laravel.log`, which is gitignored.
- **`mini_hris_review` is NOT dropped.** The `drop database` command was blocked at the approval prompt and was not retried.
  - It contains the review users `hr@review.test` and `unverified@review.test`.
  - To drop it: `"/c/Program Files/PostgreSQL/18/bin/psql.exe" -U postgres -h 127.0.0.1 -c "drop database mini_hris_review with (force)"`
- `mini_hris` and `mini_hris_test` were not modified. `mini_hris` got one read-only count query.
