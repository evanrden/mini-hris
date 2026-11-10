<?php

use App\Models\Attendance;
use App\Models\Employee;
use App\Services\AttendanceSpreadsheet;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Attendance')] class extends Component {
    use WithFileUploads;

    #[Url] public string $date = '';
    public string $employee_id = '';

    /** The uploaded Excel/CSV file, and the result of the last import. */
    public $file = null;
    public ?array $importResult = null;

    public function mount(): void
    {
        $this->date = $this->date ?: today()->toDateString();
    }

    public function openImport(): void
    {
        $this->reset(['file', 'importResult']);
        $this->resetValidation();
        Flux::modal('import-attendance')->show();
    }

    public function import(AttendanceSpreadsheet $sheet): void
    {
        $this->validate([
            'file' => ['required', 'file', 'max:5120', 'mimes:xlsx,csv,txt'],
        ], [
            'file.mimes' => 'Upload an Excel (.xlsx) or CSV file.',
        ]);

        $this->importResult = $sheet->import(
            $this->file->getRealPath(),
            $this->file->getClientOriginalExtension(),
        );

        $saved = $this->importResult['created'] + $this->importResult['updated'];
        $errors = count($this->importResult['errors']);

        Flux::toast(
            variant: $errors ? 'warning' : 'success',
            text: "{$saved} rows imported".($errors ? ", {$errors} rows skipped." : '.'),
        );

        $this->reset('file');
        unset($this->attendances, $this->stats);   // refresh the list below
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
        <div class="flex flex-wrap items-center gap-2">
            <div class="w-44">
                <flux:input wire:model.live="date" type="date" :max="today()->toDateString()" aria-label="Date" />
            </div>
            <flux:dropdown>
                <flux:button icon="arrow-down-tray" icon:trailing="chevron-down">Export</flux:button>
                <flux:menu>
                    <flux:menu.item icon="calendar" :href="route('attendance.export', ['from' => $date, 'to' => $date])">This day</flux:menu.item>
                    <flux:menu.item icon="calendar-days" :href="route('attendance.export', ['from' => \Illuminate\Support\Carbon::parse($date)->startOfMonth()->toDateString(), 'to' => \Illuminate\Support\Carbon::parse($date)->endOfMonth()->min(today())->toDateString()])">This month</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
            <flux:button icon="arrow-up-tray" wire:click="openImport">Import</flux:button>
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

    {{-- Import from Excel/CSV, e.g. a fingerprint machine export --}}
    <flux:modal name="import-attendance" class="w-full max-w-xl">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Import attendance</flux:heading>
                <flux:text class="mt-2">
                    Upload an Excel or CSV file, for example the export from a fingerprint machine.
                    Required columns: <strong>Employee number</strong>, <strong>Date</strong>, <strong>Clock in</strong>.
                    Clock out is optional. A row for an employee and date that already exists is overwritten.
                </flux:text>
                <flux:link :href="route('attendance.template')" class="mt-2 inline-block text-sm">Download the template (.xlsx)</flux:link>
            </div>

            <form wire:submit="import" class="space-y-4">
                <flux:input type="file" wire:model="file" accept=".xlsx,.csv" label="File" />
                <div wire:loading wire:target="file" class="text-sm text-zinc-500">Uploading&hellip;</div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">Close</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="file,import">Import</flux:button>
                </div>
            </form>

            @if ($importResult)
                <div class="rounded-lg border border-zinc-200 p-4 text-sm dark:border-zinc-700">
                    <div class="font-medium">
                        {{ $importResult['created'] }} new, {{ $importResult['updated'] }} updated,
                        <span class="{{ count($importResult['errors']) ? 'text-red-600 dark:text-red-400' : '' }}">{{ count($importResult['errors']) }} skipped</span>
                    </div>
                    @if (count($importResult['errors']))
                        <ul class="mt-3 max-h-56 space-y-1 overflow-y-auto">
                            @foreach ($importResult['errors'] as $err)
                                <li><span class="font-mono text-xs text-zinc-500">Row {{ $err['row'] }}</span> &middot; {{ $err['message'] }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
        </div>
    </flux:modal>
</section>
