<?php

use App\Models\Department;
use App\Models\Employee;
use Flux\Flux;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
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
    public string $ptkp_status = 'TK/0';

    #[Locked] public ?int $deletingId = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'department', 'status', 'showFormer'])) {
            $this->resetPage();
        }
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
            ->search(mb_substr($this->search, 0, 100))
            ->when(! $this->showFormer, fn ($q) => $q->current())
            ->when($this->department, fn ($q) => $q->where('department_id', $this->department))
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
        return $this->search !== '' || $this->department !== '' || $this->status !== '';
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
        $this->ptkp_status = $e->ptkp_status;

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
            'join_date' => ['required', 'date', 'before_or_equal:'.today()->addYear()->toDateString(), $this->mustCoverAttendance('first')],
            'end_date' => ['nullable', 'date', 'after_or_equal:join_date', $this->mustCoverAttendance('last')],
            'base_salary' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'ptkp_status' => ['required', Rule::in(Employee::PTKP)],
        ], [
            'join_date.before_or_equal' => 'The join date can be at most one year ahead.',
            'phone.regex' => 'Use an Indonesian mobile number, e.g. 081234567890 or +6281234567890.',
            'employee_number.regex' => 'Use letters, numbers and dashes only, e.g. EMP-0042.',
            'machine_pin.regex' => 'The machine PIN is a number of up to 9 digits.',
            'machine_pin.unique' => 'Another employee already uses this PIN on the fingerprint machine.',
            'name.not_regex' => 'The name cannot start with = + - or @.',
            'position.not_regex' => 'The position cannot start with = + - or @.',
            'end_date.after_or_equal' => 'The last working day cannot be before the join date.',
        ]);

        $validated['phone'] = $validated['phone'] ?: null;
        $validated['machine_pin'] = $validated['machine_pin'] ?: null;
        $validated['end_date'] = $validated['end_date'] ?: null;

        // No "active" switch: the last working day alone decides whether someone still works
        // here. Clearing it re-activates them.
        Employee::updateOrCreate(['id' => $this->editingId], $validated);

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
        return $this->deletingId ? Employee::withCount(['attendances', 'punches'])->find($this->deletingId) : null;
    }

    /**
     * Employees with attendance history are never deleted (payroll, tax and audits need it).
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
            if (! $employee->attendances()->exists() && ! $employee->punches()->exists()) {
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

    private function resetForm(): void
    {
        $this->reset([
            'editingId', 'employee_number', 'machine_pin', 'name', 'email', 'phone', 'department_id', 'position',
            'employment_status', 'join_date', 'end_date', 'base_salary', 'ptkp_status',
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
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search name, number, PIN, email, position" maxlength="100" clearable />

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

    <flux:switch wire:model.live="showFormer" label="Show former employees" align="left" />

    <div wire:loading.class="opacity-50" wire:loading.attr="aria-busy" wire:target="search,department,status,showFormer,sort,gotoPage,nextPage,previousPage">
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
                            @endif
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
                            {{ $this->hasFilters ? 'No employees match these filters.' : 'No employees yet. Add the first one with "Add employee".' }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>

    @can('manage-hr')
    {{-- Add / edit form --}}
    <flux:modal name="employee-form" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? 'Edit employee' : 'Add employee' }}</flux:heading>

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

                <flux:select wire:model="employment_status" label="Employment status">
                    @foreach (\App\Models\Employee::STATUSES as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="base_salary" type="number" min="0" step="1000" label="Base salary (Rp per month)" />

                <flux:input wire:model="join_date" type="date" label="Join date" />
                <flux:input wire:model="end_date" type="date" label="Last working day" description="Leave empty while employed. Clear it to re-activate someone." />

                <flux:select wire:model="ptkp_status" label="PTKP tax status" description="Used for PPh 21 later">
                    @foreach (\App\Models\Employee::PTKP as $p)
                        <flux:select.option value="{{ $p }}">{{ $p }}</flux:select.option>
                    @endforeach
                </flux:select>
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
            @if (($this->deleting?->attendances_count + $this->deleting?->punches_count))
                <div>
                    <flux:heading size="lg">Deactivate {{ $this->deleting->name }}?</flux:heading>
                    <flux:text class="mt-2">
                        This employee has {{ $this->deleting->attendances_count }} attendance records and {{ $this->deleting->punches_count }} scans, so they can't be deleted.
                        Today becomes their last working day, and their history is kept for payroll and audits.
                    </flux:text>
                </div>
            @else
                <div>
                    <flux:heading size="lg">Delete this employee?</flux:heading>
                    <flux:text class="mt-2">They have no attendance history, so the record is removed permanently.</flux:text>
                </div>
            @endif
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="delete">{{ ($this->deleting?->attendances_count + $this->deleting?->punches_count) ? 'Deactivate' : 'Delete' }}</flux:button>
            </div>
        </div>
    </flux:modal>
    @endcan
</section>
