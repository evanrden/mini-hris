<?php

use App\Models\Department;
use App\Models\Employee;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Employees')] class extends Component {
    use WithPagination;

    // Filters live in the URL, so a filtered list can be bookmarked or shared.
    #[Url] public string $search = '';
    #[Url] public string $department = '';
    #[Url] public string $status = '';
    public string $sortBy = 'employee_number';
    public string $sortDirection = 'asc';

    // Form fields. $editingId is null when adding a new employee.
    public ?int $editingId = null;
    public string $employee_number = '';
    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public string $department_id = '';
    public string $position = '';
    public string $employment_status = 'permanent';
    public string $join_date = '';
    public string $base_salary = '';
    public string $ptkp_status = 'TK/0';
    public bool $is_active = true;

    public ?int $deletingId = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'department', 'status'])) {
            $this->resetPage();
        }
    }

    public function sort(string $column): void
    {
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
        return Employee::query()
            ->with('department')
            ->search($this->search)
            ->when($this->department, fn ($q) => $q->where('department_id', $this->department))
            ->when($this->status, fn ($q) => $q->where('employment_status', $this->status))
            ->orderBy($this->sortBy, $this->sortDirection)
            ->paginate(10);
    }

    #[Computed]
    public function departments()
    {
        return Department::orderBy('name')->get();
    }

    public function create(): void
    {
        $this->resetForm();
        $this->employee_number = Employee::nextNumber();
        $this->join_date = now()->toDateString();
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
        $this->base_salary = (string) $e->base_salary;
        $this->ptkp_status = $e->ptkp_status;
        $this->is_active = $e->is_active;

        Flux::modal('employee-form')->show();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'employee_number' => ['required', 'string', 'max:20', Rule::unique('employees')->ignore($this->editingId)],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('employees')->ignore($this->editingId)],
            'phone' => ['nullable', 'regex:/^08[0-9]{8,12}$/'],
            'department_id' => ['required', 'exists:departments,id'],
            'position' => ['required', 'string', 'max:100'],
            'employment_status' => ['required', Rule::in(array_keys(Employee::STATUSES))],
            'join_date' => ['required', 'date', 'before_or_equal:today'],
            'base_salary' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'ptkp_status' => ['required', Rule::in(Employee::PTKP)],
            'is_active' => ['boolean'],
        ], [
            'phone.regex' => 'Use an Indonesian mobile number, e.g. 081234567890.',
        ]);

        Employee::updateOrCreate(['id' => $this->editingId], $validated);

        Flux::modal('employee-form')->close();
        Flux::toast(variant: 'success', text: $this->editingId ? 'Employee updated.' : 'Employee added.');
        $this->resetForm();
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = $id;
        Flux::modal('confirm-delete')->show();
    }

    public function delete(): void
    {
        Employee::findOrFail($this->deletingId)->delete();
        $this->deletingId = null;

        Flux::modal('confirm-delete')->close();
        Flux::toast(variant: 'success', text: 'Employee deleted.');
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingId', 'employee_number', 'name', 'email', 'phone', 'department_id', 'position',
            'employment_status', 'join_date', 'base_salary', 'ptkp_status', 'is_active',
        ]);
        $this->resetValidation();
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Employees</flux:heading>
            <flux:text class="mt-1">{{ $this->employees->total() }} employees found</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">Add employee</flux:button>
    </div>

    <div class="grid gap-3 md:grid-cols-3">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search name, number, email, position" clearable />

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

    <flux:table :paginate="$this->employees">
        <flux:table.columns>
            <flux:table.column sortable :sorted="$sortBy === 'employee_number'" :direction="$sortDirection" wire:click="sort('employee_number')">No.</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'name'" :direction="$sortDirection" wire:click="sort('name')">Name</flux:table.column>
            <flux:table.column>Department</flux:table.column>
            <flux:table.column>Position</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'join_date'" :direction="$sortDirection" wire:click="sort('join_date')">Joined</flux:table.column>
            <flux:table.column align="end" sortable :sorted="$sortBy === 'base_salary'" :direction="$sortDirection" wire:click="sort('base_salary')">Base salary</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->employees as $e)
                <flux:table.row :key="$e->id">
                    <flux:table.cell class="font-mono text-xs">{{ $e->employee_number }}</flux:table.cell>
                    <flux:table.cell>
                        <div class="font-medium text-zinc-800 dark:text-white">{{ $e->name }}</div>
                        <div class="text-xs text-zinc-500">{{ $e->email }}</div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $e->department->name }}</flux:table.cell>
                    <flux:table.cell>{{ $e->position }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" inset="top bottom" :color="match ($e->employment_status) { 'permanent' => 'green', 'contract' => 'blue', default => 'amber' }">
                            {{ \App\Models\Employee::STATUSES[$e->employment_status] }}
                        </flux:badge>
                        @unless ($e->is_active)
                            <flux:badge size="sm" inset="top bottom" color="zinc">Inactive</flux:badge>
                        @endunless
                    </flux:table.cell>
                    <flux:table.cell>{{ $e->join_date->format('d M Y') }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">Rp {{ number_format($e->base_salary, 0, ',', '.') }}</flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $e->id }})" aria-label="Edit {{ $e->name }}" />
                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="confirmDelete({{ $e->id }})" aria-label="Delete {{ $e->name }}" />
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="8" class="py-10 text-center text-zinc-500">No employees match these filters.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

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
                <flux:input wire:model="join_date" type="date" label="Join date" />

                <flux:input wire:model="base_salary" type="number" min="0" step="1000" label="Base salary (Rp per month)" />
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

    {{-- Delete confirmation --}}
    <flux:modal name="confirm-delete" class="min-w-[22rem]">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Delete this employee?</flux:heading>
                <flux:text class="mt-2">This removes the employee record permanently.</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="delete">Delete</flux:button>
            </div>
        </div>
    </flux:modal>
</section>
