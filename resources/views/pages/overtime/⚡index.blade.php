<?php

use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Services\OvertimeCalculator;
use App\Services\OvertimeReport;
use App\Services\OvertimeService;
use App\Support\OvertimeRules;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Overtime (kerja lembur): HR orders it, records that the employee agreed, approves it; pay
 * comes from the attendance. Rules: docs/research/15. Viewers see hours, never money.
 */
new #[Title('Overtime')] class extends Component {
    use WithPagination;

    private const PICKER_LIMIT = 50;

    private const STATUS_FILTERS = ['pending', 'approved', 'all'];

    #[Url] public string $tab = 'requests';      // requests | report
    #[Url] public string $status = 'pending';
    #[Url] public string $search = '';
    #[Url] public string $month = '';

    // New request form (HR's overtime order)
    public string $pickerSearch = '';
    public string $employee_id = '';
    public string $date = '';
    public string $start = '';
    public string $end = '';
    public string $breakMinutes = '0';
    public string $reason = '';
    public bool $consent = false;

    #[Locked] public ?int $rejectingId = null;
    public string $decisionNote = '';

    public function mount(): void
    {
        $this->normaliseFilters();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'status', 'search', 'month'], true)) {
            $this->normaliseFilters();
            $this->resetPage();
        }
        if (in_array($property, ['employee_id', 'date', 'start', 'end', 'breakMinutes'], true)) {
            $this->resetValidation();   // the live preview shows the problems
        }
    }

    private function normaliseFilters(): void
    {
        $this->tab = in_array($this->tab, ['requests', 'report'], true) ? $this->tab : 'requests';
        $this->status = in_array($this->status, self::STATUS_FILTERS, true) ? $this->status : 'pending';
        $this->search = mb_substr($this->search, 0, 100);
        $valid = preg_match('/^(\d{4})-(\d{2})$/', $this->month, $m) && checkdate((int) $m[2], 1, (int) $m[1]) && (int) $m[1] >= 2000 && (int) $m[1] <= 2100;
        $this->month = $valid ? $this->month : today()->format('Y-m');
    }

    // ---- Lists -------------------------------------------------------------------------

    #[Computed]
    public function requests()
    {
        return OvertimeRequest::with(['employee:id,name,employee_number,base_salary,fixed_allowance', 'decider:id,name', 'canceller:id,name', 'payrollRun:id,month'])
            ->when($this->status !== 'all', fn ($q) => $q->where('status', $this->status))
            ->when(trim($this->search) !== '', fn ($q) => $q->whereIn('employee_id', Employee::search(trim($this->search))->select('id')))
            ->orderBy('date', $this->status === 'pending' ? 'asc' : 'desc')
            ->orderBy('start_time')->orderByDesc('id')
            ->paginate(25);
    }

    /** @return array<string, \App\Models\PayrollRun> months whose payroll is locked or paid */
    #[Computed]
    public function closedMonths(): array
    {
        return app(\App\Services\PayrollPeriods::class)->closedMonths();
    }

    /** Paid time and pay for the requests on this page (one attendance query). */
    #[Computed]
    public function pay(): array
    {
        return app(OvertimeCalculator::class)->forRequests($this->requests->getCollection());
    }

    #[Computed]
    public function pendingCount(): int
    {
        return OvertimeRequest::where('status', OvertimeRequest::PENDING)->count();
    }

    #[Computed]
    public function report(): array
    {
        return app(OvertimeReport::class)->forMonth(CarbonImmutable::parse($this->month.'-01'), $this->search);
    }

    // ---- New request -------------------------------------------------------------------

    public function openNew(): void
    {
        $this->authorize('manage-hr');
        $this->reset('pickerSearch', 'employee_id', 'date', 'start', 'end', 'breakMinutes', 'reason', 'consent');
        $this->resetValidation();
        $this->date = today()->toDateString();
        $this->start = OvertimeRules::day($this->date)['kind'] === 'workday' ? \App\Support\WorkTime::endTime() : '08:00';
        Flux::modal('overtime-form')->show();
    }

    public function updatedPickerSearch(): void
    {
        $this->pickerSearch = mb_substr($this->pickerSearch, 0, 60);
        unset($this->pickerEmployees);
        $ids = $this->pickerEmployees->pluck('id')->map(fn ($id) => (string) $id);

        if ($ids->count() === 1 && trim($this->pickerSearch) !== '') {
            $this->employee_id = $ids->first();
        } elseif (! $ids->contains($this->employee_id)) {
            $this->employee_id = '';
        }
        $this->resetValidation('employee_id');
    }

    #[Computed]
    public function pickerEmployees()
    {
        return Employee::current()->where('employment_status', '!=', 'intern')->search(trim($this->pickerSearch))
            ->orderBy('name')->limit(self::PICKER_LIMIT)->get(['id', 'name', 'employee_number']);
    }

    #[Computed]
    public function pickerTotal(): int
    {
        return Employee::current()->where('employment_status', '!=', 'intern')->search(trim($this->pickerSearch))->count();
    }

    #[Computed]
    public function chosenEmployee(): ?Employee
    {
        return ctype_digit($this->employee_id) ? Employee::find((int) $this->employee_id) : null;
    }

    /** Live check while HR fills the form: day type, hours per band, estimated pay, problems. */
    #[Computed]
    public function preview(): ?array
    {
        $employee = $this->chosenEmployee;
        if (! $employee || ! $this->validDate($this->date) || $this->start === '' || $this->end === '' || ! ctype_digit($this->breakMinutes)) {
            return null;
        }

        $result = app(OvertimeService::class)->check($employee, $this->date, $this->start, $this->end, (int) $this->breakMinutes);
        $minutes = min($result['minutes'], OvertimeRules::maxMinutes($result['day']['table']));
        $units = OvertimeRules::units($minutes, $result['day']['table']);

        return $result + [
            'bands' => OvertimeRules::bands($minutes, $result['day']['table']),
            'units' => $units,
            'estimate' => OvertimeRules::amount($units, OvertimeRules::hourlyWage($employee)),
        ];
    }

    private function validDate(string $value): bool
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $d !== false && $d->format('Y-m-d') === $value && (int) $d->format('Y') >= 2000 && (int) $d->format('Y') <= 2100;
    }

    public function save(OvertimeService $service): void
    {
        $this->authorize('manage-hr');
        $this->reason = trim($this->reason);

        $this->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'start' => ['required', 'date_format:H:i'],
            'end' => ['required', 'date_format:H:i'],
            'breakMinutes' => ['required', 'integer', 'min:0', 'max:240'],
            'reason' => ['required', 'string', 'max:300'],
        ], [], ['employee_id' => 'employee', 'start' => 'start time', 'end' => 'end time', 'breakMinutes' => 'break']);

        try {
            $request = $service->file([
                'employee_id' => (int) $this->employee_id, 'date' => $this->date,
                'start_time' => $this->start, 'end_time' => $this->end, 'break_minutes' => (int) $this->breakMinutes,
                'reason' => $this->reason, 'consent' => $this->consent,
            ], auth()->user());
        } catch (ValidationException $e) {
            $map = ['break' => 'breakMinutes', 'start' => 'start', 'end' => 'end'];
            foreach ($e->errors() as $field => $messages) {
                $this->addError($map[$field] ?? $field, $messages[0]);
            }

            return;
        }

        Flux::modal('overtime-form')->close();
        Flux::toast(variant: 'success', text: "Overtime for {$request->employee->name} on {$request->date->format('d M')} is waiting for approval.");
        $this->reset('pickerSearch', 'employee_id', 'date', 'start', 'end', 'breakMinutes', 'reason', 'consent');
        $this->status = 'pending';
        $this->tab = 'requests';
        unset($this->requests, $this->pay, $this->pendingCount);
    }

    // ---- Decisions ---------------------------------------------------------------------

    public function recordConsent(int $id, OvertimeService $service): void
    {
        $this->authorize('manage-hr');
        $request = OvertimeRequest::with('employee')->whereIn('status', [OvertimeRequest::PENDING])->findOrFail($id);
        $service->recordConsent($request, auth()->user());
        Flux::toast(variant: 'success', text: "Recorded: {$request->employee->name} agreed to the overtime.");
        unset($this->requests, $this->pay);
    }

    public function approve(int $id, OvertimeService $service): void
    {
        $this->authorize('manage-hr');
        $request = OvertimeRequest::with('employee')->findOrFail($id);

        try {
            $service->approve($request, auth()->user());
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: collect($e->errors())->flatten()->first());

            return;
        }
        Flux::toast(variant: 'success', text: "Approved: overtime for {$request->employee->name} on {$request->date->format('d M')}.");
        unset($this->requests, $this->pay, $this->pendingCount);
    }

    public function openReject(int $id): void
    {
        $this->authorize('manage-hr');
        $this->rejectingId = OvertimeRequest::where('status', OvertimeRequest::PENDING)->findOrFail($id)->id;
        $this->decisionNote = '';
        $this->resetValidation();
        Flux::modal('reject-overtime')->show();
    }

    public function reject(OvertimeService $service): void
    {
        $this->authorize('manage-hr');
        $this->decisionNote = trim($this->decisionNote);
        $this->validate(['decisionNote' => ['required', 'string', 'max:300']], [], ['decisionNote' => 'reason']);
        $request = OvertimeRequest::with('employee')->findOrFail($this->rejectingId);

        try {
            $service->reject($request, auth()->user(), $this->decisionNote);
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: collect($e->errors())->flatten()->first());

            return;
        }
        Flux::modal('reject-overtime')->close();
        Flux::toast(text: "Rejected: overtime for {$request->employee->name}.");
        $this->reset('rejectingId', 'decisionNote');
        unset($this->requests, $this->pay, $this->pendingCount);
    }

    public function cancel(int $id, OvertimeService $service): void
    {
        $this->authorize('manage-hr');
        $request = OvertimeRequest::with('employee')->findOrFail($id);

        try {
            $service->cancel($request, auth()->user());
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: collect($e->errors())->flatten()->first());

            return;
        }
        Flux::toast(text: "Cancelled: overtime for {$request->employee->name} on {$request->date->format('d M')}.");
        unset($this->requests, $this->pay, $this->pendingCount);
    }
}; ?>

<section class="w-full space-y-6">
    @php
        $canManage = auth()->user()->can('manage-hr');
        $canSeePay = auth()->user()->can('view-salary');
        $statusColor = ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red', 'cancelled' => 'zinc'];
        $hours = fn (int $m) => $m % 60 ? rtrim(rtrim(number_format($m / 60, 2, '.', ''), '0'), '.').' h' : intdiv($m, 60).' h';
        $num = fn (float $n) => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
        $rp = fn (int $n) => 'Rp '.number_format($n, 0, ',', '.');
        $dayColor = ['workday' => 'zinc', 'rest_day' => 'blue', 'holiday' => 'violet'];
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Overtime</flux:heading>
            <flux:text class="mt-1">Kerja lembur: ordered by HR, agreed by the employee, paid from the attendance (UU 27/2026 Pasal 116, 125).</flux:text>
        </div>
        @if ($canManage)
            <flux:button variant="primary" icon="plus" wire:click="openNew">New overtime</flux:button>
        @endif
    </div>

    @if (session('export_error'))
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="'Export failed: '.session('export_error')" />
    @endif

    <div class="flex flex-wrap items-center gap-3">
        <flux:radio.group wire:model.live="tab" variant="segmented">
            <flux:radio value="requests" label="Requests" />
            <flux:radio value="report" label="Month report" />
        </flux:radio.group>
        @if ($tab === 'requests')
            <flux:radio.group wire:model.live="status" variant="segmented">
                <flux:radio value="pending" label="Waiting{{ $this->pendingCount ? ' ('.$this->pendingCount.')' : '' }}" />
                <flux:radio value="approved" label="Approved" />
                <flux:radio value="all" label="All" />
            </flux:radio.group>
        @else
            <div class="w-44">
                <flux:input wire:model.live="month" type="month" aria-label="Month" />
            </div>
        @endif
        <div class="w-full sm:w-64">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search employee" maxlength="100" clearable />
        </div>
        @if ($tab === 'report' && $canSeePay)
            <flux:button size="sm" icon="arrow-down-tray" :href="route('overtime.export', ['month' => $month])">Excel</flux:button>
        @endif
    </div>

    @if ($tab === 'requests')
        <div wire:loading.class="opacity-50" wire:target="status,search,approve,cancel,recordConsent,gotoPage,nextPage,previousPage">
            <flux:table :paginate="$this->requests">
                <flux:table.columns>
                    <flux:table.column>Employee</flux:table.column>
                    <flux:table.column>Day</flux:table.column>
                    <flux:table.column>Planned</flux:table.column>
                    <flux:table.column align="end">Paid</flux:table.column>
                    @if ($canSeePay)
                        <flux:table.column align="end" class="hidden md:table-cell">Pay</flux:table.column>
                    @endif
                    <flux:table.column>Status</flux:table.column>
                    @if ($canManage)
                        <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
                    @endif
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->requests as $r)
                        @php $p = $this->pay[$r->id]; @endphp
                        <flux:table.row :key="'ot-'.$r->id">
                            <flux:table.cell class="max-w-52 whitespace-normal">
                                <div class="font-medium text-zinc-800 dark:text-white">{{ $r->employee->name }}</div>
                                <div class="font-mono text-xs text-zinc-500">{{ $r->employee->employee_number }}</div>
                            </flux:table.cell>
                            <flux:table.cell class="max-w-56 whitespace-normal">
                                <div class="whitespace-nowrap tabular-nums">{{ $r->date->format('D j M Y') }}</div>
                                <flux:badge size="sm" inset="top bottom" :color="$dayColor[$p['day']['kind']] ?? 'zinc'">{{ $p['day']['label'] }}</flux:badge>
                            </flux:table.cell>
                            <flux:table.cell class="max-w-60 whitespace-normal">
                                <div class="tabular-nums">{{ $r->start_time }}&ndash;{{ $r->end_time }}{{ $r->break_minutes ? ', break '.$r->break_minutes.' min' : '' }}</div>
                                <div class="max-w-xs truncate text-xs text-zinc-500" title="{{ $r->reason }}">{{ $r->reason }}</div>
                            </flux:table.cell>
                            <flux:table.cell align="end" class="whitespace-nowrap tabular-nums">
                                @if ($r->isApproved())
                                    <div class="font-medium">{{ $hours($p['paid']) }}</div>
                                    @if ($p['notes'])
                                        <div class="text-xs text-orange-600 dark:text-orange-400">{{ implode(', ', $p['notes']) }}</div>
                                    @elseif ($p['paid'] < $p['planned'])
                                        <div class="text-xs text-zinc-500">of {{ $hours($p['planned']) }}</div>
                                    @endif
                                @else
                                    <span class="text-zinc-500">{{ $hours($r->planned_minutes) }} planned</span>
                                @endif
                            </flux:table.cell>
                            @if ($canSeePay)
                                <flux:table.cell align="end" class="hidden whitespace-nowrap tabular-nums md:table-cell">
                                    {{ $r->isApproved() ? $rp($p['amount']) : '–' }}
                                </flux:table.cell>
                            @endif
                            <flux:table.cell>
                                <flux:badge size="sm" inset="top bottom" :color="$statusColor[$r->status] ?? 'zinc'">{{ $r->statusLabel() }}</flux:badge>
                                @if ($r->isPending() && ! $r->consent_at)
                                    <div class="mt-0.5 text-xs text-orange-600 dark:text-orange-400">Employee's agreement not recorded</div>
                                @endif
                                @if ($r->decider)
                                    <div class="mt-0.5 max-w-48 truncate text-xs text-zinc-500">{{ $r->status === 'rejected' ? 'Rejected' : 'Approved' }} by {{ $r->decider->name }}</div>
                                @endif
                                @if ($r->payrollRun)
                                    <div class="mt-0.5 max-w-48 text-xs whitespace-normal text-zinc-500">On the {{ $r->payrollRun->month->format('F Y') }} payroll</div>
                                @elseif ($r->isApproved() && isset($this->closedMonths[$r->date->format('Y-m')]))
                                    <div class="mt-0.5 max-w-48 text-xs whitespace-normal text-amber-700 dark:text-amber-400">Approved after {{ $r->date->format('F') }} was locked: paid with the next open month</div>
                                @endif
                                @if ($r->canceller)
                                    <div class="max-w-48 truncate text-xs text-zinc-500">Cancelled by {{ $r->canceller->name }}{{ $r->cancelled_at ? ', '.$r->cancelled_at->format('j M') : '' }}</div>
                                @endif
                                @if ($canManage && $r->decision_note)
                                    <div class="max-w-48 truncate text-xs text-zinc-500" title="{{ $r->decision_note }}">{{ $r->decision_note }}</div>
                                @endif
                            </flux:table.cell>
                            @if ($canManage)
                                <flux:table.cell align="end" class="whitespace-nowrap">
                                    @if ($r->isPending() && $r->consent_at)
                                        <flux:button size="sm" variant="primary" color="green" wire:click="approve({{ $r->id }})">Approve</flux:button>
                                    @elseif ($r->isPending())
                                        <flux:button size="sm" wire:click="recordConsent({{ $r->id }})"
                                            wire:confirm="Did {{ $r->employee->name }} agree to this overtime (a signed overtime list or a message)?">They agreed</flux:button>
                                    @endif
                                    @if (in_array($r->status, ['pending', 'approved'], true))
                                        <flux:dropdown position="bottom" align="end">
                                            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="More actions for this request" />
                                            <flux:menu>
                                                @if ($r->isPending())
                                                    <flux:menu.item icon="no-symbol" wire:click="openReject({{ $r->id }})">Reject</flux:menu.item>
                                                @endif
                                                <flux:menu.item icon="x-mark" variant="danger" wire:click="cancel({{ $r->id }})"
                                                    wire:confirm="Cancel the overtime for {{ $r->employee->name }} on {{ $r->date->format('d M') }}?">Cancel request</flux:menu.item>
                                            </flux:menu>
                                        </flux:dropdown>
                                    @endif
                                </flux:table.cell>
                            @endif
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="7" class="py-10 text-center text-zinc-500">
                                {{ $status === 'pending' ? 'No overtime waiting for approval.' : 'No overtime requests found.' }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    @else
        @php $rep = $this->report; $t = $rep['totals']; @endphp
        <div class="grid gap-3 sm:grid-cols-3">
            <flux:card class="space-y-1">
                <flux:text>Approved overtime</flux:text>
                <flux:heading size="xl" class="tabular-nums">{{ $t['requests'] }}</flux:heading>
            </flux:card>
            <flux:card class="space-y-1">
                <flux:text>Paid hours</flux:text>
                <flux:heading size="xl" class="tabular-nums">{{ $hours($t['paid']) }}</flux:heading>
            </flux:card>
            @if ($canSeePay)
                <flux:card class="space-y-1">
                    <flux:text>Overtime pay</flux:text>
                    <flux:heading size="xl" class="tabular-nums">{{ $rp($t['amount']) }}</flux:heading>
                </flux:card>
            @endif
        </div>

        <div wire:loading.class="opacity-50" wire:target="month,search">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Employee</flux:table.column>
                    <flux:table.column align="end">Requests</flux:table.column>
                    <flux:table.column align="end">Paid hours</flux:table.column>
                    <flux:table.column align="end" class="hidden md:table-cell">Rate hours</flux:table.column>
                    @if ($canSeePay)
                        <flux:table.column align="end">Pay</flux:table.column>
                    @endif
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($rep['employees'] as $row)
                        <flux:table.row :key="'rep-'.$row['employee']->id">
                            <flux:table.cell>
                                <div class="font-medium text-zinc-800 dark:text-white">{{ $row['employee']->name }}</div>
                                <div class="font-mono text-xs text-zinc-500">{{ $row['employee']->employee_number }}</div>
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">
                                {{ $row['requests'] }}
                                @if ($row['unpaid'])
                                    <div class="text-xs text-orange-600 dark:text-orange-400">{{ $row['unpaid'] }} with nothing clocked</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $hours($row['paid']) }}</flux:table.cell>
                            <flux:table.cell align="end" class="hidden tabular-nums md:table-cell" title="Hours times the multiplier">{{ $num($row['units']) }}</flux:table.cell>
                            @if ($canSeePay)
                                <flux:table.cell align="end" class="tabular-nums">{{ $rp($row['amount']) }}</flux:table.cell>
                            @endif
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="5" class="py-10 text-center text-zinc-500">No approved overtime in {{ $rep['month']->format('F Y') }}.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    @endif

    <flux:text class="text-xs">
        Paid = the approved time or the time actually clocked, whichever is less, minus the break. Working days: 1st hour 1.5&times;, then 2&times;, at most 4 h a day and 18 h a week.
        Rest days and holidays: 2&times;, then 3&times; and 4&times; (Pasal 125). Hourly wage = (basic salary + fixed allowance) &divide; 173. 4 h or more: provide a meal (PP 35/2021 Pasal 29).
    </flux:text>

    @if ($canManage)
        <flux:modal name="overtime-form" class="w-full max-w-xl">
            <form wire:submit="save" class="space-y-4">
                <flux:heading size="lg">New overtime</flux:heading>

                <div class="space-y-2">
                    <flux:input wire:model.live.debounce.250ms="pickerSearch" icon="magnifying-glass" label="Employee" placeholder="Type a name, employee number or machine PIN" maxlength="60" clearable />
                    <flux:select wire:model.live="employee_id" aria-label="Choose the employee" :placeholder="$this->pickerTotal ? 'Choose from '.$this->pickerTotal.' '.\Illuminate\Support\Str::plural('employee', $this->pickerTotal) : 'Nobody matches'">
                        @foreach ($this->pickerEmployees as $e)
                            <flux:select.option wire:key="pick-{{ $e->id }}" value="{{ $e->id }}">{{ $e->name }} ({{ $e->employee_number }})</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="employee_id" />
                    <flux:text class="text-xs">Interns aren't listed: an internship isn't employment (UU 27/2026 Pasal 36).</flux:text>
                </div>

                <div class="grid gap-3 sm:grid-cols-4">
                    <div class="sm:col-span-2"><flux:input wire:model.live="date" type="date" label="Date" /></div>
                    <flux:input wire:model.live="start" type="time" label="From" />
                    <flux:input wire:model.live="end" type="time" label="To" />
                </div>
                <div class="grid gap-3 sm:grid-cols-4">
                    <div class="sm:col-span-1"><flux:input wire:model.live="breakMinutes" type="number" min="0" max="240" step="5" label="Break (min)" /></div>
                    <div class="sm:col-span-3"><flux:input wire:model="reason" label="Reason" placeholder="e.g. Month-end stock count" maxlength="300" /></div>
                </div>

                <flux:checkbox wire:model="consent" label="The employee agreed (a signed overtime list or a message)" description="Needed before approval (Pasal 116(1)). Can also be recorded later." />

                @php $pv = $this->preview; @endphp
                @if ($pv)
                    <div class="rounded-lg bg-zinc-50 p-3 text-sm dark:bg-zinc-700/40">
                        <div><span class="font-medium">{{ $pv['day']['label'] }}</span> &middot; <span class="tabular-nums">{{ $hours($pv['minutes']) }}</span> of overtime</div>
                        @if ($pv['bands'])
                            <div class="tabular-nums text-zinc-600 dark:text-zinc-300">
                                {{ collect($pv['bands'])->map(fn ($b) => $hours($b['minutes']).' × '.$num($b['multiplier']))->implode(' + ') }} = {{ $num($pv['units']) }} rate hours
                                @if ($canSeePay)
                                    &rarr; about {{ $rp($pv['estimate']) }} if all of it is clocked
                                @endif
                            </div>
                        @endif
                        @foreach ($pv['warnings'] as $w)
                            <div class="mt-1 text-amber-700 dark:text-amber-400">{{ $w }}</div>
                        @endforeach
                        @unless ($errors->any())
                            @foreach ($pv['errors'] as $message)
                                <div class="mt-1 text-red-600 dark:text-red-400">{{ $message }}</div>
                            @endforeach
                        @endunless
                    </div>
                @endif

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Close</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">Send for approval</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="reject-overtime" class="w-full max-w-md">
            <form wire:submit="reject" class="space-y-4">
                <flux:heading size="lg">Reject this overtime</flux:heading>
                <flux:textarea wire:model="decisionNote" label="Reason (kept with the request)" rows="2" maxlength="300" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Close</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="danger">Reject</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</section>
