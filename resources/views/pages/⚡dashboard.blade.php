<?php

use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\AttendanceStats;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component {
    private const LIST_LIMIT = 8;

    #[Computed]
    public function today(): array
    {
        // Same numbers as the attendance page: both come from AttendanceStats.
        return app(AttendanceStats::class)->forDay(today());
    }

    #[Computed]
    public function headcount()
    {
        return Department::withCount(['employees' => fn ($q) => $q->current()])
            ->orderByDesc('employees_count')
            ->get();
    }

    #[Computed]
    public function byStatus(): array
    {
        $counts = Employee::current()
            ->selectRaw('employment_status, count(*) as total')
            ->groupBy('employment_status')
            ->pluck('total', 'employment_status');

        return collect(Employee::STATUSES)->map(fn ($label, $key) => ['label' => $label, 'total' => (int) ($counts[$key] ?? 0)])->all();
    }

    #[Computed]
    public function recentJoiners()
    {
        return Employee::with('department')->current()->orderByDesc('join_date')->limit(5)->get();
    }

    /**
     * HR to-do list: contracts/internships ending in 30 days (or already ended with nobody
     * deciding), probation ending in 14 days, and employees missing payroll data.
     */
    #[Computed]
    public function attention(): array
    {
        $probation = fn () => Employee::current()->where('employment_status', 'permanent')
            ->whereDate('probation_end_date', '>=', today()->toDateString())
            ->whereDate('probation_end_date', '<=', today()->addDays(14)->toDateString())
            ->whereDate('join_date', '<=', today()->toDateString());

        return [
            'contracts' => Employee::contractEndingWithin(30)->orderBy('contract_end_date')->limit(self::LIST_LIMIT)->get(),
            'contracts_total' => Employee::contractEndingWithin(30)->count(),
            'probation' => $probation()->orderBy('probation_end_date')->limit(self::LIST_LIMIT)->get(),
            'probation_total' => $probation()->count(),
            'incomplete' => Employee::incomplete()->count(),
            'leave_waiting' => LeaveRequest::where('status', LeaveRequest::PENDING)->count(),
            'overtime_waiting' => \App\Models\OvertimeRequest::where('status', \App\Models\OvertimeRequest::PENDING)->count(),
            // Pasal 231(j), 243: 5 working days absent without written proof (after 2 summons) = resignation.
            'streaks' => app(AttendanceStats::class)->absentStreaks(3),
        ];
    }

    /** Most often late in the last 30 days (current employees only). */
    #[Computed]
    public function mostLate()
    {
        return app(AttendanceStats::class)->mostLate(30);
    }
}; ?>

<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl" level="1">Dashboard</flux:heading>
        <flux:text class="mt-1">
            {{ today()->translatedFormat('l, d F Y') }}
            @unless ($this->today['is_working_day'])
                <flux:badge size="sm" color="zinc" class="ml-1">{{ \App\Support\WorkTime::dayOffReason(today()) }}</flux:badge>
            @endunless
        </flux:text>
    </div>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-5">
        @foreach ([
            ['Employees on payroll', $this->today['employed'], 'text-zinc-800 dark:text-white', route('employees.index')],
            ['Present today', $this->today['present'], 'text-green-600 dark:text-green-400', route('attendance.index')],
            ['Late today', $this->today['late'], 'text-red-600 dark:text-red-400', route('attendance.index')],
            [$this->today['is_working_day'] ? 'Not clocked in' : 'Not clocked in (day off)', $this->today['is_working_day'] ? $this->today['absent'] : '–', 'text-zinc-500', route('attendance.index')],
            ['On leave today', $this->today['is_working_day'] ? $this->today['on_leave'] : '–', 'text-violet-700 dark:text-violet-300', route('leave.index', ['status' => 'approved'])],
        ] as [$label, $value, $color, $href])
            <a href="{{ $href }}" wire:navigate class="rounded-xl border border-zinc-200 p-4 transition hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-700/40">
                <flux:text>{{ $label }}</flux:text>
                <div class="mt-1 text-2xl font-semibold tabular-nums {{ $color }}">{{ $value }}</div>
            </a>
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:heading size="lg">Headcount by department</flux:heading>
            @php $max = max(1, $this->headcount->max('employees_count')); @endphp
            <div class="mt-4 space-y-3">
                @forelse ($this->headcount as $d)
                    <a href="{{ route('employees.index', ['department' => $d->id]) }}" wire:navigate class="block">
                        <div class="flex justify-between text-sm">
                            <span>{{ $d->name }}</span>
                            <span class="tabular-nums text-zinc-500">{{ $d->employees_count }}</span>
                        </div>
                        <div class="mt-1 h-2 rounded-full bg-zinc-100 dark:bg-zinc-700">
                            <div class="h-2 rounded-full bg-[var(--color-accent)]" style="width: {{ round($d->employees_count / $max * 100) }}%"></div>
                        </div>
                    </a>
                @empty
                    <flux:text>No departments yet.</flux:text>
                @endforelse
            </div>
            <div class="mt-5 flex flex-wrap gap-2">
                @foreach ($this->byStatus as $s)
                    <flux:badge size="sm">{{ $s['label'] }}: {{ $s['total'] }}</flux:badge>
                @endforeach
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:heading size="lg">Most often late (last 30 days)</flux:heading>
            <div class="mt-4 divide-y divide-zinc-100 dark:divide-zinc-700">
                @forelse ($this->mostLate as $row)
                    <div class="flex items-center justify-between py-2 text-sm">
                        <div>
                            <div class="font-medium">{{ $row['employee']->name }}</div>
                            <div class="font-mono text-xs text-zinc-500">{{ $row['employee']->employee_number }}</div>
                        </div>
                        <div class="text-right tabular-nums">
                            <div class="text-red-600 dark:text-red-400">{{ $row['times'] }}&times; late</div>
                            <div class="text-xs text-zinc-500">{{ $row['minutes'] }} min total</div>
                        </div>
                    </div>
                @empty
                    <flux:text>Nobody was late in the last 30 days.</flux:text>
                @endforelse
            </div>
        </div>

        @can('manage-hr')
        <div class="rounded-xl border border-zinc-200 p-5 lg:col-span-2 dark:border-zinc-700">
            <flux:heading size="lg">Needs attention</flux:heading>
            @php $a = $this->attention; @endphp
            @if ($a['leave_waiting'])
                <a href="{{ route('leave.index') }}" wire:navigate class="mt-3 block rounded-lg bg-amber-50 p-3 text-sm text-amber-800 hover:bg-amber-100 dark:bg-amber-400/10 dark:text-amber-300">
                    <span class="font-semibold tabular-nums">{{ $a['leave_waiting'] }}</span> leave {{ \Illuminate\Support\Str::plural('request', $a['leave_waiting']) }} waiting for approval &rarr;
                </a>
            @endif
            @if ($a['overtime_waiting'])
                <a href="{{ route('overtime.index') }}" wire:navigate class="mt-3 block rounded-lg bg-amber-50 p-3 text-sm text-amber-800 hover:bg-amber-100 dark:bg-amber-400/10 dark:text-amber-300">
                    <span class="font-semibold tabular-nums">{{ $a['overtime_waiting'] }}</span> overtime {{ \Illuminate\Support\Str::plural('request', $a['overtime_waiting']) }} waiting for approval &rarr;
                </a>
            @endif
            @if ($a['streaks'])
                <div class="mt-3 rounded-lg border border-red-200 p-3 dark:border-red-400/30">
                    <flux:text class="font-medium text-red-700 dark:text-red-300">Absent several working days in a row, without leave</flux:text>
                    <div class="mt-1 divide-y divide-zinc-100 dark:divide-zinc-700">
                        @foreach (array_slice($a['streaks'], 0, 8) as $s)
                            <div wire:key="streak-{{ $s['employee']->id }}" class="flex items-center justify-between gap-2 py-1.5 text-sm">
                                <span class="font-medium">{{ $s['employee']->name }} <span class="font-mono text-xs text-zinc-500">{{ $s['employee']->employee_number }}</span></span>
                                <span class="shrink-0 whitespace-nowrap tabular-nums {{ $s['days'] >= 5 ? 'font-semibold text-red-600 dark:text-red-400' : 'text-zinc-500' }}">{{ $s['days'] }}{{ $s['days'] >= 10 ? '+' : '' }} days since {{ \Carbon\CarbonImmutable::parse($s['since'])->format('d M') }}</span>
                            </div>
                        @endforeach
                    </div>
                    <flux:text class="mt-1 text-xs">5 working days absent in a row without written proof, after 2 written summons, ends the job as a resignation (UU 27/2026 Pasal 243). Send the summons, or file the leave if there is a reason.</flux:text>
                </div>
            @endif
            <div class="mt-4 grid gap-6 md:grid-cols-3">
                <div>
                    <flux:text class="font-medium">Contracts and internships ending (30 days)</flux:text>
                    <div class="mt-2 divide-y divide-zinc-100 dark:divide-zinc-700">
                        @forelse ($a['contracts'] as $e)
                            @php $days = $e->contractDaysLeft(); @endphp
                            <div wire:key="contract-{{ $e->id }}" class="flex items-center justify-between gap-2 py-2 text-sm">
                                <span class="font-medium">{{ $e->name }}</span>
                                <span class="shrink-0 whitespace-nowrap tabular-nums {{ $days < 0 ? 'text-red-600 dark:text-red-400' : 'text-zinc-500' }}">
                                    {{ $days < 0 ? 'ended '.$e->contract_end_date->format('d M') : ($days === 0 ? 'ends today' : $e->contract_end_date->format('d M').' ('.$days.' '.\Illuminate\Support\Str::plural('day', $days).')') }}
                                </span>
                            </div>
                        @empty
                            <flux:text class="py-2">None in the next 30 days.</flux:text>
                        @endforelse
                        @if ($a['contracts_total'] > $a['contracts']->count())
                            <flux:text class="py-2 text-xs">and {{ $a['contracts_total'] - $a['contracts']->count() }} more</flux:text>
                        @endif
                    </div>
                </div>
                <div>
                    <flux:text class="font-medium">Probation ending (14 days)</flux:text>
                    <div class="mt-2 divide-y divide-zinc-100 dark:divide-zinc-700">
                        @forelse ($a['probation'] as $e)
                            <div wire:key="probation-{{ $e->id }}" class="flex items-center justify-between gap-2 py-2 text-sm">
                                <span class="font-medium">{{ $e->name }}</span>
                                @php $left = (int) today()->diffInDays($e->probation_end_date, false); @endphp
                                <span class="shrink-0 whitespace-nowrap tabular-nums text-zinc-500">{{ $left === 0 ? 'ends today' : $e->probation_end_date->format('d M').' ('.$left.' '.\Illuminate\Support\Str::plural('day', $left).')' }}</span>
                            </div>
                        @empty
                            <flux:text class="py-2">Nobody's probation ends soon.</flux:text>
                        @endforelse
                        @if ($a['probation_total'] > $a['probation']->count())
                            <flux:text class="py-2 text-xs">and {{ $a['probation_total'] - $a['probation']->count() }} more</flux:text>
                        @endif
                    </div>
                </div>
                <div>
                    <flux:text class="font-medium">Missing payroll data</flux:text>
                    @if ($a['incomplete'])
                        <a href="{{ route('employees.index', ['incomplete' => 1]) }}" wire:navigate class="mt-2 block rounded-lg bg-orange-50 p-3 text-sm text-orange-800 hover:bg-orange-100 dark:bg-orange-400/10 dark:text-orange-300">
                            <span class="text-2xl font-semibold tabular-nums">{{ $a['incomplete'] }}</span>
                            {{ \Illuminate\Support\Str::plural('employee', $a['incomplete']) }} without NIK, BPJS or bank details &rarr;
                        </a>
                    @else
                        <flux:text class="py-2">Everyone's data is complete.</flux:text>
                    @endif
                </div>
            </div>
            <flux:text class="mt-3 text-xs">A PKWT extension must be offered in writing at least 7 days before the contract ends (UU 27/2026 Pasal 82).</flux:text>
        </div>
        @endcan

        <div class="rounded-xl border border-zinc-200 p-5 lg:col-span-2 dark:border-zinc-700">
            <flux:heading size="lg">Newest employees</flux:heading>
            <div class="mt-4 divide-y divide-zinc-100 dark:divide-zinc-700">
                @forelse ($this->recentJoiners as $e)
                    <div class="flex items-center justify-between py-2 text-sm">
                        <div>
                            <span class="font-medium">{{ $e->name }}</span>
                            <span class="text-zinc-500">&middot; {{ $e->position }}, {{ $e->department->name }}</span>
                        </div>
                        <span class="text-zinc-500">{{ $e->startsLater() ? 'starts' : 'joined' }} {{ $e->join_date->format('d M Y') }}</span>
                    </div>
                @empty
                    <flux:text>No employees yet.</flux:text>
                @endforelse
            </div>
        </div>
    </div>
</section>
