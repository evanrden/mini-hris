<?php

use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\LeaveBalances;
use App\Support\EmploymentRules;
use App\Support\IndonesianId;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Employees')] class extends Component {
    use WithPagination;

    /** Columns the list may be sorted by. Anything else from the browser is ignored. */
    private const SORTABLE = ['employee_number', 'name', 'join_date', 'base_salary'];

    /** Text fields must not start with these, so they can't become spreadsheet formulas. */
    private const NO_FORMULA = 'not_regex:/^[=+\-@]/';

    // Filters live in the URL, so a filtered list can be bookmarked or shared.
    #[Url] public string $search = '';
    #[Url] public string $department = '';
    #[Url] public string $status = '';
    #[Url] public bool $showFormer = false;
    #[Url] public bool $incomplete = false;   // HR only: who still misses data payroll needs
    public string $sortBy = 'employee_number';
    public string $sortDirection = 'asc';

    // Form fields. $editingId is null when adding a new employee.
    // #[Locked]: Livewire public properties can be changed from the browser; locking the id
    // stops someone from "editing" employee 5 while the form says they are adding a new one.
    #[Locked] public ?int $editingId = null;
    public string $employee_number = '';
    public string $machine_pin = '';
    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public string $department_id = '';
    public string $position = '';
    public string $employment_status = 'permanent';
    public string $join_date = '';
    public string $end_date = '';
    public string $base_salary = '';
    public string $fixed_allowance = '0';
    public string $ptkp_status = 'TK/0';
    public bool $husband_no_income = false;

    public bool $jp_deferred = false;
    public string $probation_end_date = '';
    public string $contract_end_date = '';

    // Identity and bank (UU PDP: stored encrypted, HR only)
    public string $gender = '';
    public string $birth_date = '';
    public string $nik = '';
    public string $npwp = '';
    public string $bpjs_kesehatan_no = '';
    public string $bpjs_ketenagakerjaan_no = '';
    public string $bank_name = '';
    public string $bank_account_number = '';
    public string $bank_account_name = '';

    #[Locked] public ?int $deletingId = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'department', 'status', 'showFormer', 'incomplete'])) {
            $this->resetPage();
        }
    }

    /** Switching the status hides the date that no longer applies; its old errors go with it. */
    public function updatedEmploymentStatus(): void
    {
        $this->resetValidation(['contract_end_date', 'probation_end_date', 'end_date']);
    }

    public function sort(string $column): void
    {
        if (! in_array($column, self::SORTABLE, true) || ($column === 'base_salary' && Gate::denies('view-salary'))) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }
    }

    #[Computed]
    public function employees()
    {
        $sortBy = in_array($this->sortBy, self::SORTABLE, true) ? $this->sortBy : 'employee_number';
        if ($sortBy === 'base_salary' && Gate::denies('view-salary')) {
            $sortBy = 'employee_number';   // sorting by salary would leak who earns most
        }
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        return Employee::query()
            ->with('department')
            ->withCount(['attendances', 'punches'])
            ->search(mb_substr($this->search, 0, 100), byNik: Gate::allows('manage-hr'))
            ->when(! $this->showFormer, fn ($q) => $q->current())
            ->when($this->incomplete && Gate::allows('manage-hr'), fn ($q) => $q->incomplete())
            // Only a number can be a department id (?department=abc is a 500 on PostgreSQL otherwise).
            ->when(ctype_digit($this->department), fn ($q) => $q->where('department_id', (int) $this->department))
            ->when($this->status && array_key_exists($this->status, Employee::STATUSES), fn ($q) => $q->where('employment_status', $this->status))
            ->orderBy($sortBy, $direction)
            ->paginate(10);
    }

    #[Computed]
    public function departments()
    {
        return Department::orderBy('name')->get();
    }

    #[Computed]
    public function hasFilters(): bool
    {
        return $this->search !== '' || $this->department !== '' || $this->status !== '' || $this->incomplete;
    }

    public function create(): void
    {
        $this->authorize('manage-hr');

        $this->resetForm();
        $this->employee_number = Employee::nextNumber();
        $this->join_date = today()->toDateString();
        Flux::modal('employee-form')->show();
    }

    public function edit(int $id): void
    {
        $this->authorize('manage-hr');

        $this->resetForm();
        $e = Employee::findOrFail($id);

        $this->editingId = $e->id;
        $this->employee_number = $e->employee_number;
        $this->machine_pin = (string) $e->machine_pin;
        $this->name = $e->name;
        $this->email = $e->email;
        $this->phone = (string) $e->phone;
        $this->department_id = (string) $e->department_id;
        $this->position = $e->position;
        $this->employment_status = $e->employment_status;
        $this->join_date = $e->join_date->toDateString();
        $this->end_date = (string) $e->end_date?->toDateString();
        $this->base_salary = (string) $e->base_salary;
        $this->fixed_allowance = (string) $e->fixed_allowance;
        $this->ptkp_status = $e->ptkp_status;
        $this->husband_no_income = $e->husband_no_income;
        $this->jp_deferred = $e->jp_deferred;
        $this->probation_end_date = (string) $e->probation_end_date?->toDateString();
        $this->contract_end_date = (string) $e->contract_end_date?->toDateString();
        $this->gender = (string) $e->gender;
        $this->birth_date = (string) $e->birth_date?->toDateString();
        $this->nik = (string) $e->nik;
        $this->npwp = (string) $e->npwp;
        $this->bpjs_kesehatan_no = (string) $e->bpjs_kesehatan_no;
        $this->bpjs_ketenagakerjaan_no = (string) $e->bpjs_ketenagakerjaan_no;
        $this->bank_name = (string) $e->bank_name;
        $this->bank_account_number = (string) $e->bank_account_number;
        $this->bank_account_name = (string) $e->bank_account_name;

        Flux::modal('employee-form')->show();
    }

    public function save(): void
    {
        $this->authorize('manage-hr');

        // Clean the input first, so "emp-0012 " and "Andi@Mail.com" are stored consistently.
        $this->employee_number = strtoupper(trim($this->employee_number));
        $this->machine_pin = trim($this->machine_pin) === '' ? '' : Employee::normalisePin($this->machine_pin);
        $this->email = strtolower(trim($this->email));
        $this->name = trim($this->name);
        $this->position = trim($this->position);
        $this->phone = $this->normalisePhone($this->phone);
        // ID and account numbers are often typed with spaces, dots or dashes ("3201.0123..."):
        // drop those, but keep letters so a typo is still reported.
        foreach (['nik', 'npwp', 'bpjs_kesehatan_no', 'bpjs_ketenagakerjaan_no', 'bank_account_number'] as $field) {
            $this->{$field} = (string) preg_replace('/[\s.\-]/', '', $this->{$field});
        }
        $this->bank_account_name = trim($this->bank_account_name);
        // Only the date that fits the status is saved. The other one isn't on the screen, so it
        // must never block saving (PKWTT: probation; PKWT and internship: end date).
        if ($this->employment_status === 'permanent') {
            $this->contract_end_date = '';
        } else {
            $this->probation_end_date = '';
        }

        // The UU 27/2026 contract rules run together with the field checks, so every problem
        // shows at once instead of in two rounds.
        $this->withValidator(function ($validator) {
            $validator->after(function ($validator) {
                if ($validator->errors()->hasAny(['employment_status', 'join_date', 'contract_end_date', 'probation_end_date', 'end_date'])) {
                    return;
                }
                $date = fn (string $d) => $d === '' ? null : CarbonImmutable::parse($d);
                $errors = EmploymentRules::check($this->employment_status, $date($this->join_date),
                    $date($this->contract_end_date), $date($this->probation_end_date), $date($this->end_date));
                foreach ($errors as $field => $message) {
                    $validator->errors()->add($field, $message);
                }
            });
        });

        $validated = $this->validate([
            'employee_number' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique('employees')->ignore($this->editingId)],
            'machine_pin' => ['nullable', 'regex:/^\d{1,9}$/', Rule::unique('employees')->ignore($this->editingId)],
            'name' => ['required', 'string', 'max:255', self::NO_FORMULA],
            'email' => ['required', 'email', 'max:255', Rule::unique('employees')->ignore($this->editingId)],
            'phone' => ['nullable', 'regex:/^08[0-9]{8,12}$/'],
            'department_id' => ['required', 'exists:departments,id'],
            'position' => ['required', 'string', 'max:100', self::NO_FORMULA],
            'employment_status' => ['required', Rule::in(array_keys(Employee::STATUSES))],
            // A new hire can be entered before their first day (up to a year ahead).
            'join_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.today()->addYear()->toDateString(), $this->mustCoverAttendance('first'), $this->mustCoverLeave('first')],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:join_date', $this->mustCoverAttendance('last'), $this->mustCoverLeave('last'), $this->mustFitPayroll()],
            'base_salary' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'fixed_allowance' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'ptkp_status' => ['required', Rule::in(Employee::PTKP)],
            'husband_no_income' => ['boolean'],
            'jp_deferred' => ['boolean'],
            'probation_end_date' => ['nullable', 'date_format:Y-m-d'],
            'contract_end_date' => ['nullable', 'date_format:Y-m-d'],
            'gender' => ['nullable', Rule::in(array_keys(Employee::GENDERS))],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'after:1940-01-01', 'before_or_equal:'.today()->subYears(15)->toDateString()],
            'nik' => ['nullable', 'digits:16', $this->validNik()],
            'npwp' => ['nullable', 'regex:/^\d{15,16}$/'],
            'bpjs_kesehatan_no' => ['nullable', 'digits:13'],
            'bpjs_ketenagakerjaan_no' => ['nullable', 'digits:11'],
            'bank_name' => ['nullable', 'required_with:bank_account_number', Rule::in(Employee::BANKS)],
            'bank_account_number' => ['nullable', 'required_with:bank_name', 'regex:/^\d{6,20}$/'],
            'bank_account_name' => ['nullable', 'required_with:bank_account_number', 'string', 'max:100', self::NO_FORMULA],
        ], [
            'birth_date.before_or_equal' => 'The employee must be at least 15 years old.',
            'nik.digits' => 'The NIK has 16 digits (see the KTP).',
            'npwp.regex' => 'The NPWP has 16 digits (or 15 for an old card). Leave it empty if the NIK is used.',
            'bpjs_kesehatan_no.digits' => 'The BPJS Kesehatan number has 13 digits.',
            'bpjs_ketenagakerjaan_no.digits' => 'The BPJS Ketenagakerjaan (KPJ) number has 11 digits.',
            'bank_account_number.regex' => 'Use the account number only: 6 to 20 digits.',
            'bank_account_number.required_with' => 'Enter the account number for this bank.',
            'bank_name.required_with' => 'Choose the bank for this account.',
            'bank_account_name.required_with' => 'Enter the account holder\'s name as it appears in the bank book.',
            'bank_account_name.not_regex' => 'The account name cannot start with = + - or @.',
            'join_date.before_or_equal' => 'The join date can be at most one year ahead.',
            'phone.regex' => 'Use an Indonesian mobile number, e.g. 081234567890 or +6281234567890.',
            'employee_number.regex' => 'Use letters, numbers and dashes only, e.g. EMP-0042.',
            'machine_pin.regex' => 'The machine PIN is a number of up to 9 digits.',
            'machine_pin.unique' => 'Another employee already uses this PIN on the fingerprint machine.',
            'name.not_regex' => 'The name cannot start with = + - or @.',
            'position.not_regex' => 'The position cannot start with = + - or @.',
            'end_date.after_or_equal' => 'The last working day cannot be before the join date.',
        ]);

        foreach ($validated as $field => $value) {
            if ($value === '') {
                $validated[$field] = null;   // optional fields left empty
            }
        }
        // Only a married woman's tax depends on it (PMK 168/2023 Pasal 9(3)); hidden otherwise.
        $validated['husband_no_income'] = $this->showsHusbandNoIncome() && $this->husband_no_income;


        // No "active" switch: the last working day alone decides whether someone still works
        // here. Clearing it re-activates them.
        $oldJoin = $this->editingId ? Employee::find($this->editingId)?->join_date : null;
        try {
            DB::transaction(function () use ($validated, $oldJoin) {
                $employee = Employee::updateOrCreate(['id' => $this->editingId], $validated);
                // Leave follows the employment dates: grants move to the new anniversaries.
                $oldJoin ? app(LeaveBalances::class)->rebuildGrants($employee, $oldJoin)
                    : app(LeaveBalances::class)->grantDue($employee, today()->toImmutable());
            });
        } catch (UniqueConstraintViolationException $e) {
            // Someone else saved the same NIK (or number, email, PIN) a moment ago.
            throw ValidationException::withMessages(str_contains($e->getMessage(), 'nik_hash')
                ? ['nik' => 'Another employee already has this NIK.']
                : ['employee_number' => 'Another employee was just saved with the same number, email or machine PIN. Check them and save again.']);
        } catch (QueryException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            // rebuildGrants: a grant that was already used wouldn't exist with the new dates.
            throw ValidationException::withMessages(['join_date' => $e->getMessage()]);
        }

        Flux::modal('employee-form')->close();
        Flux::toast(variant: 'success', text: $this->editingId ? 'Employee updated.' : 'Employee added.');
        $this->resetForm();
    }

    /**
     * The employment period must still cover the attendance already recorded, so editing the
     * join date or last working day can't leave days outside it.
     *
     * @param  'first'|'last'  $edge
     */
    /**
     * A last working day inside a locked month waits for an admin to unlock it; inside a paid
     * month it is settled in the next open month. It can't be before a later month already
     * locked or paid to this person (docs/research/17 §3).
     */
    private function mustFitPayroll(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! $this->editingId || ! $value || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value)
                || $value === Employee::find($this->editingId)?->end_date?->toDateString()) {
                return;
            }
            $month = \Carbon\CarbonImmutable::parse($value)->startOfMonth();
            $runs = \App\Models\PayrollRun::where('status', '!=', \App\Models\PayrollRun::DRAFT)->where('month', '>=', $month->toDateString())
                ->whereHas('payslips', fn ($q) => $q->where('employee_id', $this->editingId))->orderByDesc('month')->get();
            $later = $runs->first(fn ($r) => $r->month->gt($month));
            if ($later) {
                $fail("{$this->name} is on {$later->month->format('F Y')}'s payroll, which is ".strtolower($later->statusLabel())
                    .": the last working day can't be before {$later->month->format('j M Y')}.");
            } elseif (($run = $runs->first()) && $run->isLocked()) {
                $fail("{$run->month->format('F Y')}'s payroll is locked: an admin must unlock it first, so the final pay is worked out in that month.");
            }
        };
    }

    private function mustCoverAttendance(string $edge): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($edge) {
            if (! $this->editingId || ! $value) {
                return;
            }

            // Both the attendance days and the raw scans (a scan can exist without a day,
            // e.g. when "keep existing records" was ticked on an import).
            $days = \App\Models\Attendance::where('employee_id', $this->editingId);
            $scans = \App\Models\AttendancePunch::where('employee_id', $this->editingId);
            $dates = array_filter([
                $edge === 'first' ? $days->min('date') : $days->max('date'),
                $edge === 'first' ? $scans->min('work_date') : $scans->max('work_date'),
            ]);
            $date = $dates ? ($edge === 'first' ? min($dates) : max($dates)) : null;
            $date = $date ? substr((string) $date, 0, 10) : null;

            if ($date && ($edge === 'first' ? $value > $date : $value < $date)) {
                $fail(($edge === 'first' ? 'The join date' : 'The last working day').' must cover the attendance already recorded ('
                    .($edge === 'first' ? 'first' : 'last').' day: '.\Carbon\CarbonImmutable::parse($date)->format('d M Y').').');
            }
        };
    }

    /**
     * Leave waiting or approved must stay inside the employment period too: days after the
     * last working day would stay charged and make the final leave payout wrong.
     *
     * @param  'first'|'last'  $edge
     */
    private function mustCoverLeave(string $edge): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($edge) {
            if (! $this->editingId || ! $value) {
                return;
            }
            $leave = LeaveRequest::active()->where('employee_id', $this->editingId);
            $date = $edge === 'first' ? $leave->min('start_date') : $leave->max('end_date');
            $date = $date ? substr((string) $date, 0, 10) : null;

            if ($date && ($edge === 'first' ? $value > $date : $value < $date)) {
                $fail(($edge === 'first' ? 'The join date' : 'The last working day').' must cover leave already approved or waiting ('
                    .($edge === 'first' ? 'from' : 'until').' '.CarbonImmutable::parse($date)->format('d M Y').'). Cancel or change that leave first.');
            }
        };
    }

    /** A real-looking NIK, not used by anyone else, matching the birth date and gender if given. */
    private function validNik(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (! IndonesianId::nikLooksValid((string) $value)) {
                $fail('This is not a valid NIK: check the 16 digits on the KTP.');

                return;
            }
            $taken = Employee::where('nik_hash', IndonesianId::nikHash($value))
                ->when($this->editingId, fn ($q) => $q->whereKeyNot($this->editingId))
                ->exists();
            if ($taken) {
                $fail('Another employee already has this NIK.');

                return;
            }
            // Only a real calendar date is compared (31 Feb gets its own birth date error).
            $birth = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $this->birth_date, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
                ? CarbonImmutable::parse($this->birth_date) : null;
            if ($birth && ! IndonesianId::nikMatches($value, $birth, $this->gender ?: null)) {
                $fail('Digits 7-12 of the NIK don\'t match the birth date'.($this->gender === 'M' ? '.' : ' (for women the day is +40).'));
            }
        };
    }

    /** 0812..., 62812... and +62812... all become 0812... */
    private function normalisePhone(string $phone): string
    {
        $digits = preg_replace('/[\s().-]/', '', $phone);

        return preg_replace('/^(\+?62)(8\d+)$/', '0$2', $digits);
    }

    public function confirmDelete(int $id): void
    {
        $this->authorize('manage-hr');

        $this->deletingId = Employee::findOrFail($id)->id;
        Flux::modal('confirm-delete')->show();
    }

    #[Computed]
    public function deleting(): ?Employee
    {
        return $this->deletingId ? Employee::withCount(['attendances', 'punches', 'leaveRequests', 'overtimeRequests', 'payslips'])->find($this->deletingId) : null;
    }

    /**
     * Employees with attendance or leave history are never deleted (payroll, tax, the leave
     * payout of Pasal 232(4) and audits need it).
     * Their last working day is set to today instead (an earlier one is kept).
     *
     * The history check runs again inside the transaction, and the database itself refuses to
     * delete an employee who has attendance (restrict foreign key). So a clock-in that happens
     * after the confirm dialog opened can't be lost.
     */
    public function delete(): void
    {
        $this->authorize('manage-hr');

        $employee = $this->deleting;
        if (! $employee) {
            return;
        }

        $deleted = DB::transaction(function () use ($employee) {
            if (! $employee->attendances()->exists() && ! $employee->punches()->exists() && ! $employee->leaveRequests()->exists()
                && ! $employee->overtimeRequests()->exists() && ! $employee->payslips()->exists()) {
                try {
                    // A nested transaction is a savepoint: if the delete fails, only the savepoint
                    // is rolled back. On PostgreSQL a failed statement would otherwise abort the
                    // whole transaction and the update below would fail too.
                    return DB::transaction(fn () => (bool) $employee->delete());
                } catch (QueryException) {
                    // attendance or a scan was added in the meantime: fall through to deactivate
                }
            }

            $endDate = $employee->end_date && $employee->end_date->lt(today()) ? $employee->end_date : today();
            $employee->update(['end_date' => $endDate->toDateString()]);

            return false;
        });

        Flux::toast(variant: 'success', text: $deleted ? 'Employee deleted.' : "{$employee->name}'s last working day is set. Their history is kept.");

        $this->deletingId = null;
        Flux::modal('confirm-delete')->close();

        // Don't leave the user on an empty last page.
        unset($this->employees);
        if ($this->employees->isEmpty() && $this->getPage() > 1) {
            $this->previousPage();
            unset($this->employees);   // the cached (empty) page 2 must not be rendered
        }
    }

    /** Closing the form (Cancel, Esc, the X) clears it, so no NIK or bank number stays in the page. */
    public function closeForm(): void
    {
        $this->resetForm();
    }

    public function showsHusbandNoIncome(): bool
    {
        return $this->gender === 'F' && str_starts_with($this->ptkp_status, 'K/');
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingId', 'employee_number', 'machine_pin', 'name', 'email', 'phone', 'department_id', 'position',
            'employment_status', 'join_date', 'end_date', 'base_salary', 'fixed_allowance', 'ptkp_status', 'husband_no_income', 'jp_deferred',
            'probation_end_date', 'contract_end_date', 'gender', 'birth_date', 'nik', 'npwp', 'bpjs_kesehatan_no', 'bpjs_ketenagakerjaan_no',
            'bank_name', 'bank_account_number', 'bank_account_name',
        ]);
        $this->resetValidation();
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Employees</flux:heading>
            <flux:text class="mt-1">{{ $this->employees->total() }} {{ $showFormer ? '' : 'current ' }}{{ \Illuminate\Support\Str::plural('employee', $this->employees->total()) }} found</flux:text>
        </div>
        @can('manage-hr')
            <flux:button variant="primary" icon="plus" wire:click="create">Add employee</flux:button>
        @endcan
    </div>

    <div class="grid gap-3 md:grid-cols-3">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="Gate::allows('manage-hr') ? 'Search name, number, PIN, email, position or full NIK' : 'Search name, number, PIN, email, position'" maxlength="100" clearable />

        <flux:select wire:model.live="department" placeholder="All departments" aria-label="Filter by department">
            <flux:select.option value="">All departments</flux:select.option>
            @foreach ($this->departments as $d)
                <flux:select.option value="{{ $d->id }}">{{ $d->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="status" placeholder="All statuses" aria-label="Filter by employment status">
            <flux:select.option value="">All statuses</flux:select.option>
            @foreach (\App\Models\Employee::STATUSES as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="flex flex-wrap gap-x-8 gap-y-3">
        <flux:switch wire:model.live="showFormer" label="Show former employees" align="left" />
        @can('manage-hr')
            <flux:switch wire:model.live="incomplete" label="Only missing payroll data" align="left" />
        @endcan
    </div>

    <div wire:loading.class="opacity-50" wire:loading.attr="aria-busy" wire:target="search,department,status,showFormer,incomplete,sort,gotoPage,nextPage,previousPage">
        <flux:table :paginate="$this->employees">
            <flux:table.columns>
                <flux:table.column sortable :sorted="$sortBy === 'employee_number'" :direction="$sortDirection" wire:click="sort('employee_number')">No.</flux:table.column>
                <flux:table.column sortable :sorted="$sortBy === 'name'" :direction="$sortDirection" wire:click="sort('name')">Name</flux:table.column>
                <flux:table.column class="hidden lg:table-cell">Department</flux:table.column>
                <flux:table.column class="hidden xl:table-cell">Position</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column class="hidden md:table-cell" sortable :sorted="$sortBy === 'join_date'" :direction="$sortDirection" wire:click="sort('join_date')">Joined</flux:table.column>
                @can('view-salary')
                    <flux:table.column align="end" sortable :sorted="$sortBy === 'base_salary'" :direction="$sortDirection" wire:click="sort('base_salary')">Base salary</flux:table.column>
                @endcan
                <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->employees as $e)
                    <flux:table.row :key="$e->id">
                        <flux:table.cell class="font-mono text-xs">{{ $e->employee_number }}</flux:table.cell>
                        <flux:table.cell>
                            <div class="font-medium text-zinc-800 dark:text-white">{{ $e->name }}</div>
                            <div class="text-xs text-zinc-500">{{ $e->email }}</div>
                        </flux:table.cell>
                        <flux:table.cell class="hidden lg:table-cell">{{ $e->department->name }}</flux:table.cell>
                        <flux:table.cell class="hidden xl:table-cell">{{ $e->position }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" inset="top bottom" :color="match ($e->employment_status) { 'permanent' => 'green', 'contract' => 'blue', default => 'amber' }">
                                {{ \App\Models\Employee::STATUSES[$e->employment_status] }}
                            </flux:badge>
                            @if (! $e->isCurrent())
                                <flux:badge size="sm" inset="top bottom" color="zinc">Left {{ $e->end_date->format('M Y') }}</flux:badge>
                            @elseif ($e->startsLater())
                                <flux:badge size="sm" inset="top bottom" color="sky">Starts {{ $e->join_date->format('d M') }}</flux:badge>
                            @elseif ($e->end_date)
                                <flux:badge size="sm" inset="top bottom" color="amber">Leaving {{ $e->end_date->format('d M') }}</flux:badge>
                            @elseif ($e->employment_status !== 'permanent' && $e->contractDaysLeft() !== null && $e->contractDaysLeft() < 0)
                                <flux:badge size="sm" inset="top bottom" color="red">{{ $e->employment_status === 'intern' ? 'Internship' : 'Contract' }} ended {{ $e->contract_end_date->format('d M') }}</flux:badge>
                            @elseif ($e->employment_status !== 'permanent' && $e->contractDaysLeft() !== null && $e->contractDaysLeft() <= 30)
                                <flux:badge size="sm" inset="top bottom" color="amber">{{ $e->employment_status === 'intern' ? 'Internship' : 'Contract' }} ends {{ $e->contract_end_date->format('d M') }}</flux:badge>
                            @elseif ($e->onProbation())
                                <flux:badge size="sm" inset="top bottom" color="sky">Probation until {{ $e->probation_end_date->format('d M') }}</flux:badge>
                            @endif
                            @can('manage-hr')
                                @if ($e->isCurrent() && ($missing = $e->missingData()))
                                    <flux:tooltip :content="'Missing: '.implode(', ', $missing)">
                                        <flux:badge size="sm" inset="top bottom" color="orange" icon="exclamation-triangle">Incomplete</flux:badge>
                                    </flux:tooltip>
                                @endif
                            @endcan
                        </flux:table.cell>
                        <flux:table.cell class="hidden md:table-cell">{{ $e->join_date->format('d M Y') }}</flux:table.cell>
                        @can('view-salary')
                            <flux:table.cell align="end" class="tabular-nums">Rp {{ number_format($e->base_salary, 0, ',', '.') }}</flux:table.cell>
                        @endcan
                        <flux:table.cell align="end">
                            @can('manage-hr')
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $e->id }})" aria-label="Edit {{ $e->name }}" />
                                @if ($e->isCurrent() || ! ($e->attendances_count + $e->punches_count))
                                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="confirmDelete({{ $e->id }})" aria-label="Remove {{ $e->name }}" />
                                @endif
                            @endcan
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="8" class="py-10 text-center text-zinc-500">
                            {{ $incomplete && ! $search && ! $department && ! $status ? 'Every current employee has the data payroll needs.' : ($this->hasFilters ? 'No employees match these filters.' : 'No employees yet. Add the first one with "Add employee".') }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>

    @can('manage-hr')
    {{-- Add / edit form --}}
    <flux:modal name="employee-form" class="w-full max-w-3xl" wire:close="closeForm">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? 'Edit employee' : 'Add employee' }}</flux:heading>

            <flux:heading size="sm" class="border-b border-zinc-200 pb-1 dark:border-zinc-700">Job</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="employee_number" label="Employee number" />
                <flux:input wire:model="machine_pin" label="Machine PIN" description="The number this person is enrolled under on the fingerprint machine" inputmode="numeric" />
                <flux:input wire:model="name" label="Full name" />
                <flux:input wire:model="email" type="email" label="Work email" />
                <flux:input wire:model="phone" label="Phone" placeholder="081234567890" />

                <flux:select wire:model="department_id" label="Department" placeholder="Choose a department">
                    @foreach ($this->departments as $d)
                        <flux:select.option value="{{ $d->id }}">{{ $d->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="position" label="Position" />
                <flux:input wire:model="base_salary" type="number" min="0" step="1000" label="Base salary (Rp per month)" />
                <flux:input wire:model="fixed_allowance" type="number" min="0" step="1000" label="Fixed allowance (Rp per month)" description="Tunjangan tetap: the same every month, not tied to attendance. Counts in the overtime hourly wage." />
                <flux:select wire:model.live="ptkp_status" label="PTKP tax status" description="Status on 1 January; used for PPh 21">
                    @foreach (\App\Models\Employee::PTKP as $p)
                        <flux:select.option value="{{ $p }}">{{ $p }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <flux:heading size="sm" class="border-b border-zinc-200 pb-1 dark:border-zinc-700">Contract</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model.live="employment_status" label="Employment status">
                    @foreach (\App\Models\Employee::STATUSES as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="join_date" type="date" label="Join date" />

                {{-- Each input has its own wire:key: without it Livewire reuses the <input> when the
                     status changes, and it stays bound to the field it had before. --}}
                @if ($employment_status === 'permanent')
                    <flux:input wire:key="probation-end" wire:model="probation_end_date" type="date" label="Probation ends" description="Optional. At most 3 months (UU 27/2026)." />
                @elseif ($employment_status === 'contract')
                    <flux:input wire:key="contract-end" wire:model="contract_end_date" type="date" label="Contract end date" description="PKWT: at most 4 years in total, including extensions. No probation." />
                @else
                    <flux:input wire:key="internship-end" wire:model="contract_end_date" type="date" label="Internship end date" description="Optional. At most 1 year." />
                @endif
                <flux:input wire:model="end_date" type="date" label="Last working day" description="Leave empty while employed. Clear it to re-activate someone." />
            </div>

            <div>
                <flux:heading size="sm" class="border-b border-zinc-200 pb-1 dark:border-zinc-700">Identity and BPJS</flux:heading>
                <flux:text class="mt-1 text-xs">Needed for payroll, PPh 21 and BPJS. Stored encrypted and shown only to HR (UU PDP).</flux:text>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="nik" label="NIK (KTP)" inputmode="numeric" maxlength="22" placeholder="16 digits" />
                <flux:input wire:model="npwp" label="NPWP" inputmode="numeric" maxlength="22" description="Leave empty if the NIK is used as NPWP" />
                <flux:input wire:model="birth_date" type="date" label="Birth date" />
                <flux:select wire:model.live="gender" label="Gender" placeholder="Choose">
                    @foreach (\App\Models\Employee::GENDERS as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                @if ($this->showsHusbandNoIncome())
                    <div class="sm:col-span-2" wire:key="husband-no-income">
                        <flux:checkbox wire:model="husband_no_income" label="Husband has no income (letter from the kecamatan seen)"
                            description="Otherwise a married woman is taxed on her own PTKP only, as TK/0 (PMK 168/2023 Pasal 9(2)-(3))." />
                    </div>
                @endif
                <flux:input wire:model="bpjs_kesehatan_no" label="BPJS Kesehatan number" inputmode="numeric" maxlength="20" placeholder="13 digits" />
                <flux:input wire:model="bpjs_ketenagakerjaan_no" label="BPJS Ketenagakerjaan (KPJ)" inputmode="numeric" maxlength="20" placeholder="11 digits" />
                <div class="sm:col-span-2">
                    <flux:checkbox wire:model="jp_deferred" label="Keeps paying BPJS JP after the JP pension age"
                        description="Only if the employee chose to take the pension when they stop work, at most 3 years after the pension age (PP 45/2015 Pasal 15(4)), and told BPJS a month before it. Otherwise JP stops after the birthday month of the year they reach it." />
                </div>
            </div>

            <flux:heading size="sm" class="border-b border-zinc-200 pb-1 dark:border-zinc-700">Salary payment</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:select wire:model="bank_name" label="Bank" placeholder="Choose a bank">
                    @foreach (\App\Models\Employee::BANKS as $bank)
                        <flux:select.option value="{{ $bank }}">{{ $bank }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="bank_account_number" label="Account number" inputmode="numeric" maxlength="30" />
                <flux:input wire:model="bank_account_name" label="Account holder" description="As in the bank book" />
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Delete / deactivate confirmation --}}
    <flux:modal name="confirm-delete" class="min-w-[22rem] max-w-md">
        <div class="space-y-6">
            @if (($this->deleting?->attendances_count + $this->deleting?->punches_count + $this->deleting?->leave_requests_count + $this->deleting?->overtime_requests_count + $this->deleting?->payslips_count))
                <div>
                    <flux:heading size="lg">Deactivate {{ $this->deleting->name }}?</flux:heading>
                    <flux:text class="mt-2">
                        This employee has {{ $this->deleting->attendances_count }} attendance {{ \Illuminate\Support\Str::plural('record', $this->deleting->attendances_count) }}, {{ $this->deleting->punches_count }} {{ \Illuminate\Support\Str::plural('scan', $this->deleting->punches_count) }}, {{ $this->deleting->leave_requests_count }} leave and {{ $this->deleting->overtime_requests_count }} overtime {{ \Illuminate\Support\Str::plural('request', $this->deleting->overtime_requests_count) }}, so they can't be deleted.
                        {{ $this->deleting->payslips_count ? 'They also have '.$this->deleting->payslips_count.' '.\Illuminate\Support\Str::plural('payslip', $this->deleting->payslips_count).'; payslips are kept for good.' : '' }}
                        Today becomes their last working day, and their history is kept for payroll and audits.
                    </flux:text>
                </div>
            @else
                <div>
                    <flux:heading size="lg">Delete this employee?</flux:heading>
                    <flux:text class="mt-2">They have no attendance, leave or overtime history, so the record is removed permanently.</flux:text>
                </div>
            @endif
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="delete">{{ ($this->deleting?->attendances_count + $this->deleting?->punches_count + $this->deleting?->leave_requests_count + $this->deleting?->overtime_requests_count + $this->deleting?->payslips_count) ? 'Deactivate' : 'Delete' }}</flux:button>
            </div>
        </div>
    </flux:modal>
    @endcan
</section>
