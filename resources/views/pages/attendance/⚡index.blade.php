<?php

use App\Models\Attendance;
use App\Models\Employee;
use App\Services\AttendanceClock;
use App\Services\AttendanceSpreadsheet;
use App\Services\AttendanceStats;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Title('Attendance')] class extends Component {
    use WithFileUploads {
        _startUpload as private startUploadFromTrait;
        _finishUpload as private finishUploadFromTrait;
    }
    use WithPagination;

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

    /**
     * File uploads are only for HR. Livewire's own upload steps check nothing, so without this a
     * viewer (the public demo login) could store files of up to 5 MB on the server.
     */
    #[Renderless]
    public function _startUpload($name, $fileInfo, $isMultiple)
    {
        $this->authorize('manage-hr');
        $this->startUploadFromTrait($name, $fileInfo, $isMultiple);
    }

    public function _finishUpload($name, $tmpPath, $isMultiple, $append = true)
    {
        $this->authorize('manage-hr');
        $this->finishUploadFromTrait($name, $tmpPath, $isMultiple, $append);
    }

    public function updatingFile(): void
    {
        $this->authorize('manage-hr');
    }

    /** The date comes from the URL, so it can be anything. Fall back to today if it's not a real past date. */
    public function updatedDate(): void
    {
        $this->date = $this->normaliseDate($this->date);
        $this->resetPage();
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
        return Attendance::with(['employee.department', 'punches:id,attendance_id,punched_at,is_used'])
            ->where('date', $this->date)      // plain Y-m-d, so the date index is used
            ->orderBy('clock_in')
            ->orderBy('id')
            ->paginate(50);                   // an estate can have 1,000+ people a day
    }

    #[Computed]
    public function stats(): array
    {
        // Same numbers as the dashboard: both come from AttendanceStats.
        return app(AttendanceStats::class)->forDay($this->day);
    }

    private function chosenEmployee(): ?Employee
    {
        $this->validate(
            ['employee_id' => ['required', 'integer', Rule::exists('employees', 'id')]],
            ['employee_id.required' => 'Choose an employee first.', 'employee_id.exists' => 'Choose an employee from the list.'],
        );

        $employee = Employee::find($this->employee_id);

        if (! $employee->isEmployedOn(today())) {
            $this->addError('employee_id', 'This employee is not employed today (check the join date and last working day).');

            return null;
        }

        return $employee;
    }

    public function clockIn(AttendanceClock $clock): void
    {
        $this->authorize('manage-hr');

        if (! $employee = $this->chosenEmployee()) {
            return;
        }

        [$row, $clockedIn] = $clock->clockIn($employee);

        if (! $clockedIn) {
            Flux::toast(variant: 'warning', text: 'Already clocked in at '.$row->clock_in->format('H:i').'.');

            return;
        }

        Flux::toast(variant: 'success', text: $row->isLate()
            ? "{$employee->name} clocked in at {$row->clock_in->format('H:i')}, {$row->minutesLate()} min late."
            : "{$employee->name} clocked in at {$row->clock_in->format('H:i')}.");

        $this->reset('employee_id');
    }

    public function clockOut(AttendanceClock $clock): void
    {
        $this->authorize('manage-hr');

        if (! $employee = $this->chosenEmployee()) {
            return;
        }

        [$status, $row, $previous] = $clock->clockOut($employee);

        match ($status) {
            'not_clocked_in' => Flux::toast(variant: 'warning', text: 'This employee has not clocked in today.'),
            'already' => Flux::toast(variant: 'warning', text: 'HR already set the clock out for today ('.$row?->clock_out?->format('H:i').'). Change it with an import if it is wrong.'),
            'ok' => Flux::toast(variant: 'success', text: $previous && $previous !== $row?->clock_out?->format('H:i')
                ? "{$employee->name}'s clock out changed from {$previous} to {$row?->clock_out?->format('H:i')}. {$row?->hoursWorked()} hours today."
                : "{$employee->name} clocked out. {$row?->hoursWorked()} hours today."),
        };

        if ($status === 'ok') {
            $this->reset('employee_id');
        }
    }

    public function openImport(): void
    {
        $this->authorize('manage-hr');

        $this->reset(['file', 'preview', 'importResult', 'skipExisting']);
        $this->resetValidation();
        Flux::modal('import-attendance')->show();
    }

    /** Step 1: check the uploaded file and show what would happen. Nothing is saved yet. */
    public function analyzeImport(AttendanceSpreadsheet $sheet): void
    {
        $this->authorize('manage-hr');

        try {
            $this->validate(
                // Only the name is checked here; AttendanceSpreadsheet checks the real content
                // (a renamed photo or PDF is still rejected there).
                ['file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv,txt,dat']],
                ['file.extensions' => 'Upload an Excel (.xlsx), CSV or fingerprint log (.txt, .dat) file.'],
            );
        } catch (ValidationException $e) {
            // A rejected upload is still personal data sitting on disk: remove it.
            if ($this->file instanceof TemporaryUploadedFile) {
                $this->file->delete();
            }
            $this->reset('file');
            throw $e;
        }

        $analysis = $sheet->analyze($this->file->getRealPath());

        $this->importResult = null;
        $this->preview = [
            'name' => mb_scrub($this->file->getClientOriginalName()),
            'hash' => $analysis['hash'],
            'new' => $analysis['new'],
            'replace' => $analysis['replace'],
            'errors' => $analysis['errors'],
            'from' => $analysis['from'],
            'to' => $analysis['to'],
            'layout' => $analysis['layout'],
            'scans' => $analysis['scans'],
            'known_scans' => $analysis['known_scans'],
            'unused_scans' => $analysis['unused_scans'],
            'duplicate_scans' => $analysis['duplicate_scans'],
            'stored_scans' => $analysis['stored_scans'],
            // Only what the preview shows; the raw scans stay out of the page state.
            'sample' => array_map(fn (array $r) => array_diff_key($r, ['punches' => true]), array_slice($analysis['rows'], 0, 5)),
        ];
    }

    /** How many rows the Save button will really write, given the "keep existing" choice. */
    #[Computed]
    public function rowsToSave(): int
    {
        return $this->preview ? $this->preview['new'] + ($this->skipExisting ? 0 : $this->preview['replace']) : 0;
    }

    /** Step 2: save. The file is checked again on the server, so the preview can't be tampered with. */
    public function confirmImport(AttendanceSpreadsheet $sheet): void
    {
        $this->authorize('manage-hr');

        if (! $this->preview) {
            return;
        }

        // The temporary upload can expire, and a file must be exactly the one that was previewed.
        $path = $this->file?->getRealPath();
        if (! $path || ! is_file($path) || hash_file('sha256', $path) !== $this->preview['hash']) {
            $this->cancelImport();
            $this->addError('file', 'The uploaded file is no longer available. Please upload it again.');

            return;
        }

        $analysis = $sheet->analyze($path);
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
        if ($this->file instanceof TemporaryUploadedFile) {
            $this->file->delete();
        }
        $this->reset(['file', 'preview', 'skipExisting']);
    }

    /** "Choose another file": also clear the result of an earlier import. */
    public function restartImport(): void
    {
        $this->cancelImport();
        $this->reset('importResult');
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Attendance</flux:heading>
            <flux:text class="mt-1">
                {{ $this->day->translatedFormat('l, d F Y') }}
                @unless ($this->stats['is_working_day'])
                    <flux:badge size="sm" color="zinc" class="ml-1">Day off</flux:badge>
                @endunless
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
                    <flux:menu.item icon="calendar" :href="route('attendance.export', ['from' => $date, 'to' => $date, 'date' => $date])">This day</flux:menu.item>
                    <flux:menu.item icon="calendar-days" :href="route('attendance.export', ['from' => $this->day->startOfMonth()->toDateString(), 'to' => $this->day->endOfMonth()->min(today())->toDateString(), 'date' => $date])">This month</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
            @can('manage-hr')
                <flux:button icon="arrow-up-tray" wire:click="openImport">Import</flux:button>
            @endcan
        </div>
    </div>

    @if (session('export_error'))
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="'Export failed: '.session('export_error')" />
    @endif

    <div class="grid grid-cols-2 gap-3 md:grid-cols-4" wire:loading.class="opacity-50" wire:loading.attr="aria-busy" wire:target="date">
        @foreach ([
            ['Present', $this->stats['present'], 'text-zinc-800 dark:text-white'],
            ['Late', $this->stats['late'], 'text-red-600 dark:text-red-400'],
            [$this->isToday ? 'Still working' : 'No clock out', $this->stats['working'], 'text-blue-600 dark:text-blue-400'],
            [$this->stats['is_working_day'] ? 'Absent' : 'Absent (day off)', $this->stats['is_working_day'] ? $this->stats['absent'] : '–', 'text-zinc-500'],
        ] as [$label, $value, $color])
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text>{{ $label }}</flux:text>
                <div class="mt-1 text-2xl font-semibold tabular-nums {{ $color }}">{{ $value }}</div>
            </div>
        @endforeach
    </div>

    @if ($this->isToday && auth()->user()->can('manage-hr'))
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

    <div wire:loading.class="opacity-50" wire:loading.attr="aria-busy" wire:target="date">
        <flux:table :paginate="$this->attendances">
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
                            @if ($a->punches->isNotEmpty())
                                <flux:tooltip :content="'Scans: '.$a->punches->map(fn ($p) => $p->punched_at->format('H:i:s').($p->is_used ? '' : ' (not used)'))->join(', ')">
                                    <flux:badge size="sm" color="zinc" inset="top bottom" icon="finger-print">{{ $a->punches->count() }} {{ $a->punches->count() === 1 ? 'scan' : 'scans' }}</flux:badge>
                                </flux:tooltip>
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

    @can('manage-hr')
    {{-- Import from Excel/CSV, e.g. a fingerprint machine export. Two steps: check, then save. --}}
    <flux:modal name="import-attendance" class="w-full max-w-xl" wire:close="cancelImport">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Import attendance</flux:heading>
                <flux:text class="mt-2">
                    Two kinds of file work, and you'll see a preview before anything is saved:
                </flux:text>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-300">
                    <li><strong>One row per day</strong>: Employee number, Date, Clock in, Clock out (optional).
                        <flux:link :href="route('attendance.template')">Template (.xlsx)</flux:link></li>
                    <li><strong>A fingerprint machine log</strong>, one row per scan (ZKTeco attlog.dat, BioTime, Fingerspot).
                        The first scan of the day is the clock in and the last one the clock out.
                        <flux:link :href="route('attendance.sample-scans')">Sample log (.txt)</flux:link></li>
                </ul>
            </div>

            @if (! $preview)
                <form wire:submit="analyzeImport" class="space-y-4">
                    <flux:input type="file" wire:model="file" accept=".xlsx,.csv,.txt,.dat" label="File" />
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
                        @if ($preview['layout'] === 'scans')
                            <flux:text class="mt-1 text-xs">
                                Fingerprint log: {{ $preview['scans'] }} {{ $preview['scans'] === 1 ? 'scan' : 'scans' }} become {{ $preview['new'] + $preview['replace'] }} attendance {{ ($preview['new'] + $preview['replace']) === 1 ? 'day' : 'days' }}{{ $preview['stored_scans'] ? ', together with '.$preview['stored_scans'].' '.($preview['stored_scans'] === 1 ? 'scan' : 'scans').' already saved for those days (clock in/out in the app or an earlier upload)' : '' }}.
                                @if ($preview['unused_scans'])
                                    {{ $preview['unused_scans'] }} {{ $preview['unused_scans'] === 1 ? 'scan is' : 'scans are' }} not the first or last of the day (double taps, breaks) and {{ $preview['unused_scans'] === 1 ? 'is' : 'are' }} kept as raw data.
                                @endif
                                @if ($preview['duplicate_scans'])
                                    {{ $preview['duplicate_scans'] }} repeated {{ $preview['duplicate_scans'] === 1 ? 'line' : 'lines' }} in the file counted once.
                                @endif
                                @if ($preview['known_scans'])
                                    {{ $preview['known_scans'] }} {{ $preview['known_scans'] === 1 ? 'scan was' : 'scans were' }} already imported.
                                @endif
                            </flux:text>
                        @endif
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

                    @if ($preview['sample'])
                        <div class="text-sm">
                            <div class="font-medium">
                                Dates in this file:
                                {{ \Carbon\CarbonImmutable::parse($preview['from'])->translatedFormat('d M Y') }}
                                @if ($preview['from'] !== $preview['to'])
                                    &ndash; {{ \Carbon\CarbonImmutable::parse($preview['to'])->translatedFormat('d M Y') }}
                                @endif
                            </div>
                            <flux:text class="mt-1 text-xs">Check that these dates look right. Dates are read as day/month/year.</flux:text>
                            <table class="mt-2 w-full text-left text-xs">
                                <thead class="text-zinc-500">
                                    <tr><th class="py-1 font-medium">Row</th><th class="font-medium">Employee</th><th class="font-medium">Date</th><th class="font-medium">In</th><th class="font-medium">Out</th></tr>
                                </thead>
                                <tbody class="tabular-nums">
                                    @foreach ($preview['sample'] as $r)
                                        <tr class="border-t border-zinc-100 dark:border-zinc-700">
                                            <td class="py-1 text-zinc-500">{{ $r['row'] }}</td>
                                            <td class="font-mono">{{ $r['employee_number'] }}</td>
                                            <td>{{ \Carbon\CarbonImmutable::parse($r['date'])->translatedFormat('D, d M Y') }}</td>
                                            <td>{{ substr($r['clock_in'], 0, 5) }}</td>
                                            <td>{{ $r['clock_out'] ? substr($r['clock_out'], 0, 5) : '–' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    @if ($preview['replace'])
                        <flux:checkbox wire:model.live="skipExisting" label="Keep existing records (don't change the times of the {{ $preview['replace'] }} that already exist; a machine file's scans are still saved as raw data)" />
                    @endif

                    <div class="flex justify-end gap-2">
                        <flux:button variant="ghost" wire:click="restartImport">Choose another file</flux:button>
                        <flux:button variant="primary" wire:click="confirmImport" :disabled="$this->rowsToSave === 0" wire:loading.attr="disabled" wire:target="confirmImport">
                            Save {{ $this->rowsToSave }} {{ $this->rowsToSave === 1 ? 'row' : 'rows' }}
                        </flux:button>
                    </div>
                </div>
            @endif

            @if ($importResult)
                <flux:callout variant="success" icon="check-circle">
                    {{ $importResult['created'] }} new, {{ $importResult['updated'] }} replaced{{ $importResult['skipped'] ? ', '.$importResult['skipped'].' kept as they were' : '' }}{{ $importResult['errors'] ? ', '.$importResult['errors'].' '.\Illuminate\Support\Str::plural('row', $importResult['errors']).' with errors skipped' : '' }}.{{ $importResult['scans'] ? ' '.$importResult['scans'].' new '.\Illuminate\Support\Str::plural('scan', $importResult['scans']).' saved.' : '' }}
                </flux:callout>
            @endif
        </div>
    </flux:modal>
    @endcan
</section>
