# Mini HRIS code review (commit fa4c826)

Scope: app/, routes/, migrations, `resources/views/pages/{employees,departments,attendance}`, tests.
Already-known issues from the brief are **not** repeated here.

**How the findings were checked:** every finding was confirmed by reading the code, and most were also reproduced with throw-away PHPUnit probes. The probes live in the scratch dir (`ReviewProbeTest.php`, `ReviewProbe2Test.php`, `ReviewProbe3Test.php`) and were run with `vendor/bin/phpunit <file>` against the in-memory test DB. No project files were changed.

**Baseline:**
- `artisan test`: 65 tests pass (186 assertions).
- `pint --test`: passes.
- **`phpstan` (level 7): 5 errors** (see L9).

Abbreviations: `EMP` = `resources/views/pages/employees/⚡index.blade.php`, `ATT` = `resources/views/pages/attendance/⚡index.blade.php`, `DEP` = `resources/views/pages/departments/⚡index.blade.php`, `SHEET` = `app/Services/AttendanceSpreadsheet.php`.

---

## HIGH

### H1. Formula (CSV/Excel) injection in the attendance export
- **Where:** `SHEET:63-77` uses `Row::fromValues([... $a->employee->name, $a->employee->department->name ...])`. In OpenSpout, `Cell::fromValue()` turns any string that starts with `=` into a `FormulaCell` (`vendor/openspout/openspout/src/Common/Entity/Cell.php:68-69`).
- **Verified:** I created an employee named `=HYPERLINK("http://evil.test","click")` and exported. `xl/worksheets/sheet1.xml` then contains `<f>HYPERLINK(...)</f>`, which is a live formula when HR opens the file. Anyone who can edit an employee or department name can plant a link or a DDE-style payload in files HR downloads.
- **Fix:**
  - Build the cells yourself: `new Row([Cell\StringCell::fromValue(...)])`, or `new StringCell($v, null)` for the text columns.
  - Or sanitise: `fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v`.
  - Also reject a leading `=+-@` in the `name`, `position` and department `name` validation rules (`EMP:107,111`, `DEP:44`).
  - Add a test that exports a name starting with `=` and asserts the sheet XML has no `<f>`.

### H2. Uploads choose the parser from the client's file extension, so a bad file causes an uncaught 500
- **Where:** `ATT:44-47` passes `$this->file->getClientOriginalExtension()` (a value the client controls) to `SHEET:184-193`. The `mimes:xlsx,csv,txt` rule checks the *guessed* type, not the file name.
- **Verified:**
  - A CSV body uploaded as `att.xlsx` passes validation, then `XlsxReader::open()` throws `OpenSpout\Common\Exception\IOException: ... Not a zip archive`. That is an unhandled 500, and with `APP_DEBUG=true` it shows the absolute `storage/.../livewire-tmp/...` path.
  - An `.xlsx` uploaded as `.csv` gets read as CSV garbage and reported as "Missing column(s)", which is confusing.
  - A corrupt or password-protected xlsx fails the same way.
- **Fix:** use `$this->file->guessExtension()` (content-based) instead of the client extension. Wrap `$sheet->import()` in `try { ... } catch (\OpenSpout\Common\Exception\IOException|\OpenSpout\Reader\Exception\ReaderException $e) { $this->addError('file', 'The file could not be read. Save it again as .xlsx or .csv.'); return; }`. Add tests for both mismatches and for a corrupt file.

---

## MEDIUM

### M1. Livewire ID properties are client-writable, so a "create" can overwrite any record
- **Where:** `EMP:24` (`$editingId`), `EMP:37` (`$deletingId`), `DEP:11` (`$editingId`). They are used at `EMP:106,108,121,136` and `DEP:43,47`.
- **Verified:** I opened the form with `create()`, set `editingId` to another employee's id from the client, then called `save()`. The victim's row was overwritten (`EMP-0001 "Victim"` became `EMP-0600 "Overwritten", base_salary 1`). The `Rule::unique()->ignore()` checks also follow the tampered id.
  - (Setting a non-existent id such as 999 is harmless: `id` isn't fillable, so a normal new row is created.)
- **Why it matters:** this is harmless today only because every user can edit everything. Once roles or audit logging are added (planned), it becomes an authorisation bypass and corrupts audit trails.
- **Fix:** add `#[Locked]` to `editingId` and `deletingId` (`use Livewire\Attributes\Locked;`). When roles arrive, also call `$this->authorize('update', $employee)` inside `save()`, `edit()` and `delete()`, not only in the UI.

### M2. `sortBy` / `sortDirection` are not allow-listed
- **Where:** `EMP:20-21`, `EMP:46-54`, `EMP:64` (`->orderBy($this->sortBy, $this->sortDirection)`).
- **Verified:**
  - **SQL injection is not possible.** Laravel quotes identifiers: the payload `name" desc, (select 1) --` compiles to `order by "name"" desc, (select 1) --" asc`.
  - **But:**
    - (a) Setting `sortDirection = 'asc, id'` throws `InvalidArgumentException: Order direction must be ... "asc" or "desc"`, an unhandled 500.
    - (b) An unknown `sortBy` such as `nope` "works" only because SQLite treats an unknown double-quoted identifier as a string literal. On MySQL or Postgres it would be a `QueryException`, a 500 that leaks SQL in debug mode.
    - (c) The client can sort by any column, including ones not shown in the UI (e.g. `phone`, `ptkp_status`, `base_salary` after you hide salary for non-HR roles). That works as an ordering oracle on hidden fields.
- **Fix:** add `#[Locked]` to both properties, or validate them in `sort()` and in the query:

```php
private const SORTABLE = ['employee_number', 'name', 'join_date', 'base_salary'];
public function sort(string $column): void { if (! in_array($column, self::SORTABLE, true)) return; ... }
// in employees():
->orderBy(in_array($this->sortBy, self::SORTABLE, true) ? $this->sortBy : 'employee_number',
          $this->sortDirection === 'desc' ? 'desc' : 'asc')
```

  Add a test that sets both properties to junk and asserts `assertOk()`.

### M3. The `?date=` URL parameter is not validated, so the page crashes
- **Where:** `ATT:17` (`#[Url] public string $date`), then `ATT:65`, `ATT:152` and `ATT:164` (`Carbon::parse($date)`).
- **Verified:** `/attendance?date=foo` throws `ViewException: Could not parse 'foo'` (500). `?date=2099-01-01` is accepted, and shows every employee as "Absent" for a future day (the `max` attribute at `ATT:158` is client-side only).
- **Fix:**
  - In `mount()` and in an `updatedDate()` hook, normalise the value: `try { $d = Carbon::createFromFormat('!Y-m-d', $this->date); } catch (\Throwable) { $d = null; } $this->date = ($d && ! $d->isFuture() ? $d : today())->toDateString();`.
  - Keep one computed `day()` that returns the parsed date and use it everywhere, instead of re-parsing in the Blade.

### M4. The clock-in race turns into an unhandled unique-constraint 500
- **Where:** `ATT:100-112` checks with `first()` and then calls `create()`.
- **Verified:** the DB unique index `(employee_id, date)` works: a second insert raises `Illuminate\Database\UniqueConstraintViolationException`. Nothing catches it.
  - Flux buttons do get `data-flux-loading` on `wire:click`, which blunts double-clicks. Two tabs or kiosks, or a slow request that gets retried, still hit it.
- **Fix:** use `$row = Attendance::createOrFirst(['employee_id' => $id, 'date' => today()->toDateString()], ['clock_in' => now()]);` and check `$row->wasRecentlyCreated` to choose between the success and "already clocked in" toasts. Alternatively, catch `UniqueConstraintViolationException`.

### M5. Clock-in and import accept inactive employees, and import accepts dates before the join date
- **Where:** `ATT:98,124` (`exists:employees,id`), and `SHEET:146-156` (no active or join-date checks).
- **Verified:**
  - Tampering `employee_id` with the id of an inactive employee creates an attendance row (the select at `ATT:71` only hides them).
  - Importing `EMP-0300,2020-05-05` for an inactive employee who joined in 2026 gives `created: 1`.
- **Fix:**
  - Use `Rule::exists('employees', 'id')->where('is_active', true)` in both places.
  - In the import, load `Employee::get(['id', 'employee_number', 'join_date', 'is_active'])->keyBy('employee_number')` and add match arms: `$date->lt($emp->join_date) => 'Date is before the join date'` and `! $emp->is_active => 'Employee is inactive'`.

### M6. Missing DB indexes, and `whereDate()` defeats indexes anyway
- **Verified with `EXPLAIN QUERY PLAN`** on the migrated schema:
  - `attendances WHERE strftime('%Y-%m-%d', date) = ?` (what `whereDate` compiles to): `SCAN attendances`.
  - `attendances WHERE date = ?`: `SCAN attendances`. The unique index starts with `employee_id`, so it can't serve a lookup by date alone.
  - `employees WHERE department_id = ?`: `SCAN employees`. SQLite does **not** auto-index foreign keys, unlike MySQL/InnoDB. The same scan hits `withCount('employees')` at `DEP:18`.
  - `employees WHERE is_active = 1 ORDER BY name`: `SCAN` plus a temp B-tree.
- **Fix:**
  - Add a new migration with `$table->index('date')` on `attendances`, and `$table->index(['department_id', 'employment_status'])` plus `$table->index(['is_active', 'name'])` on `employees`.
  - Because the `date` mutator (`Attendance.php:38-44`) already stores plain `Y-m-d`, switch to `where('date', $d)` in `ATT:78,100,126` and `whereBetween('date', [$from, $to])` in `SHEET:58-59`, so the index is usable.

### M7. Temp files leak on every export and template download
- **Where:** `SHEET:39` and `SHEET:88` call `tempnam(sys_get_temp_dir(), 'att').'.xlsx'`. `tempnam()` **creates** `attXXXX.tmp`, and the code then writes to a second file, `attXXXX.tmp.xlsx`. `deleteFileAfterSend()` (controller `:27,:32`) only removes the `.xlsx`, so the 0-byte `.tmp` stays forever.
- **Verified:** `C:\Users\LEGION\AppData\Local\Temp` holds `att5B08.tmp` (0 B), `tpl131D.tmp` (0 B), and so on. The test suite also leaves full `att*.tmp.xlsx` files behind, because responses aren't sent in tests. If `export()` throws midway, the partial file also stays.
- **Fix:**
  - Write to `$path = tempnam(...)` directly (OpenSpout doesn't need the extension), or `unlink()` the tempnam file after building the new name.
  - Better: write under `storage_path('app/tmp')` and use `try { ... } catch (\Throwable $e) { @unlink($path); throw $e; }`.
  - Optionally stream instead: `response()->streamDownload(fn () => $writer->openToOutput(...))`.

### M8. The import runs without a transaction
- **Where:** `SHEET:135-176` does one `updateOrCreate` per row, in autocommit mode.
- **Impact:** on SQLite every row becomes its own write transaction (fsync), so large fingerprint exports with thousands of rows are slow (not benchmarked). A crash midway also leaves a half-imported file.
- **Fix:** wrap the loop in `DB::transaction(function () { ... })`. Optionally collect valid rows and run `Attendance::upsert($rows, ['employee_id', 'date'], ['clock_in', 'clock_out', 'updated_at'])`, which also ties into the "preview before overwrite" item already on the list.

---

## LOW

### L1. "Late 0 min" badge
- **Where:** `Attendance.php:53-66`. `isLate()` compares to the second, but `minutesLate()` truncates.
- **Verified:** clocking in at 08:00:30 gives `isLate = true`, `minutesLate = 0`, and the UI shows "Late 0 min".
- **Fix:** compare at minute precision (`$this->clock_in->startOfMinute()->gt($start)`), or use `(int) ceil(...)`. Add a test for 08:00:30. This also fits with the planned grace period.

### L2. Mixed mutable and immutable dates, with wrong docblocks
- **Where:** `Attendance.php:41,55,63` and `:16-18`.
- **Verified:** `$a->date` is `Illuminate\Support\Carbon` (mutable, from the accessor's `Carbon::parse`), while `$a->clock_in` is `Carbon\CarbonImmutable` (`Date::use(CarbonImmutable)` in `AppServiceProvider.php:34`). The `@property Carbon` docblocks are wrong for `clock_in`/`clock_out`, and `Employee.php:23` (`join_date`) has the same problem. `SHEET`'s `Carbon` type hints and `copy()` calls rely on mutability.
- **Fix:** use `Date::parse()` (returns `CarbonImmutable`) in the accessor, type it as `CarbonInterface`, and drop the now-pointless `copy()` calls. Correct the `@property` types.

### L3. `Employee::nextNumber()` breaks after EMP-9999 and with lowercase numbers
- **Where:** `Employee.php:79-85` (string `orderByDesc` plus `substr($last, 4)`).
- **Verified:**
  - With `EMP-9999` and `EMP-10000` present, it returns `EMP-10000`, a duplicate.
  - A lowercase `emp-0777` sorts last and drives the sequence.
- **Fix:** use `max(CAST(substr(employee_number, 5) AS INTEGER))` scoped to `LIKE 'EMP-%'`, or keep a sequence column. Normalise input as in L4.

### L4. Employee number and email aren't normalised
- **Where:** `EMP:105-121`.
- **Verified:**
  - `emp-0777` saves as-is, so the importer (which upper-cases, `SHEET:140`) then reports "Employee EMP-0777 not found".
  - `JOHN@X.COM` passes `unique` next to `john@x.com`, because SQLite `=` is case-sensitive: two rows.
  - An empty phone is stored as `''`, not `NULL` (Livewire skips `ConvertEmptyStringsToNull`).
- **Fix:** before validating, add `$this->employee_number = strtoupper(trim(...)); $this->email = strtolower(trim(...));`, and save `'phone' => $validated['phone'] ?: null`. Optionally accept `+62`/`62` in the phone regex (`EMP:109`) and normalise it to `08…`.

### L5. Deleting the last row on a page leaves an empty page
- **Where:** `EMP:134-141`.
- **Verified:** with 11 employees on page 2, deleting the 11th renders "No employees match these filters." even though there are no filters.
- **Fix:** after deleting, `if ($this->employees->isEmpty() && $this->getPage() > 1) $this->previousPage();` (call `unset($this->employees)` first). Make the empty-state text depend on whether filters are active.

### L6. Search wildcards aren't escaped
- **Where:** `Employee.php:70-75`.
- **Verified:** searching `%` returns everyone. It's harmless but sloppy.
- **Fix:** `$term = addcslashes($term, '%_\\');` and use `like ... escape '\'`. Also trim the term and limit its length (`#[Validate('max:100')]`).

### L7. The export endpoint has no range limit, and validation errors are silent
- **Where:** `AttendanceExportController.php:15-21`.
- **Verified:** `from=1900-01-01&to=2100-01-01` returns 200. Only the data volume limits the cost, since it loads the employees and departments for every row; `lazy()` helps. `from=garbage` returns a 302 back to the attendance page, which shows no error.
- **Fix:** add `'to' => [..., 'before_or_equal:today']` and a max span (e.g. 366 days, via a closure rule or `abort_if($from->diffInDays($to) > 366, 422)`). Use `date_format:Y-m-d`. Return `abort(422)` instead of a redirect, or add `<flux:error>` / session-error display on the page. Consider `throttle:10,1` on the export and template routes.

### L8. Upload and file-handle cleanup
- **Where:**
  - `ATT:57`: `$this->reset('file')` leaves the upload in `livewire-tmp` until Livewire's 24 h cleanup. Call `$this->file->delete()` first, because attendance files are personal data.
  - `SHEET:186`: `fgets(fopen($path, 'r'))` never closes the handle and doesn't handle `fopen` returning `false`, which phpstan also flags. Use `$h = fopen(...); if (! $h) ...; $firstLine = (string) fgets($h); fclose($h);`.

### L9. phpstan level 7 fails (5 errors), so it isn't a gate yet
- **Errors:**
  - `Attendance.php:38`: `Attribute` generics. Use `@return Attribute<?CarbonInterface, mixed>`.
  - `Employee.php:64` (×2): `Builder` generics. Use `@param Builder<Employee> $query @return Builder<Employee>`, or switch to the `#[Scope]` attribute.
  - `SHEET:186`: `fopen` false (see L8).
  - `SHEET:210`: `array` value type. Use `@param list<mixed> $header`.
- **Fix:** fix the five errors, then add `vendor/bin/phpstan` and `pint --test` to a GitHub Actions workflow.

### L10. Department delete race and edge cases
- **Where:** `DEP:54-67`. The check-then-delete is protected by the `restrictOnDelete` FK, but an employee added in between turns into an uncaught `QueryException` (500).
- **Fix:** catch `QueryException` and show the same toast. Also add `#[Locked]` to `$editingId` (M1), and add an empty state: `DEP:87` uses `@foreach` with no `@empty` row, so a fresh install shows a bare table.

### L11. UX and polish
- **Dashboard is still the starter-kit placeholder** (`resources/views/dashboard.blade.php`, with three `x-placeholder-pattern` boxes). It is the first page a recruiter sees after login. Show today's present/late/absent counts, headcount by department, and recent joins.
- **Loading states:** only the import button has `wire:loading` (`ATT:256,262`). The employee list has no skeleton or opacity change during search, filter or sort. Add `wire:loading.class="opacity-50"` on the table, or a `<flux:table ... wire:loading.class>` wrapper. The date picker reloads the whole attendance page with no indicator.
- **Error feedback:** the export validation redirect (L7) and import exceptions (H2) give the user nothing.
- **The attendance employee picker** loads every active employee into a native select (`ATT:71,189-193`). That is fine for 20 people and unusable for 300+. Use a searchable select (Flux Pro `variant="combobox"`, or an input plus a datalist), or clock in by employee number.
- **Localisation:** `translatedFormat('l, d F Y')` follows `APP_LOCALE=en`. For an Indonesian HRIS, consider `id` locale dates and Rupiah formatting via a helper (currently `number_format` is inlined at `EMP:211`).
- **Mobile:** the employees table has 8 columns. On small screens, hide Position and Joined with `class="hidden md:table-cell"`, or collapse them into the name cell.

---

## Test gaps (none of the above is covered)

1. Livewire tampering: `set('sortBy', 'x')`, `set('sortDirection', 'x')`, `set('editingId', $other)`, then assert ok/forbidden (M1, M2).
2. `/attendance?date=foo` and a future date (M3).
3. Clock-in when a row already exists, inserted behind the component's back to simulate the race (M4). Inactive employee clock-in and import (M5).
4. Upload of a mismatched extension and of a corrupt xlsx (H2). Formula cells in the export (H1).
5. 08:00:30 clock-in / minute rounding (L1). `nextNumber()` past 9999 (L3). Email case duplicates (L4).
6. Export validation: bad dates, `to < from`, huge range (L7).
7. Department edit, duplicate code, alpha_num rejection. There are only 2 department tests, both inside `EmployeeManagementTest`.
8. Pagination after delete (L5).
9. Tests should clean their temp files. Call `->sendContent()` or assert the file and then `unlink()` it, or point `sys_get_temp_dir` usage at a storage path that `RefreshDatabase`/`tearDown` wipes.

## Checked and OK

- **XSS:** all user output in the three pages uses `{{ }}`. The only `{!! !!}` in the project is the starter kit's 2FA QR SVG.
- **Mass assignment:** `#[Fillable]` is set on all models, and only `$validated` arrays reach `updateOrCreate`.
- **CSRF:** Livewire requests are covered, and the export/template routes are side-effect-free GETs behind `auth` + `verified`.
- **N+1:** avoided. There is eager loading in the employees list (`with('department')`), the attendance list (`with('employee.department')`), and the export (`with()` + `lazy()`), and departments use `withCount`. The import pre-loads the employee map.
- **Timezone:** `APP_TIMEZONE=Asia/Jakarta`, so `now()`/`today()` and the late calculation use WIB.
- **Unique `(employee_id, date)` index and date mutator:** work as intended. `restrictOnDelete` on `department_id` is effective (SQLite FK enforcement is on).
