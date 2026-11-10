<?php

use App\Models\Attendance;
use App\Models\Employee;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Attendance')] class extends Component {
    #[Url] public string $date = '';
    public string $employee_id = '';

    public function mount(): void
    {
        $this->date = $this->date ?: today()->toDateString();
    }

    /** Clock in/out only makes sense for today. Past days are view-only. */
    #[Computed]
    public function isToday(): bool
    {
        return Carbon::parse($this->date)->isToday();
    }

    #[Computed]
    public function employees()
    {
        return Employee::where('is_active', true)->orderBy('name')->get(['id', 'name', 'employee_number']);
    }

    #[Computed]
    public function attendances()
    {
        return Attendance::with('employee.department')
            ->whereDate('date', $this->date)
            ->orderBy('clock_in')
            ->get();
    }

    #[Computed]
    public function stats(): array
    {
        $rows = $this->attendances;

        return [
            'present' => $rows->count(),
            'late' => $rows->filter->isLate()->count(),
            'working' => $rows->whereNull('clock_out')->count(),
            'absent' => max(0, $this->employees->count() - $rows->count()),
        ];
    }

    public function clockIn(): void
    {
        $this->validate(['employee_id' => ['required', 'exists:employees,id']], ['employee_id.required' => 'Choose an employee first.']);

        $existing = Attendance::where('employee_id', $this->employee_id)->whereDate('date', today())->first();

        if ($existing) {
            Flux::toast(variant: 'warning', text: 'Already clocked in at '.$existing->clock_in->format('H:i').'.');

            return;
        }

        $row = Attendance::create([
            'employee_id' => $this->employee_id,
            'date' => today()->toDateString(),
            'clock_in' => now(),
        ]);

        $name = $row->employee->name;
        Flux::toast(variant: 'success', text: $row->isLate()
            ? "{$name} clocked in at {$row->clock_in->format('H:i')}, {$row->minutesLate()} min late."
            : "{$name} clocked in at {$row->clock_in->format('H:i')}.");

        $this->reset('employee_id');
    }

    public function clockOut(): void
    {
        $this->validate(['employee_id' => ['required', 'exists:employees,id']], ['employee_id.required' => 'Choose an employee first.']);

        $row = Attendance::where('employee_id', $this->employee_id)->whereDate('date', today())->first();

        if (! $row) {
            Flux::toast(variant: 'warning', text: 'This employee has not clocked in today.');

            return;
        }

        if ($row->clock_out) {
            Flux::toast(variant: 'warning', text: 'Already clocked out at '.$row->clock_out->format('H:i').'.');

            return;
        }

        $row->update(['clock_out' => now()]);
        Flux::toast(variant: 'success', text: "{$row->employee->name} clocked out. {$row->hoursWorked()} hours today.");

        $this->reset('employee_id');
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Attendance</flux:heading>
            <flux:text class="mt-1">
                {{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('l, d F Y') }}
                &middot; office hours {{ config('hris.work_start') }}&ndash;{{ config('hris.work_end') }}
            </flux:text>
        </div>
        <div class="w-48">
            <flux:input wire:model.live="date" type="date" :max="today()->toDateString()" aria-label="Date" />
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        @foreach ([
            ['Present', $this->stats['present'], 'text-zinc-800 dark:text-white'],
            ['Late', $this->stats['late'], 'text-red-600 dark:text-red-400'],
            ['Still working', $this->stats['working'], 'text-blue-600 dark:text-blue-400'],
            ['Absent', $this->stats['absent'], 'text-zinc-500'],
        ] as [$label, $value, $color])
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text>{{ $label }}</flux:text>
                <div class="mt-1 text-2xl font-semibold tabular-nums {{ $color }}">{{ $value }}</div>
            </div>
        @endforeach
    </div>

    @if ($this->isToday)
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-64 flex-1">
                    <flux:select wire:model="employee_id" label="Employee" placeholder="Choose an employee">
                        @foreach ($this->employees as $e)
                            <flux:select.option value="{{ $e->id }}">{{ $e->name }} ({{ $e->employee_number }})</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:button variant="primary" icon="arrow-right-end-on-rectangle" wire:click="clockIn">Clock in</flux:button>
                <flux:button icon="arrow-right-start-on-rectangle" wire:click="clockOut">Clock out</flux:button>
            </div>
            <flux:error name="employee_id" class="mt-2" />
        </div>
    @endif

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Employee</flux:table.column>
            <flux:table.column>Department</flux:table.column>
            <flux:table.column>Clock in</flux:table.column>
            <flux:table.column>Clock out</flux:table.column>
            <flux:table.column align="end">Hours</flux:table.column>
            <flux:table.column>Status</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->attendances as $a)
                <flux:table.row :key="$a->id">
                    <flux:table.cell>
                        <div class="font-medium text-zinc-800 dark:text-white">{{ $a->employee->name }}</div>
                        <div class="font-mono text-xs text-zinc-500">{{ $a->employee->employee_number }}</div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $a->employee->department->name }}</flux:table.cell>
                    <flux:table.cell class="tabular-nums {{ $a->isLate() ? 'font-medium text-red-600 dark:text-red-400' : '' }}">{{ $a->clock_in->format('H:i') }}</flux:table.cell>
                    <flux:table.cell class="tabular-nums">{{ $a->clock_out?->format('H:i') ?? '–' }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $a->hoursWorked() ?? '–' }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($a->isLate())
                            <flux:badge size="sm" color="red" inset="top bottom">Late {{ $a->minutesLate() }} min</flux:badge>
                        @else
                            <flux:badge size="sm" color="green" inset="top bottom">On time</flux:badge>
                        @endif
                        @if (! $a->clock_out)
                            <flux:badge size="sm" color="blue" inset="top bottom">{{ $this->isToday ? 'Working' : 'No clock out' }}</flux:badge>
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="py-10 text-center text-zinc-500">Nobody has clocked in on this day.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
