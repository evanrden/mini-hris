<?php

use App\Models\Department;
use App\Services\MonthlyRecap;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Monthly recap')] class extends Component {
    use WithPagination;

    #[Url] public string $month = '';        // YYYY-MM
    #[Url] public string $department = '';
    #[Url] public string $search = '';
    #[Url] public bool $showDays = false;    // the 1-31 grid of daily codes

    public function mount(): void
    {
        $this->month = $this->validMonth($this->month);
    }

    public function updated(string $property): void
    {
        if ($property === 'month') {
            $this->month = $this->validMonth($this->month);
        }
        if (in_array($property, ['month', 'department', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function shiftMonth(int $months): void
    {
        $this->month = $this->validMonth(CarbonImmutable::parse($this->month.'-01')->addMonthsNoOverflow($months <=> 0)->format('Y-m'));
        $this->resetPage();
    }

    /** A real YYYY-MM that is not in the future; anything else becomes this month. */
    private function validMonth(string $value): string
    {
        $ok = preg_match('/^(\d{4})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], 1, (int) $m[1])
            && (int) $m[1] >= 2000 && $value <= today()->format('Y-m');

        return $ok ? $value : today()->format('Y-m');
    }

    #[Computed]
    public function recap(): array
    {
        return app(MonthlyRecap::class)->forMonth(
            CarbonImmutable::parse($this->month.'-01'),
            ctype_digit($this->department) ? (int) $this->department : null,
            trim($this->search),
        );
    }

    #[Computed]
    public function rows(): LengthAwarePaginator
    {
        $rows = collect($this->recap['rows']);
        $page = $this->getPage();

        return new LengthAwarePaginator($rows->forPage($page, 50)->values(), $rows->count(), 50, $page);
    }

    #[Computed]
    public function departments()
    {
        return Department::orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function isCurrentMonth(): bool
    {
        return $this->month === today()->format('Y-m');
    }
}; ?>


<section class="w-full space-y-6">
    @php
        $r = $this->recap;
        $t = $r['totals'];
        // "!" so the code colours win over the table cell's own text colour.
        // "½C" = half a day of leave, worked the other half; "½A" = half leave, absent the other half.
        $codeColor = fn (string $c) => match (str_starts_with($c, '½') ? substr($c, strlen('½')) : $c) {
            'H' => 'text-green-700! dark:text-green-400!',
            'T' => 'font-semibold text-red-600! dark:text-red-400!',
            'A' => 'font-semibold text-zinc-900! bg-zinc-200! dark:bg-zinc-600! dark:text-white!',
            'L' => 'text-blue-600! dark:text-blue-400!',
            'C' => 'text-violet-700! bg-violet-50! dark:bg-violet-400/15! dark:text-violet-300!',
            'S' => 'text-amber-700! bg-amber-50! dark:bg-amber-400/15! dark:text-amber-300!',
            'I' => 'text-sky-700! bg-sky-50! dark:bg-sky-400/15! dark:text-sky-300!',
            default => 'text-zinc-400!',
        };
    @endphp
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Monthly recap</flux:heading>
            <flux:text class="mt-1">
                {{ $r['month']->translatedFormat('F Y') }} &middot; {{ \App\Services\MonthlyRecap::calendarWorkDays($r['month']) }} working days in the calendar
                &middot; {{ $r['until'] ? 'counted up to '.$r['until']->translatedFormat('d M Y') : 'nothing counted yet (today is the 1st)' }}
            </flux:text>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <flux:button icon="chevron-left" wire:click="shiftMonth(-1)" aria-label="Previous month" />
            <div class="w-40">
                <flux:input wire:model.live="month" type="month" :max="today()->format('Y-m')" aria-label="Month" />
            </div>
            <flux:button icon="chevron-right" wire:click="shiftMonth(1)" :disabled="$this->isCurrentMonth" aria-label="Next month" />
            <flux:button icon="arrow-down-tray" :href="route('attendance.recap.export', array_filter(['month' => $month, 'department' => ctype_digit($department) ? $department : null]))">Export Excel</flux:button>
        </div>
    </div>

    @if (session('export_error'))
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="'Export failed: '.session('export_error')" />
    @endif

    <div class="grid grid-cols-2 gap-3 md:grid-cols-5" wire:loading.class="opacity-50" wire:target="month,shiftMonth,department,search">
        @foreach ([
            ['Attendance rate', $t['rate'] === null ? '–' : $t['rate'].'%', 'text-zinc-800 dark:text-white'],
            ['Days present', $t['present'].' / '.$t['work_days'], 'text-green-700 dark:text-green-400'],
            ['Times late', $t['late_count'].' ('.$t['late_minutes'].' min)', 'text-red-600 dark:text-red-400'],
            ['Days absent', $t['absent'], 'text-zinc-500'],
            ['Leave / sick / permission', $t['leave'].' / '.$t['sick'].' / '.$t['permit'], 'text-violet-700 dark:text-violet-300'],
        ] as [$label, $value, $color])
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text>{{ $label }}</flux:text>
                <div class="mt-1 text-2xl font-semibold tabular-nums {{ $color }}">{{ $value }}</div>
            </div>
        @endforeach
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <div class="w-full sm:w-72">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search name, number or PIN" maxlength="100" clearable />
        </div>
        <div class="w-full sm:w-60">
            <flux:select wire:model.live="department" aria-label="Filter by department">
                <flux:select.option value="">All departments</flux:select.option>
                @foreach ($this->departments as $d)
                    <flux:select.option value="{{ $d->id }}">{{ $d->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <flux:switch wire:model.live="showDays" label="Show days (1-{{ count($r['days']) }})" align="left" />
    </div>

    <div class="overflow-x-auto" wire:loading.class="opacity-50" wire:target="month,shiftMonth,department,search,gotoPage,nextPage,previousPage">
        <flux:table :paginate="$this->rows">
            <flux:table.columns>
                <flux:table.column class="sticky left-0 z-10 bg-white dark:bg-zinc-800">Employee</flux:table.column>
                @if ($showDays)
                    @foreach ($r['days'] as $day)
                        <flux:table.column align="center" class="w-7 min-w-7 px-0! text-xs tabular-nums {{ $day['working'] ? '' : 'bg-zinc-50 text-zinc-400 dark:bg-white/5' }}">{{ $day['day'] }}</flux:table.column>
                    @endforeach
                @else
                    <flux:table.column class="hidden md:table-cell">Department</flux:table.column>
                @endif
                <flux:table.column align="end">Work days</flux:table.column>
                <flux:table.column align="end">Present</flux:table.column>
                <flux:table.column align="end">Late</flux:table.column>
                <flux:table.column align="end">Absent</flux:table.column>
                <flux:table.column align="end" class="hidden md:table-cell">Leave</flux:table.column>
                <flux:table.column align="end" class="hidden md:table-cell">Sick</flux:table.column>
                <flux:table.column align="end" class="hidden md:table-cell">Permission</flux:table.column>
                <flux:table.column align="end" class="hidden lg:table-cell">Day off worked</flux:table.column>
                <flux:table.column align="end" class="hidden lg:table-cell">No clock out</flux:table.column>
                <flux:table.column align="end" class="hidden sm:table-cell">Hours</flux:table.column>
                <flux:table.column align="end" class="hidden md:table-cell">Overtime (h)</flux:table.column>
                <flux:table.column align="end">Rate</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->rows as $row)
                    <flux:table.row :key="$row['employee']->id">
                        <flux:table.cell class="sticky left-0 z-10 bg-white dark:bg-zinc-800">
                            <div class="font-medium text-zinc-800 dark:text-white">{{ $row['employee']->name }}</div>
                            <div class="font-mono text-xs text-zinc-500">{{ $row['employee']->employee_number }}</div>
                        </flux:table.cell>
                        @if ($showDays)
                            @foreach ($r['days'] as $day)
                                @php $code = $row['codes'][$day['day']] ?? ''; @endphp
                                <flux:table.cell align="center" class="w-7 min-w-7 px-0! text-xs tabular-nums {{ $day['working'] ? '' : 'bg-zinc-50 dark:bg-white/5' }} {{ $codeColor($code) }}">{{ $code }}</flux:table.cell>
                            @endforeach
                        @else
                            <flux:table.cell class="hidden md:table-cell">{{ $row['employee']->department?->name }}</flux:table.cell>
                        @endif
                        <flux:table.cell align="end" class="tabular-nums">{{ $row['work_days'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $row['present'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums {{ $row['late_count'] ? 'text-red-600 dark:text-red-400' : '' }}">
                            {{ $row['late_count'] }}@if ($row['late_count'])<span class="text-xs text-zinc-500"> ({{ $row['late_minutes'] }} min)</span>@endif
                        </flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums {{ $row['absent'] ? 'font-semibold' : '' }}">{{ $row['absent'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="hidden tabular-nums md:table-cell">{{ $row['leave'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="hidden tabular-nums md:table-cell">{{ $row['sick'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="hidden tabular-nums md:table-cell">{{ $row['permit'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="hidden tabular-nums lg:table-cell">{{ $row['worked_off'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="hidden tabular-nums lg:table-cell">{{ $row['no_clock_out'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="hidden tabular-nums sm:table-cell">{{ number_format($row['hours'], 1) }}</flux:table.cell>
                        <flux:table.cell align="end" class="hidden tabular-nums md:table-cell {{ $row['overtime'] > 0 ? 'text-blue-600 dark:text-blue-400' : 'text-zinc-400' }}">{{ $row['overtime'] > 0 ? number_format($row['overtime'], 1) : '–' }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $row['rate'] === null ? '–' : $row['rate'].'%' }}</flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="40" class="py-10 text-center text-zinc-500">No employees were on the payroll in this month{{ $search || $department ? ' with these filters' : '' }}.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>

    <flux:text class="text-xs">
        Codes: <span class="text-green-700 dark:text-green-400">H</span> present,
        <span class="text-red-600 dark:text-red-400">T</span> late,
        <span class="font-semibold">A</span> absent (alpa),
        <span class="text-violet-700 dark:text-violet-300">C</span> leave (cuti),
        <span class="text-amber-700 dark:text-amber-300">S</span> sick,
        <span class="text-sky-700 dark:text-sky-300">I</span> permission (izin),
        <span class="text-blue-600 dark:text-blue-400">L</span> worked on a day off, &ndash; day off or holiday;
        <span class="text-violet-700 dark:text-violet-300">½C</span> half a day of leave, worked the other half,
        <span class="font-semibold">½A</span> half a day of leave, absent the other half (each counts 0.5).
        C, S and I come from approved leave requests. Rate = days present &divide; (working days &minus; approved leave).
    </flux:text>
</section>
