<?php

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component {
    #[Computed]
    public function today(): array
    {
        $rows = Attendance::where('date', today()->toDateString())->get();
        $employed = Employee::employedOn(today())->count();

        return [
            'employed' => $employed,
            'present' => $rows->count(),
            'late' => $rows->filter->isLate()->count(),
            'absent' => max(0, $employed - $rows->count()),
        ];
    }

    #[Computed]
    public function headcount()
    {
        return Department::withCount(['employees' => fn ($q) => $q->where('is_active', true)])
            ->orderByDesc('employees_count')
            ->get();
    }

    #[Computed]
    public function byStatus(): array
    {
        $counts = Employee::where('is_active', true)
            ->selectRaw('employment_status, count(*) as total')
            ->groupBy('employment_status')
            ->pluck('total', 'employment_status');

        return collect(Employee::STATUSES)->map(fn ($label, $key) => ['label' => $label, 'total' => (int) ($counts[$key] ?? 0)])->all();
    }

    #[Computed]
    public function recentJoiners()
    {
        return Employee::with('department')->where('is_active', true)->orderByDesc('join_date')->limit(5)->get();
    }

    /** Most-late people over the last 30 days: useful for a supervisor's daily check. */
    #[Computed]
    public function mostLate()
    {
        return Attendance::with('employee')
            ->whereBetween('date', [today()->subDays(30)->toDateString(), today()->toDateString()])
            ->get()
            ->filter->isLate()
            ->groupBy('employee_id')
            ->map(fn ($rows) => ['employee' => $rows->first()->employee, 'times' => $rows->count(), 'minutes' => $rows->sum(fn ($r) => $r->minutesLate())])
            ->sortByDesc('times')
            ->take(5)
            ->values();
    }
}; ?>

<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl" level="1">Dashboard</flux:heading>
        <flux:text class="mt-1">{{ today()->translatedFormat('l, d F Y') }}</flux:text>
    </div>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        @foreach ([
            ['Employees on payroll', $this->today['employed'], 'text-zinc-800 dark:text-white', route('employees.index')],
            ['Present today', $this->today['present'], 'text-green-600 dark:text-green-400', route('attendance.index')],
            ['Late today', $this->today['late'], 'text-red-600 dark:text-red-400', route('attendance.index')],
            ['Not clocked in', $this->today['absent'], 'text-zinc-500', route('attendance.index')],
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

        <div class="rounded-xl border border-zinc-200 p-5 lg:col-span-2 dark:border-zinc-700">
            <flux:heading size="lg">Newest employees</flux:heading>
            <div class="mt-4 divide-y divide-zinc-100 dark:divide-zinc-700">
                @forelse ($this->recentJoiners as $e)
                    <div class="flex items-center justify-between py-2 text-sm">
                        <div>
                            <span class="font-medium">{{ $e->name }}</span>
                            <span class="text-zinc-500">&middot; {{ $e->position }}, {{ $e->department->name }}</span>
                        </div>
                        <span class="text-zinc-500">joined {{ $e->join_date->format('d M Y') }}</span>
                    </div>
                @empty
                    <flux:text>No employees yet.</flux:text>
                @endforelse
            </div>
        </div>
    </div>
</section>
