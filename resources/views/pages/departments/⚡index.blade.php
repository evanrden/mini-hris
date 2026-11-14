<?php

use App\Models\Department;
use Flux\Flux;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Illuminate\Support\Str;
use Livewire\Component;

new #[Title('Departments')] class extends Component {
    #[Locked] public ?int $editingId = null;
    public string $code = '';
    public string $name = '';

    #[Computed]
    public function departments()
    {
        // Current staff only, matching the employee list the number links to.
        return Department::withCount(['employees' => fn ($q) => $q->current()])->orderBy('name')->get();
    }

    public function create(): void
    {
        $this->authorize('manage-hr');

        $this->reset(['editingId', 'code', 'name']);
        $this->resetValidation();
        Flux::modal('department-form')->show();
    }

    public function edit(int $id): void
    {
        $this->authorize('manage-hr');

        $d = Department::findOrFail($id);
        $this->editingId = $d->id;
        $this->code = $d->code;
        $this->name = $d->name;
        $this->resetValidation();
        Flux::modal('department-form')->show();
    }

    public function save(): void
    {
        $this->authorize('manage-hr');

        $this->code = strtoupper(trim($this->code));
        $this->name = trim($this->name);

        $validated = $this->validate([
            'code' => ['required', 'alpha_num', 'max:10', Rule::unique('departments')->ignore($this->editingId)],
            'name' => ['required', 'string', 'max:255', 'not_regex:/^[=+\-@]/'],
        ], [
            'name.not_regex' => 'The name cannot start with = + - or @.',
        ]);

        Department::updateOrCreate(['id' => $this->editingId], $validated);

        Flux::modal('department-form')->close();
        Flux::toast(variant: 'success', text: $this->editingId ? 'Department updated.' : 'Department added.');
        $this->reset(['editingId', 'code', 'name']);
    }

    public function delete(int $id): void
    {
        $this->authorize('manage-hr');

        $d = Department::withCount('employees')->findOrFail($id);

        // A department with people in it can't be deleted. Former employees count too: their
        // history (attendance, later payroll) still points to this department.
        if ($d->employees_count > 0) {
            $current = $d->employees()->current()->count();
            $former = $d->employees_count - $current;
            Flux::toast(variant: 'danger', text: $current > 0
                ? "{$d->name} still has {$current} current ".Str::plural('employee', $current).'. Move them to another department first.'
                : "{$d->name} still has {$former} former ".Str::plural('employee', $former).' on record. Their history has to stay, so the department can\'t be deleted.');

            return;
        }

        // The database also refuses (foreign key), in case someone was added in the meantime.
        try {
            $d->delete();
        } catch (QueryException) {
            Flux::toast(variant: 'danger', text: "{$d->name} still has employees.");

            return;
        }

        Flux::toast(variant: 'success', text: 'Department deleted.');
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Departments</flux:heading>
            <flux:text class="mt-1">{{ $this->departments->count() }} departments</flux:text>
        </div>
        @can('manage-hr')
            <flux:button variant="primary" icon="plus" wire:click="create">Add department</flux:button>
        @endcan
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Code</flux:table.column>
            <flux:table.column>Name</flux:table.column>
            <flux:table.column align="end">Employees</flux:table.column>
            <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->departments as $d)
                <flux:table.row :key="$d->id">
                    <flux:table.cell class="font-mono text-xs">{{ $d->code }}</flux:table.cell>
                    <flux:table.cell class="font-medium">{{ $d->name }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">
                        <flux:link :href="route('employees.index', ['department' => $d->id])" wire:navigate>{{ $d->employees_count }}</flux:link>
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        @can('manage-hr')
                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $d->id }})" aria-label="Edit {{ $d->name }}" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $d->id }})" wire:confirm="Delete {{ $d->name }}?" aria-label="Delete {{ $d->name }}" />
                        @endcan
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="py-10 text-center text-zinc-500">No departments yet. Add the first one with "Add department".</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    @can('manage-hr')
    <flux:modal name="department-form" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? 'Edit department' : 'Add department' }}</flux:heading>
            <flux:input wire:model="code" label="Code" placeholder="HR" />
            <flux:input wire:model="name" label="Name" placeholder="Human Resources" />
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>
    </flux:modal>
    @endcan
</section>
