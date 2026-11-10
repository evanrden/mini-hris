<?php

use App\Models\Department;
use App\Models\Employee;
use Flux\Flux;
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
    #[Url] public bool $showInactive = false;
    public string $sortBy = 'employee_number';
    public string $sortDirection = 'asc';

    // Form fields. $editingId is null when adding a new employee.
    // #[Locked]: Livewire public properties can be changed from the browser; locking the id
    // stops someone from "editing" employee 5 while the form says they are adding a new one.
    #[Locked] public ?int $editingId = null;
    public string $employee_number = '';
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
    public bool $is_active = true;

    #[Locked] public ?int $deletingId = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'department', 'status', 'showInactive'])) {
            $this->resetPage();
        }
    }

    public function sort(string $column): void
    {
        if (! in_array($column, self::SORTABLE, true)) {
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
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        return Employee::query()
            ->with('department')
            ->withCount('attendances')
            ->search(mb_substr($this->search, 0, 100))
            ->when(! $this->showInactive, fn ($q) => $q->where('is_active', true))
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
        $this->resetForm();
        $this->employee_number = Employee::nextNumber();
        $this->join_date = today()->toDateString();
        Flux::modal('employee-form')->show();
    }

    public function edit(int $id): void
    {
        $this->resetForm();
        $e = Employee::findOrFail($id);

        $this->editingId = $e->id;
        $this->employee_number = $e->employee_number;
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
        $this->is_active = $e->is_active;

        Flux::modal('employee-form')->show();
    }

    public function save(): void
    {
        // Clean the input first, so "emp-0012 " and "Andi@Mail.com" are stored consistently.
        $this->employee_number = strtoupper(trim($this->employee_number));
        $this->email = strtolower(trim($this->email));
        $this->name = trim($this->name);
        $this->position = trim($this->position);
        $this->phone = $this->normalisePhone($this->phone);

        $validated = $this->validate([
            'employee_number' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique('employees')->ignore($this->editingId)],
            'name' => ['required', 'string', 'max:255', self::NO_FORMULA],
            'email' => ['required', 'email', 'max:255', Rule::unique('employees')->ignore($this->editingId)],
            'phone' => ['nullable', 'regex:/^08[0-9]{8,12}$/'],
            'department_id' => ['required', 'exists:departments,id'],
            'position' => ['required', 'string', 'max:100', self::NO_FORMULA],
            'employment_status' => ['required', Rule::in(array_keys(Employee::STATUSES))],
            'join_date' => ['required', 'date', 'before_or_equal:today'],
            'end_date' => ['nullable', 'date', 'after_or_equal:join_date'],
            'base_salary' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'ptkp_status' => ['required', Rule::in(Employee::PTKP)],
            'is_active' => ['boolean'],
        ], [
            'phone.regex' => 'Use an Indonesian mobile number, e.g. 081234567890 or +6281234567890.',
            'employee_number.regex' => 'Use letters, numbers and dashes only, e.g. EMP-0042.',
            'name.not_regex' => 'The name cannot start with = + - or @.',
            'position.not_regex' => 'The position cannot start with = + - or @.',
            'end_date.after_or_equal' => 'The last working day cannot be before the join date.',
        ]);

        $validated['phone'] = $validated['phone'] ?: null;
        $validated['end_date'] = $validated['end_date'] ?: null;

        // Someone whose last working day has passed is no longer active.
        if ($validated['end_date'] && $validated['end_date'] < today()->toDateString()) {
            $validated['is_active'] = false;
        }

        Employee::updateOrCreate(['id' => $this->editingId], $validated);

        Flux::modal('employee-form')->close();
        Flux::toast(variant: 'success', text: $this->editingId ? 'Employee updated.' : 'Employee added.');
        $this->resetForm();
    }

    /** 0812..., 62812... and +62812... all become 0812... */
    private function normalisePhone(string $phone): string
    {
        $digits = preg_replace('/[\s().-]/', '', $phone);

        return preg_replace('/^(\+?62)(8\d+)$/', '0$2', $digits);
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = Employee::findOrFail($id)->id;
        Flux::modal('confirm-delete')->show();
    }

    #[Computed]
    public function deleting(): ?Employee
    {
        return $this->deletingId ? Employee::withCount('attendances')->find($this->deletingId) : null;
    }

    /**
     * Employees with attendance history are never deleted (payroll, tax and audits need it).
     * They are deactivated with today as their last working day instead.
     */
    public function delete(): void
    {
        $employee = $this->deleting;
        if (! $employee) {
            return;
        }

        if ($employee->attendances_count > 0) {
            $employee->update([
                'is_active' => false,
                'end_date' => $employee->end_date ?? today()->toDateString(),
            ]);
            Flux::toast(variant: 'success', text: "{$employee->name} was deactivated. Their history is kept.");
        } else {
            $employee->delete();
            Flux::toast(variant: 'success', text: 'Employee deleted.');
        }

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
            'editingId', 'employee_number', 'name', 'email', 'phone', 'department_id', 'position',
            'employment_status', 'join_date', 'end_date', 'base_salary', 'ptkp_status', 'is_active',
        ]);
        $this->resetValidation();
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Employees</flux:heading>
            <flux:text class="mt-1">{{ $this->employees->total() }} {{ $showInactive ? 'employees' : 'active employees' }} found</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">Add employee</flux:button>
    </div>

    <div class="grid gap-3 md:grid-cols-3">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search name, number, email, position" maxlength="100" clearable />

        <flux:select wire:model.live="department" placeholder="All departments">
            <flux:select.option value="">All departments</flux:select.option>
            @foreach ($this->departments as $d)
                <flux:select.option value="{{ $d->id }}">{{ $d->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="status" placeholder="All statuses">
            <flux:select.option value="">All statuses</flux:select.option>
            @foreach (\App\Models\Employee::STATUSES as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:switch wire:model.live="showInactive" label="Show inactive employees" align="left" />

    <div wire:loading.class="opacity-50" wire:target="search,department,status,showInactive,sort,gotoPage,nextPage,previousPage">
        <flux:table :paginate="$this->employees">
            <flux:table.columns>
                <flux:table.column sortable :sorted="$sortBy === 'employee_number'" :direction="$sortDirection" wire:click="sort('employee_number')">No.</flux:table.column>
                <flux:table.column sortable :sorted="$sortBy === 'name'" :direction="$sortDirection" wire:click="sort('name')">Name</flux:table.column>
                <flux:table.column class="hidden lg:table-cell">Department</flux:table.column>
                <flux:table.column class="hidden xl:table-cell">Position</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column class="hidden md:table-cell" sortable :sorted="$sortBy === 'join_date'" :direction="$sortDirection" wire:click="sort('join_date')">Joined</flux:table.column>
                <flux:table.column align="end" sortable :sorted="$sortBy === 'base_salary'" :direction="$sortDirection" wire:click="sort('base_salary')">Base salary</flux:table.column>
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
                            @unless ($e->is_active)
                                <flux:badge size="sm" inset="top bottom" color="zinc">Left {{ $e->end_date?->format('M Y') }}</flux:badge>
                            @endunless
                        </flux:table.cell>
                        <flux:table.cell class="hidden md:table-cell">{{ $e->join_date->format('d M Y') }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">Rp {{ number_format($e->base_salary, 0, ',', '.') }}</flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $e->id }})" aria-label="Edit {{ $e->name }}" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="confirmDelete({{ $e->id }})" aria-label="Remove {{ $e->name }}" />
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

    {{-- Add / edit form --}}
    <flux:modal name="employee-form" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? 'Edit employee' : 'Add employee' }}</flux:heading>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="employee_number" label="Employee number" />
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
                <flux:input wire:model="end_date" type="date" label="Last working day" description="Leave empty while still employed" />

                <flux:select wire:model="ptkp_status" label="PTKP tax status" description="Used for PPh 21 later">
                    @foreach (\App\Models\Employee::PTKP as $p)
                        <flux:select.option value="{{ $p }}">{{ $p }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <flux:switch wire:model="is_active" label="Active employee" />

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
            @if ($this->deleting?->attendances_count)
                <div>
                    <flux:heading size="lg">Deactivate {{ $this->deleting->name }}?</flux:heading>
                    <flux:text class="mt-2">
                        This employee has {{ $this->deleting->attendances_count }} attendance records, so they can't be deleted.
                        They will be marked inactive with today as their last working day, and their history is kept for payroll and audits.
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
                <flux:button variant="danger" wire:click="delete">{{ $this->deleting?->attendances_count ? 'Deactivate' : 'Delete' }}</flux:button>
            </div>
        </div>
    </flux:modal>
</section>
