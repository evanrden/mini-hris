<?php

use App\Models\Attendance;
use App\Models\Employee;
use App\Services\AttendanceSpreadsheet;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Attendance')] class extends Component {
    use WithFileUploads;

    #[Url] public string $date = '';
    public string $employee_id = '';

    /** Import: the uploaded file, the preview of what it will do, and the result after saving. */
    public $file = null;
    public bool $skipExisting = false;
    #[Locked] public ?array $preview = null;
    #[Locked] public ?array $importResult = null;

    public function mount(): void
    {
        $this->date = $this->normaliseDate($this->date);
    }

    /** The date comes from the URL, so it can be anything. Fall back to today if it's not a real past date. */
    public function updatedDate(): void
    {
        $this->date = $this->normaliseDate($this->date);
    }

    private function normaliseDate(?string $value): string
    {
        try {
            $d = CarbonImmutable::createFromFormat('!Y-m-d', (string) $value);
        } catch (\Throwable) {
            $d = null;
        }

        return ($d && $d->format('Y-m-d') === $value && ! $d->isFuture() ? $d : today())->toDateString();
    }

    #[Computed]
    public function day(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->date);
    }

    /** Clock in/out only makes sense for today. Past days are view-only. */
    #[Computed]
    public function isToday(): bool
    {
        return $this->day->isToday();
    }

    /** People who can clock in today: active, already joined, not past their last day. */
    #[Computed]
    public function employees()
    {
        return Employee::employedOn(today())->orderBy('name')->get(['id', 'name', 'employee_number']);
    }

    #[Computed]
    public function attendances()
    {
        return Attendance::with('employee.department')
            ->where('date', $this->date)      // plain Y-m-d, so the date index is used
            ->orderBy('clock_in')
            ->get();
    }

    #[Computed]
    public function stats(): array
    {
        $rows = $this->attendances;

        // Absent = people who were employed that day and have no attendance row.
        // New joiners and people who already left are not counted as absent.
        $absent = Employee::employedOn($this->day)
            ->whereDoesntHave('attendances', fn ($q) => $q->where('date', $this->date))
            ->count();

        return [
            'present' => $rows->count(),
            'late' => $rows->filter->isLate()->count(),
            'working' => $rows->whereNull('clock_out')->count(),
            'absent' => $absent,
        ];
    }

    private function chosenEmployee(): ?Employee
    {
        $this->validate(
            ['employee_id' => ['required', Rule::exists('employees', 'id')->where('is_active', true)]],
            ['employee_id.required' => 'Choose an employee first.', 'employee_id.exists' => 'This employee is not active.'],
        );

        $employee = Employee::find($this->employee_id);

        if (! $employee->isEmployedOn(today())) {
            $this->addError('employee_id', 'This employee is not employed today (check the join date and last working day).');

            return null;
        }

        return $employee;
    }

    public function clockIn(): void
    {
        if (! $employee = $this->chosenEmployee()) {
            return;
        }

        // createOrFirst: if two clicks or two tabs clock in at the same moment, the unique
        // (employee_id, date) index wins and we get the existing row instead of an error.
        $row = Attendance::createOrFirst(
            ['employee_id' => $employee->id, 'date' => today()->toDateString()],
            ['clock_in' => now()],
        );

        if (! $row->wasRecentlyCreated) {
            Flux::toast(variant: 'warning', text: 'Already clocked in at '.$row->clock_in->format('H:i').'.');

            return;
        }

        Flux::toast(variant: 'success', text: $row->isLate()
            ? "{$employee->name} clocked in at {$row->clock_in->format('H:i')}, {$row->minutesLate()} min late."
            : "{$employee->name} clocked in at {$row->clock_in->format('H:i')}.");

        $this->reset('employee_id');
    }

    public function clockOut(): void
    {
        if (! $employee = $this->chosenEmployee()) {
            return;
        }

        $row = Attendance::where('employee_id', $employee->id)->where('date', today()->toDateString())->first();

        if (! $row) {
            Flux::toast(variant: 'warning', text: 'This employee has not clocked in today.');

            return;
        }

        // Only set clock_out if it is still empty, so a double click can't move it.
        $updated = Attendance::whereKey($row->id)->whereNull('clock_out')->update(['clock_out' => now()]);

        if (! $updated) {
            Flux::toast(variant: 'warning', text: 'Already clocked out at '.$row->fresh()->clock_out->format('H:i').'.');

            return;
        }

        Flux::toast(variant: 'success', text: "{$employee->name} clocked out. {$row->fresh()->hoursWorked()} hours today.");
        $this->reset('employee_id');
    }

    public function openImport(): void
    {
        $this->reset(['file', 'preview', 'importResult', 'skipExisting']);
        $this->resetValidation();
        Flux::modal('import-attendance')->show();
    }

    /** Step 1: check the uploaded file and show what would happen. Nothing is saved yet. */
    public function analyzeImport(AttendanceSpreadsheet $sheet): void
    {
        $this->validate(
            ['file' => ['required', 'file', 'max:5120', 'mimes:xlsx,csv,txt']],
            ['file.mimes' => 'Upload an Excel (.xlsx) or CSV file.'],
        );

        $analysis = $sheet->analyze($this->file->getRealPath());

        $this->importResult = null;
        $this->preview = [
            'name' => $this->file->getClientOriginalName(),
            'new' => $analysis['new'],
            'replace' => $analysis['replace'],
            'errors' => $analysis['errors'],
            'sample' => array_slice($analysis['rows'], 0, 5),
        ];
    }

    /** Step 2: save. The file is checked again on the server, so the preview can't be tampered with. */
    public function confirmImport(AttendanceSpreadsheet $sheet): void
    {
        if (! $this->file || ! $this->preview) {
            return;
        }

        $analysis = $sheet->analyze($this->file->getRealPath());
        $result = $sheet->commit($analysis['rows'], $this->skipExisting);

        $this->importResult = $result + ['errors' => count($analysis['errors'])];
        $this->preview = null;

        $this->file->delete();   // attendance files are personal data; don't leave them in livewire-tmp
        $this->reset('file');

        Flux::toast(
            variant: 'success',
            text: ($result['created'] + $result['updated']).' rows saved'.($result['skipped'] ? ", {$result['skipped']} existing rows kept." : '.'),
        );

        unset($this->attendances, $this->stats);   // refresh the list below
    }

    public function cancelImport(): void
    {
        $this->file?->delete();
        $this->reset(['file', 'preview']);
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Attendance</flux:heading>
            <flux:text class="mt-1">
                {{ $this->day->translatedFormat('l, d F Y') }}
                &middot; office hours {{ config('hris.work_start') }}&ndash;{{ config('hris.work_end') }}
                @if (config('hris.late_tolerance_minutes'))
                    &middot; {{ config('hris.late_tolerance_minutes') }} min late tolerance
                @endif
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
                    <flux:menu.item icon="calendar-days" :href="route('attendance.export', ['from' => $this->day->startOfMonth()->toDateString(), 'to' => $this->day->endOfMonth()->min(today())->toDateString()])">This month</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
            <flux:button icon="arrow-up-tray" wire:click="openImport">Import</flux:button>
        </div>
    </div>

    @if (session('export_error'))
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="'Export failed: '.session('export_error')" />
    @endif

    <div class="grid grid-cols-2 gap-3 md:grid-cols-4" wire:loading.class="opacity-50" wire:target="date">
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

    <div wire:loading.class="opacity-50" wire:target="date">
        <flux:table>
            <flux:table.columns>
                <flux:table.column>Employee</flux:table.column>
                <flux:table.column class="hidden md:table-cell">Department</flux:table.column>
                <flux:table.column>Clock in</flux:table.column>
                <flux:table.column>Clock out</flux:table.column>
                <flux:table.column align="end" class="hidden sm:table-cell">Hours</flux:table.column>
                <flux:table.column>Status</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->attendances as $a)
                    <flux:table.row :key="$a->id">
                        <flux:table.cell>
                            <div class="font-medium text-zinc-800 dark:text-white">{{ $a->employee->name }}</div>
                            <div class="font-mono text-xs text-zinc-500">{{ $a->employee->employee_number }}</div>
                        </flux:table.cell>
                        <flux:table.cell class="hidden md:table-cell">{{ $a->employee->department->name }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums {{ $a->isLate() ? 'font-medium text-red-600 dark:text-red-400' : '' }}">{{ $a->clock_in->format('H:i') }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $a->clock_out?->format('H:i') ?? '–' }}</flux:table.cell>
                        <flux:table.cell align="end" class="hidden tabular-nums sm:table-cell">{{ $a->hoursWorked() ?? '–' }}</flux:table.cell>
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
    </div>

    {{-- Import from Excel/CSV, e.g. a fingerprint machine export. Two steps: check, then save. --}}
    <flux:modal name="import-attendance" class="w-full max-w-xl" wire:close="cancelImport">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Import attendance</flux:heading>
                <flux:text class="mt-2">
                    Upload an Excel or CSV file, for example the export from a fingerprint machine.
                    Required columns: <strong>Employee number</strong>, <strong>Date</strong>, <strong>Clock in</strong>.
                    Clock out is optional. You'll see a preview before anything is saved.
                </flux:text>
                <flux:link :href="route('attendance.template')" class="mt-2 inline-block text-sm">Download the template (.xlsx)</flux:link>
            </div>

            @if (! $preview)
                <form wire:submit="analyzeImport" class="space-y-4">
                    <flux:input type="file" wire:model="file" accept=".xlsx,.csv" label="File" />
                    <div wire:loading wire:target="file" class="text-sm text-zinc-500">Uploading&hellip;</div>

                    <div class="flex justify-end gap-2">
                        <flux:modal.close>
                            <flux:button variant="ghost">Close</flux:button>
                        </flux:modal.close>
                        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="file,analyzeImport">Check file</flux:button>
                    </div>
                </form>
            @else
                <div class="space-y-4">
                    <div class="rounded-lg border border-zinc-200 p-4 text-sm dark:border-zinc-700">
                        <div class="font-medium">{{ $preview['name'] }}</div>
                        <div class="mt-2 grid grid-cols-3 gap-2 text-center">
                            <div><div class="text-xl font-semibold tabular-nums text-green-600 dark:text-green-400">{{ $preview['new'] }}</div><div class="text-xs text-zinc-500">new</div></div>
                            <div><div class="text-xl font-semibold tabular-nums text-amber-600 dark:text-amber-400">{{ $preview['replace'] }}</div><div class="text-xs text-zinc-500">already exist</div></div>
                            <div><div class="text-xl font-semibold tabular-nums {{ count($preview['errors']) ? 'text-red-600 dark:text-red-400' : '' }}">{{ count($preview['errors']) }}</div><div class="text-xs text-zinc-500">with errors (skipped)</div></div>
                        </div>

                        @if (count($preview['errors']))
                            <ul class="mt-4 max-h-48 space-y-1 overflow-y-auto">
                                @foreach ($preview['errors'] as $err)
                                    <li><span class="font-mono text-xs text-zinc-500">Row {{ $err['row'] }}</span> &middot; {{ $err['message'] }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    @if ($preview['replace'])
                        <flux:checkbox wire:model="skipExisting" label="Keep existing records (don't replace the {{ $preview['replace'] }} that already exist)" />
                    @endif

                    <div class="flex justify-end gap-2">
                        <flux:button variant="ghost" wire:click="cancelImport">Choose another file</flux:button>
                        <flux:button variant="primary" wire:click="confirmImport" :disabled="($preview['new'] + $preview['replace']) === 0">
                            Save {{ $preview['new'] + $preview['replace'] }} rows
                        </flux:button>
                    </div>
                </div>
            @endif

            @if ($importResult)
                <flux:callout variant="success" icon="check-circle">
                    {{ $importResult['created'] }} new, {{ $importResult['updated'] }} replaced{{ $importResult['skipped'] ? ', '.$importResult['skipped'].' kept as they were' : '' }}{{ $importResult['errors'] ? ', '.$importResult['errors'].' rows with errors skipped' : '' }}.
                </flux:callout>
            @endif
        </div>
    </flux:modal>
</section>
