<?php

use App\Enums\Role;
use App\Models\Employee;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Services\PayrollService;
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
 * Payroll (penggajian): one run per month. Calculate (as often as needed while it is a draft),
 * check the payslips and their warnings, add THR, bonuses and deductions, lock, mark paid.
 * Rules: docs/research/16. HR and admin only (the route needs view-salary).
 */
new #[Title('Payroll')] class extends Component {
    use WithPagination;

    private const PICKER_LIMIT = 50;

    /** Payslips a page: a month of 1,000 people was a 4 MB page before (review 7, data M3). */
    private const PER_PAGE = 50;

    #[Url] public string $month = '';
    #[Url] public string $tab = 'payslips';   // payslips | items | history
    #[Url] public string $search = '';

    // Add-item form
    public string $pickerSearch = '';
    public string $employee_id = '';
    public string $type = 'bonus';
    public string $deduction_kind = '';
    public string $amount = '';
    public string $note = '';

    // Unlock and paid forms
    public string $unlockReason = '';
    public string $payDate = '';

    #[Locked] public bool $isAdmin = false;

    public function mount(): void
    {
        $this->isAdmin = auth()->user()->role === Role::Admin;
        $this->normalise();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['month', 'tab', 'search'], true)) {
            $this->normalise();
            $this->resetPage();
            unset($this->run, $this->payslips, $this->items, $this->warned, $this->countedUntil);
        }
    }

    private function normalise(): void
    {
        $valid = preg_match('/^(\d{4})-(\d{2})$/', $this->month, $m) && checkdate((int) $m[2], 1, (int) $m[1]) && (int) $m[1] >= 2024 && (int) $m[1] <= 2100;
        $this->month = $valid ? $this->month : today()->format('Y-m');
        $this->tab = in_array($this->tab, ['payslips', 'items', 'history'], true) ? $this->tab : 'payslips';
        $this->search = mb_substr($this->search, 0, 100);
    }

    private function monthStart(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->month.'-01');
    }

    // ---- Data --------------------------------------------------------------------------

    #[Computed]
    public function run(): ?PayrollRun
    {
        return PayrollRun::with('calculator:id,name')->where('month', $this->monthStart()->toDateString())->first();
    }

    #[Computed]
    public function payslips()
    {
        if (! $this->run) {
            return Payslip::whereKey(0)->paginate(self::PER_PAGE);   // an empty page, so the table still has a paginator
        }

        return $this->run->payslips()
            ->when(trim($this->search) !== '', fn ($q) => $q->whereIn('employee_id', Employee::search(trim($this->search))->select('id')))
            ->orderBy('name')->orderBy('id')
            ->paginate(self::PER_PAGE, ['id', 'employee_id', 'employee_number', 'name', 'department', 'position', 'employment_status', 'tax_method', 'settlement_for',
                'ptkp_status', 'ter_rate_bp', 'earnings', 'employee_bpjs', 'employer_bpjs', 'pph21', 'final_tax', 'other_deductions', 'net_pay', 'notes']);
    }

    /** Payslips with a note to check, over the whole run (the list shows one page). */
    #[Computed]
    public function warned(): int
    {
        return $this->run ? $this->run->payslips()->toBase()->whereNotNull('notes')->pluck('notes')
            ->filter(fn ($n) => ! empty(json_decode((string) $n, true)['warnings'] ?? []))->count() : 0;
    }

    /** The last day the attendance of a draft run was counted up to (the same on every payslip). */
    #[Computed]
    public function countedUntil(): ?string
    {
        $notes = $this->run?->isDraft()
            ? $this->run->payslips()->toBase()->whereNull('settlement_for')->orderBy('id')->value('notes')
            : null;

        return json_decode((string) $notes, true)['days']['counted_until'] ?? null;
    }

    /** Totals over the whole run, whatever the search. */
    #[Computed]
    public function totals(): array
    {
        $q = $this->run?->payslips()->toBase();

        return [
            'count' => $q ? (int) $q->count() : 0,
            'earnings' => $q ? (int) $q->sum('earnings') : 0,
            'employee_bpjs' => $q ? (int) $q->sum('employee_bpjs') : 0,
            'employer_bpjs' => $q ? (int) $q->sum('employer_bpjs') : 0,
            'pph21' => $q ? (int) $q->sum('pph21') + (int) $q->sum('final_tax') : 0,
            'net_pay' => $q ? (int) $q->sum('net_pay') : 0,
        ];
    }

    /**
     * What the export files will leave out, so HR sees it before downloading.
     *
     * @return array{bank: list<string>, bpmp: list<string>, bpmp_error: ?string}
     */
    #[Computed]
    public function exportChecks(): array
    {
        if (! $this->run || $this->run->isDraft()) {
            return ['bank' => [], 'bpmp' => [], 'bpmp_error' => null];
        }
        $exports = app(\App\Services\PayrollExports::class);
        $bank = $exports->bankSkipped($this->run);
        try {
            return ['bank' => $bank, 'bpmp' => $exports->bpmpRows($this->run)['skipped'], 'bpmp_error' => null];
        } catch (\RuntimeException $e) {
            return ['bank' => $bank, 'bpmp' => [], 'bpmp_error' => $e->getMessage()];
        }
    }

    #[Computed]
    public function items()
    {
        return PayrollItem::with(['employee:id,name,employee_number'])
            ->where('month', $this->monthStart()->toDateString())
            ->orderBy('id')->get();
    }

    #[Computed]
    public function pickerEmployees()
    {
        $start = $this->monthStart();

        return Employee::whereDate('join_date', '<=', $start->endOfMonth()->toDateString())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $start->toDateString()))
            ->search(trim($this->pickerSearch))->orderBy('name')->limit(self::PICKER_LIMIT)->get(['id', 'name', 'employee_number']);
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
    }

    private function editable(): bool
    {
        return $this->run === null || $this->run->isDraft();
    }

    private function fail(ValidationException $e): void
    {
        Flux::toast(variant: 'danger', text: collect($e->errors())->flatten()->first());
    }

    private function refresh(): void
    {
        unset($this->run, $this->payslips, $this->totals, $this->items, $this->exportChecks, $this->warned, $this->countedUntil);

        // A recalculation can make the run shorter (a leaver no longer gets a payslip). Without
        // this, page 3 of the old list stays selected and the table looks empty (review 8, M1).
        $this->resetPage();
    }

    // ---- Run actions -------------------------------------------------------------------

    public function calculate(PayrollService $service): void
    {
        $this->authorize('manage-hr');
        try {
            $run = $service->calculate($this->monthStart(), auth()->user());
        } catch (ValidationException $e) {
            $this->fail($e);

            return;
        }
        $this->refresh();
        Flux::toast(variant: 'success', text: "Calculated {$run->payslips()->count()} payslips for {$run->month->format('F Y')}.");
    }

    public function lock(PayrollService $service): void
    {
        $this->authorize('manage-hr');
        if (! $this->run) {
            return;   // nothing calculated yet: don't create an empty run
        }
        try {
            $run = $service->lock($this->run, auth()->user());
        } catch (ValidationException $e) {
            $this->fail($e);

            return;
        }
        $this->refresh();
        Flux::toast(variant: 'success', text: "{$run->month->format('F Y')} is locked: the payslips are final.");
    }

    public function openUnlock(): void
    {
        $this->authorize('manage-hr');
        $this->reset('unlockReason');
        $this->resetValidation();
        Flux::modal('payroll-unlock')->show();
    }

    public function unlock(PayrollService $service): void
    {
        $this->authorize('manage-hr');
        $this->resetValidation();   // an earlier "too short" stays otherwise
        if (! $this->run) {
            return;
        }
        try {
            $service->unlock($this->run, auth()->user(), $this->unlockReason);
        } catch (ValidationException $e) {
            if (isset($e->errors()['reason'])) {
                throw ValidationException::withMessages(['unlockReason' => $e->errors()['reason']]);   // under the field
            }
            Flux::modal('payroll-unlock')->close();
            $this->fail($e);

            return;
        }
        Flux::modal('payroll-unlock')->close();
        $this->refresh();
        Flux::toast(text: 'Unlocked: the run is a draft again.');
    }

    public function openPaid(): void
    {
        $this->authorize('manage-hr');
        $this->payDate = today()->toDateString();
        $this->resetValidation();
        Flux::modal('payroll-paid')->show();
    }

    public function markPaid(PayrollService $service): void
    {
        $this->authorize('manage-hr');
        $this->validate(['payDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->monthStart()->toDateString(),
            'before_or_equal:'.today()->toDateString()]], ['payDate.*' => 'Enter the day the money went out: from '.$this->monthStart()->format('j M Y').' up to today.']);
        if (! $this->run) {
            return;
        }
        try {
            $service->markPaid($this->run, auth()->user(), $this->payDate);
        } catch (ValidationException $e) {
            Flux::modal('payroll-paid')->close();
            $this->fail($e);

            return;
        }
        Flux::modal('payroll-paid')->close();
        $this->refresh();
        Flux::toast(variant: 'success', text: 'Marked paid. A paid run is final: fix any mistake in next month.');
    }

    // ---- Items -------------------------------------------------------------------------

    public function openItem(?int $employeeId = null): void
    {
        $this->authorize('manage-hr');
        $this->reset('pickerSearch', 'employee_id', 'deduction_kind', 'amount', 'note');
        $this->type = 'bonus';
        if ($employeeId) {
            $employee = Employee::find($employeeId);
            $this->pickerSearch = (string) $employee?->employee_number;
            unset($this->pickerEmployees);
            $this->employee_id = (string) $employee?->id;
        }
        $this->resetValidation();
        Flux::modal('payroll-item')->show();
    }

    public function saveItem(PayrollService $service): void
    {
        $this->authorize('manage-hr');
        $this->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'type' => ['required', 'in:'.implode(',', array_keys(PayrollItem::TYPES))],
            'amount' => $this->type === 'waive_absence' ? ['nullable'] : ['required', 'integer', 'min:1', 'max:10000000000'],
            'note' => ['required', 'string', 'min:3', 'max:300'],
        ], ['employee_id.required' => 'Choose the employee.', 'amount.*' => 'Enter the amount in rupiah, above 0.', 'note.*' => 'Write what it is for.']);

        try {
            $item = $service->addItem($this->monthStart(), ['employee_id' => (int) $this->employee_id, 'type' => $this->type,
                'amount' => (int) $this->amount, 'deduction_kind' => $this->deduction_kind ?: null, 'note' => $this->note], auth()->user());
        } catch (ValidationException $e) {
            $errors = $e->errors();
            if (isset($errors['item'])) {
                Flux::modal('payroll-item')->close();
                $this->fail($e);

                return;
            }
            throw $e;
        }

        Flux::modal('payroll-item')->close();
        unset($this->items);
        Flux::toast(variant: 'success', text: "Added: {$item->label()} for {$item->employee->name}. Calculate again to see it on the payslip.");
    }

    public function removeItem(int $id, PayrollService $service): void
    {
        $this->authorize('manage-hr');
        $item = PayrollItem::find($id);
        if (! $item) {
            return;
        }
        try {
            $service->removeItem($item);
        } catch (ValidationException $e) {
            $this->fail($e);

            return;
        }
        unset($this->items);
        Flux::toast(text: 'Removed. Calculate again to update the payslip.');
    }
}; ?>

<section class="w-full space-y-6">
    @php
        $canManage = auth()->user()->can('manage-hr');
        $rp = fn (int $n) => ($n < 0 ? '−' : '').'Rp '.number_format(abs($n), 0, ',', '.');
        $run = $this->run;
        $statusColor = ['draft' => 'amber', 'locked' => 'blue', 'paid' => 'green'];
        $warned = $this->warned;
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Payroll</flux:heading>
            <flux:text class="mt-1">Penggajian: one run per month, from the attendance, leave and overtime. PPh 21 by TER, BPJS on the monthly wage.</flux:text>
        </div>
        <div class="flex items-end gap-3">
            <flux:button size="sm" variant="ghost" icon="clock" :href="route('payroll.tax-before', ['year' => $this->monthStart()->year])" wire:navigate>Tax before Mini HRIS</flux:button>
            <div class="w-44">
                <flux:input wire:model.live="month" type="month" aria-label="Month" />
            </div>
        </div>
    </div>

    <flux:card class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <flux:heading size="lg">{{ $this->monthStart()->format('F Y') }}</flux:heading>
                    @if ($run)
                        <flux:badge size="sm" :color="$statusColor[$run->status] ?? 'zinc'">{{ $run->statusLabel() }}</flux:badge>
                    @endif
                </div>
                <flux:text class="text-sm">
                    @if (! $run)
                        No payroll for this month yet.
                    @elseif ($run->isPaid())
                        Paid on {{ $run->pay_date?->format('j M Y') }}. Final: a mistake is fixed with an item in the next month.
                    @elseif ($run->isLocked())
                        Locked {{ $run->locked_at?->format('j M Y, H:i') }}: the payslips are final.
                    @else
                        Draft{{ $run->calculated_at ? ', calculated '.$run->calculated_at->format('j M Y, H:i').($run->calculator ? ' by '.$run->calculator->name : '') : '' }}. Calculate again after changes to attendance, leave, overtime or items.
                    @endif
                </flux:text>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($run && $this->totals['count'])
                    <flux:dropdown position="bottom" align="end">
                        <flux:button icon="arrow-down-tray" icon:trailing="chevron-down">Files</flux:button>
                        <flux:menu>
                            <flux:menu.item icon="table-cells" :href="route('payroll.export', [$run->id, 'summary'])">Payroll summary (Excel){{ $run->isDraft() ? ', draft' : '' }}</flux:menu.item>
                            @unless ($run->isDraft())
                                <flux:menu.item icon="building-library" :href="route('payroll.export', [$run->id, 'bank'])">Bank transfer list (CSV)</flux:menu.item>
                                <flux:menu.item icon="shield-check" :href="route('payroll.export', [$run->id, 'bpjs'])">BPJS contributions (Excel)</flux:menu.item>
                                <flux:menu.item icon="document-arrow-up" :href="route('payroll.export', [$run->id, 'bpmp-xml'])">Coretax e-Bupot BPMP (XML to upload)</flux:menu.item>
                                <flux:menu.item icon="document-text" :href="route('payroll.export', [$run->id, 'bpmp-xlsx'])">Coretax e-Bupot BPMP (Excel to check)</flux:menu.item>
                            @endunless
                        </flux:menu>
                    </flux:dropdown>
                @endif
            @if ($canManage)
                    @if (! $run || $run->isDraft())
                        <flux:button icon="calculator" wire:click="calculate" wire:loading.attr="disabled" wire:target="calculate">{{ $run ? 'Calculate again' : 'Calculate payroll' }}</flux:button>
                        @if ($run && $this->totals['count'] && today()->lt($run->lockableFrom()))
                            <flux:tooltip content="Every working day must be over, so all absent days are counted.">
                                <flux:button variant="primary" icon="lock-closed" disabled>Lock from {{ $run->lockableFrom()->format('j M') }}</flux:button>
                            </flux:tooltip>
                        @elseif ($run && $this->totals['count'])
                            <flux:button variant="primary" icon="lock-closed" wire:click="lock" wire:loading.attr="disabled" wire:target="lock"
                                wire:confirm="Lock {{ $this->monthStart()->format('F Y') }}? It is calculated one last time and the payslips become final.">Lock</flux:button>
                        @endif
                    @elseif ($run->isLocked())
                        @if ($isAdmin)
                            <flux:button icon="lock-open" wire:click="openUnlock">Unlock</flux:button>
                        @endif
                        <flux:button variant="primary" icon="check" wire:click="openPaid">Mark paid</flux:button>
                    @endif
            @endif
            </div>
        </div>

        @if (session('export_error'))
            <flux:callout variant="danger" icon="exclamation-triangle" :heading="session('export_error')" />
        @endif
        @php $checks = $this->exportChecks; @endphp
        @if ($checks['bpmp_error'] || $checks['bpmp'] || $checks['bank'])
            <div class="space-y-1 text-sm text-zinc-600 dark:text-zinc-300">
                @if ($checks['bpmp_error'])
                    <div>Coretax file: {{ $checks['bpmp_error'] }}</div>
                @elseif ($checks['bpmp'])
                    <div title="{{ implode('; ', $checks['bpmp']) }}">Coretax BPMP leaves out {{ count($checks['bpmp']) }} {{ \Illuminate\Support\Str::plural('person', count($checks['bpmp'])) }}: {{ \Illuminate\Support\Str::limit(implode('; ', $checks['bpmp']), 220) }}</div>
                @endif
                @if ($checks['bank'])
                    <div>Bank list leaves out {{ count($checks['bank']) }}: {{ \Illuminate\Support\Str::limit(implode('; ', $checks['bank']), 220) }}</div>
                @endif
            </div>
        @endif

        @php $until = $this->countedUntil; @endphp
        @if ($run?->isDraft() && $this->totals['count'] && $until !== $this->monthStart()->endOfMonth()->toDateString())
            <flux:text class="text-sm text-amber-700 dark:text-amber-400">
                Attendance is counted up to {{ $until ? \Carbon\CarbonImmutable::parse($until)->format('j M Y') : 'no day yet' }}: absent days after that aren't in yet. It can be locked from {{ $run->lockableFrom()->format('j M Y') }}.
            </flux:text>
        @endif

        @if ($run && $this->totals['count'])
            <div class="grid grid-cols-2 gap-3 border-t border-zinc-100 pt-3 sm:grid-cols-3 lg:grid-cols-6 dark:border-zinc-700">
                @foreach ([
                    // With a search typed the table shows a few rows, so say which number this is.
                    [$this->search === '' ? 'Payslips' : 'Payslips (all, not only the search)', (string) $this->totals['count']],
                    ['Earnings', $rp($this->totals['earnings'])],
                    ['Employee BPJS', $rp($this->totals['employee_bpjs'])],
                    ['PPh 21 (after refunds)', $rp($this->totals['pph21'])],
                    ['Net pay', $rp($this->totals['net_pay'])],
                    ['Company BPJS', $rp($this->totals['employer_bpjs'])],
                ] as [$label, $value])
                    <div>
                        <flux:text class="text-xs">{{ $label }}</flux:text>
                        <div class="font-semibold tabular-nums text-zinc-800 dark:text-white">{{ $value }}</div>
                    </div>
                @endforeach
            </div>
        @endif
    </flux:card>

    <div class="flex flex-wrap items-center gap-3">
        <flux:radio.group wire:model.live="tab" variant="segmented">
            <flux:radio value="payslips" label="Payslips" />
            <flux:radio value="items" label="Items{{ $this->items->count() ? ' ('.$this->items->count().')' : '' }}" />
            <flux:radio value="history" label="History" />
        </flux:radio.group>
        @if ($tab === 'payslips')
            <div class="w-full sm:w-64">
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search employee" maxlength="100" clearable />
            </div>
            @if ($warned)
                <flux:badge color="amber" icon="exclamation-triangle">{{ $warned }} {{ \Illuminate\Support\Str::plural('payslip', $warned) }} with notes to check</flux:badge>
            @endif
        @elseif ($tab === 'items' && $canManage && $this->editable())
            <flux:button size="sm" icon="plus" wire:click="openItem">Add item</flux:button>
        @endif
    </div>

    @if ($tab === 'payslips')
        <div wire:loading.class="opacity-50" wire:target="search,calculate,lock">
            <flux:table :paginate="$this->payslips">
                <flux:table.columns>
                    <flux:table.column>Employee</flux:table.column>
                    <flux:table.column align="end">Earnings</flux:table.column>
                    <flux:table.column align="end" class="hidden md:table-cell">BPJS</flux:table.column>
                    <flux:table.column align="end">PPh 21</flux:table.column>
                    <flux:table.column align="end" class="hidden lg:table-cell" title="Absent days, unpaid leave, loan repayments and final tax">Other cuts</flux:table.column>
                    <flux:table.column align="end">Net pay</flux:table.column>
                    <flux:table.column><span class="sr-only">Open</span></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->payslips as $p)
                        @php $warnings = $p->notes['warnings'] ?? []; @endphp
                        <flux:table.row :key="'ps-'.$p->id">
                            <flux:table.cell class="max-w-56 whitespace-normal">
                                <div class="font-medium text-zinc-800 dark:text-white">{{ $p->name }}</div>
                                <div class="text-xs text-zinc-500"><span class="font-mono">{{ $p->employee_number }}</span>{{ $p->department ? ' · '.$p->department : '' }}</div>
                                @if ($p->settlement_for)
                                    <flux:badge size="sm" color="zinc" class="mt-0.5">Final settlement: left in {{ $p->settlement_for->format('F Y') }}</flux:badge>
                                @endif
                                @if ($warnings)
                                    <div class="mt-0.5 text-xs text-amber-700 dark:text-amber-400" title="{{ implode(' ', $warnings) }}">{{ count($warnings) }} {{ \Illuminate\Support\Str::plural('note', count($warnings)) }} to check</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end" class="whitespace-nowrap tabular-nums">{{ $rp($p->earnings) }}</flux:table.cell>
                            <flux:table.cell align="end" class="hidden whitespace-nowrap tabular-nums md:table-cell">{{ $rp($p->employee_bpjs) }}</flux:table.cell>
                            <flux:table.cell align="end" class="whitespace-nowrap tabular-nums">
                                <div @class(['text-green-700 dark:text-green-400' => $p->pph21 < 0])>{{ $rp($p->pph21) }}</div>
                                <div class="text-xs text-zinc-500">{{ match ($p->tax_method) { 'ter' => 'TER '.rtrim(rtrim(number_format($p->ter_rate_bp / 100, 2, '.', ''), '0'), '.').'%', 'annual' => 'Yearly', default => 'Intern' } }}</div>
                            </flux:table.cell>
                            @php
                                // Everything else taken off the pay, absent days and unpaid leave
                                // included: those live only in the payslip lines, so the columns
                                // could not explain the net pay without them (review 8, data M1).
                                $cuts = $p->earnings - $p->employee_bpjs - $p->pph21 - $p->net_pay;
                            @endphp
                            <flux:table.cell align="end" class="hidden whitespace-nowrap tabular-nums lg:table-cell">{{ $cuts ? $rp($cuts) : '–' }}</flux:table.cell>
                            <flux:table.cell align="end" class="whitespace-nowrap font-medium tabular-nums">{{ $rp($p->net_pay) }}</flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:button size="sm" variant="ghost" icon="document-text" :href="route('payroll.payslip', $p->id)" wire:navigate aria-label="Open the payslip of {{ $p->name }}">Payslip</flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="7" class="py-10 text-center text-zinc-500">
                                {{ $run ? 'No payslips match.' : 'Calculate the payroll to see the payslips.' }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    @elseif ($tab === 'items')
        <flux:table>
            <flux:table.columns>
                <flux:table.column>Employee</flux:table.column>
                <flux:table.column>Item</flux:table.column>
                <flux:table.column align="end">Amount</flux:table.column>
                <flux:table.column>Note</flux:table.column>
                @if ($canManage && $this->editable())
                    <flux:table.column><span class="sr-only">Remove</span></flux:table.column>
                @endif
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->items as $item)
                    <flux:table.row :key="'item-'.$item->id">
                        <flux:table.cell class="max-w-52 whitespace-normal">
                            <div class="font-medium text-zinc-800 dark:text-white">{{ $item->employee->name }}</div>
                            <div class="font-mono text-xs text-zinc-500">{{ $item->employee->employee_number }}</div>
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$item->type === 'deduction' ? 'red' : ($item->type === 'waive_absence' ? 'zinc' : 'green')">{{ $item->label() }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell align="end" class="whitespace-nowrap tabular-nums">{{ $item->type === 'waive_absence' ? '–' : $rp($item->amount) }}</flux:table.cell>
                        <flux:table.cell class="max-w-72 whitespace-normal text-sm">{{ $item->note }}</flux:table.cell>
                        @if ($canManage && $this->editable())
                            <flux:table.cell align="end">
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeItem({{ $item->id }})"
                                    wire:confirm="Remove this item?" aria-label="Remove this item" />
                            </flux:table.cell>
                        @endif
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="py-10 text-center text-zinc-500">No THR, bonus, deduction or other item this month.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    @else
        <flux:card>
            @if ($run && $run->history)
                <ol class="space-y-2 text-sm">
                    @foreach (array_reverse($run->history) as $h)
                        <li>
                            <span class="tabular-nums text-zinc-500">{{ \Carbon\CarbonImmutable::parse($h['at'])->format('j M Y, H:i') }}</span>
                            <span class="font-medium text-zinc-800 dark:text-white">{{ $h['action'] }}</span> by {{ $h['by'] }}{{ isset($h['note']) ? ': '.$h['note'] : '' }}
                        </li>
                    @endforeach
                </ol>
            @else
                <flux:text>Nothing has happened to this month's payroll yet.</flux:text>
            @endif
        </flux:card>
    @endif

    <flux:text class="text-xs">
        Absent days and unpaid leave: (basic + fixed allowance) &divide; {{ \App\Support\PayrollRules::dayDivisor() }} a day (PP 36/2021 Pasal 17). Joiners and leavers are paid for the working days employed; BPJS is the whole month.
        December and a leaver's last month get the yearly tax calculation (PMK 168/2023). Months lock in order, and only an admin can unlock.
    </flux:text>

    @if ($canManage)
        <flux:modal name="payroll-item" class="w-full max-w-lg">
            <form wire:submit="saveItem" class="space-y-4">
                <flux:heading size="lg">Add an item for {{ $this->monthStart()->format('F Y') }}</flux:heading>

                <div class="space-y-2">
                    <flux:input wire:model.live.debounce.250ms="pickerSearch" icon="magnifying-glass" label="Employee" placeholder="Type a name or employee number" maxlength="60" clearable />
                    <flux:select wire:model="employee_id" aria-label="Choose the employee" placeholder="Choose the employee">
                        @foreach ($this->pickerEmployees as $e)
                            <flux:select.option wire:key="item-pick-{{ $e->id }}" value="{{ $e->id }}">{{ $e->name }} ({{ $e->employee_number }})</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="employee_id" />
                </div>

                <flux:select wire:model.live="type" label="What is it?">
                    @foreach (\App\Models\PayrollItem::TYPES as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>

                @if ($type === 'deduction')
                    <flux:select wire:key="deduction-kind" wire:model="deduction_kind" label="Kind of deduction" placeholder="Choose" description="Only these may be taken off a wage (PP 36/2021 Pasal 63), at most half of the pay (Pasal 65).">
                        @foreach (\App\Models\PayrollItem::DEDUCTION_KINDS as $value => $label)
                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
                @if ($type !== 'waive_absence')
                    <flux:input wire:key="item-amount" wire:model="amount" type="number" min="1" step="1000" label="Amount (Rp)" />
                @endif
                <flux:textarea wire:model="note" rows="2" maxlength="300"
                    :label="$type === 'waive_absence' ? 'Reason' : 'Note (shown on the payslip)'"
                    :description="$type === 'deduction' ? 'For rent or a loan, refer to the written agreement (Pasal 63(3)).' : ($type === 'thr' ? 'THR is due at least 7 days before the holiday (PP 36/2021 Pasal 9).' : null)" />

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Close</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveItem">Add</flux:button>
                </div>
            </form>
        </flux:modal>

        @if ($isAdmin)
        <flux:modal name="payroll-unlock" class="w-full max-w-md">
            <form wire:submit="unlock" class="space-y-4">
                <flux:heading size="lg">Unlock {{ $this->monthStart()->format('F Y') }}?</flux:heading>
                <flux:text>The run becomes a draft again and the payslips can change. The reason is kept in the history.</flux:text>
                <flux:textarea wire:model="unlockReason" label="Reason" rows="2" maxlength="300" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Close</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="danger">Unlock</flux:button>
                </div>
            </form>
        </flux:modal>
        @endif

        <flux:modal name="payroll-paid" class="w-full max-w-md">
            <form wire:submit="markPaid" class="space-y-4">
                <flux:heading size="lg">Mark {{ $this->monthStart()->format('F Y') }} as paid</flux:heading>
                <flux:text>After this the run can't be unlocked. Wages must be paid in full on the agreed day (PP 36/2021 Pasal 55); late pay is fined from the 4th day (Pasal 61).</flux:text>
                <flux:input wire:model="payDate" type="date" label="Pay date" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Close</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Mark paid</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</section>
