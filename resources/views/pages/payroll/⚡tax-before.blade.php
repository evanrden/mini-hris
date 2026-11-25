<?php

use App\Models\Employee;
use App\Models\TaxOpeningBalance;
use App\Services\TaxOpeningBalances;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * "Tax before Mini HRIS": pay and PPh 21 of the months this company paid before Mini HRIS ran
 * its payroll, per person and year. December's yearly tax (and a leaver's last month) adds them;
 * without them it holds back any refund (PMK 168/2023 Pasal 10, 15; docs/research/17 §4).
 * HR and admin only (the route needs view-salary); only manage-hr can change it.
 */
new #[Title('Tax before Mini HRIS')] class extends Component {
    use WithPagination;

    /** People a page: a year of 1,000 employees was a 4 MB page before (review 7, data M3). */
    private const PER_PAGE = 50;

    #[Url] public string $year = '';

    #[Locked] public ?int $editingEmployeeId = null;

    public string $from_month = '1';
    public string $to_month = '1';
    public string $tax_gross = '';
    public string $pension = '';
    public string $pph21 = '';
    public string $note = '';

    public function mount(): void
    {
        $this->normalise();
    }

    public function updatedYear(): void
    {
        $this->normalise();
        $this->resetPage();
        unset($this->rows, $this->paged);
    }

    private function normalise(): void
    {
        $this->year = ctype_digit($this->year) && (int) $this->year >= 2024 && (int) $this->year <= 2100 ? $this->year : (string) today()->year;
    }

    /** @return list<array{employee: Employee, from: int, to: int, record: ?TaxOpeningBalance}> */
    #[Computed]
    public function rows(): array
    {
        return app(TaxOpeningBalances::class)->forYear((int) $this->year);
    }

    /**
     * One page of those rows. The whole list is built in one set of queries (the same few for
     * everyone), but only a page of it is rendered.
     *
     * @return LengthAwarePaginator<int, array{employee: Employee, from: int, to: int, record: ?TaxOpeningBalance}>
     */
    #[Computed]
    public function paged(): LengthAwarePaginator
    {
        $rows = $this->rows;
        $page = max(1, (int) $this->getPage());

        return new LengthAwarePaginator(array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE), count($rows), self::PER_PAGE, $page,
            ['path' => Paginator::resolveCurrentPath(), 'pageName' => 'page']);
    }

    public function open(int $employeeId): void
    {
        $this->authorize('manage-hr');
        $row = collect($this->rows)->first(fn (array $r) => $r['employee']->id === $employeeId);
        if (! $row) {
            return;
        }
        $this->editingEmployeeId = $employeeId;
        $record = $row['record'];
        $this->from_month = (string) ($record->from_month ?? $row['from']);
        $this->to_month = (string) ($record->to_month ?? max($row['from'], $row['to']));
        $this->tax_gross = $record ? (string) $record->tax_gross : '';
        $this->pension = $record ? (string) $record->pension : '';
        $this->pph21 = $record ? (string) $record->pph21 : '';
        $this->note = (string) ($record->note ?? '');
        $this->resetValidation();
        Flux::modal('tax-before')->show();
    }

    public function save(TaxOpeningBalances $service): void
    {
        $this->authorize('manage-hr');
        $this->validate([
            'from_month' => ['required', 'integer', 'between:1,12'],
            'to_month' => ['required', 'integer', 'between:1,12'],
            'tax_gross' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'pension' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'pph21' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['tax_gross.*' => 'Enter the amount in rupiah, 0 or more.', 'pension.*' => 'Enter the amount in rupiah, 0 or more.',
            'pph21.*' => 'Enter the amount in rupiah, 0 or more.']);
        if ($this->editingEmployeeId === null) {
            return;
        }

        try {
            $record = $service->save(['employee_id' => $this->editingEmployeeId, 'year' => (int) $this->year,
                'from_month' => (int) $this->from_month, 'to_month' => (int) $this->to_month, 'tax_gross' => (int) $this->tax_gross,
                'pension' => (int) $this->pension, 'pph21' => (int) $this->pph21, 'note' => $this->note], auth()->user());
        } catch (ValidationException $e) {
            if (isset($e->errors()['employee_id'])) {
                Flux::modal('tax-before')->close();
                Flux::toast(variant: 'danger', text: collect($e->errors())->flatten()->first());

                return;
            }
            throw $e;
        }

        Flux::modal('tax-before')->close();
        unset($this->rows, $this->paged);
        Flux::toast(variant: 'success', text: "Saved {$record->period()} for {$record->employee->name}. Calculate December (or the leaving month) again to use it.");
    }

    public function remove(int $id, TaxOpeningBalances $service): void
    {
        $this->authorize('manage-hr');
        $record = TaxOpeningBalance::with('employee')->find($id);
        if (! $record) {
            return;
        }
        try {
            $service->remove($record);
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: collect($e->errors())->flatten()->first());

            return;
        }
        unset($this->rows, $this->paged);
        Flux::toast(text: 'Removed.');
    }
}; ?>

<section class="w-full max-w-5xl space-y-6">
    @php
        $rp = fn (int $n) => 'Rp '.number_format($n, 0, ',', '.');
        $monthName = fn (int $m) => \Carbon\CarbonImmutable::create(2000, $m, 1)->format('F');
        $canManage = auth()->user()->can('manage-hr');
        $missing = collect($this->rows)->whereNull('record')->count();
    @endphp

    <div>
        <flux:link :href="route('payroll.index')" wire:navigate class="text-sm">&larr; Payroll</flux:link>
        <flux:heading size="xl" level="1" class="mt-1">Tax before Mini HRIS</flux:heading>
        <flux:text class="mt-1 max-w-3xl">
            When the company starts using Mini HRIS in the middle of a year, December's yearly tax (and a leaver's last month) must
            still cover the whole year here (PMK 168/2023 Pasal 10 and 15). Enter what each person was paid and taxed in the months
            before. Until then, the yearly tax pays no refund. Income from a previous employer isn't entered here.
        </flux:text>
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <flux:select wire:model.live="year" class="w-32" aria-label="Year">
            @foreach (range(today()->year + 1, 2024) as $y)
                <flux:select.option value="{{ $y }}">{{ $y }}</flux:select.option>
            @endforeach
        </flux:select>
        @if ($missing)
            <flux:badge color="amber" icon="exclamation-triangle">{{ $missing }} {{ \Illuminate\Support\Str::plural('person', $missing) }} not entered yet</flux:badge>
        @endif
    </div>

    @if (! $this->rows)
        <flux:text>Nothing to enter for {{ $year }}: Mini HRIS ran the payroll from the start of the year (or not yet at all).</flux:text>
    @else
        <flux:table :paginate="$this->paged">
            <flux:table.columns>
                <flux:table.column>Employee</flux:table.column>
                <flux:table.column>Months before Mini HRIS</flux:table.column>
                <flux:table.column align="end">Tax gross</flux:table.column>
                <flux:table.column align="end" class="hidden md:table-cell">JHT + JP</flux:table.column>
                <flux:table.column align="end">PPh 21 withheld</flux:table.column>
                @if ($canManage)
                    <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
                @endif
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->paged as $row)
                    @php $r = $row['record']; $e = $row['employee']; @endphp
                    <flux:table.row :key="'tb-'.$e->id">
                        <flux:table.cell class="max-w-56 whitespace-normal">
                            <div class="font-medium">{{ $e->name }}</div>
                            <div class="text-xs text-zinc-500">{{ $e->employee_number }}{{ $e->department ? ' · '.$e->department->name : '' }}</div>
                        </flux:table.cell>
                        <flux:table.cell>
                            @if ($r)
                                {{ $r->period() }}
                            @else
                                <span class="text-amber-700 dark:text-amber-400">Not entered</span>
                                <div class="text-xs text-zinc-500">{{ $monthName($row['from']) }}{{ $row['from'] === $row['to'] ? '' : ' to '.$monthName($row['to']) }}</div>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell align="end" class="whitespace-nowrap tabular-nums">{{ $r ? $rp($r->tax_gross) : '–' }}</flux:table.cell>
                        <flux:table.cell align="end" class="hidden whitespace-nowrap tabular-nums md:table-cell">{{ $r ? $rp($r->pension) : '–' }}</flux:table.cell>
                        <flux:table.cell align="end" class="whitespace-nowrap tabular-nums">{{ $r ? $rp($r->pph21) : '–' }}</flux:table.cell>
                        @if ($canManage)
                            <flux:table.cell align="end" class="whitespace-nowrap">
                                <flux:button size="sm" variant="ghost" wire:click="open({{ $e->id }})">{{ $r ? 'Edit' : 'Enter' }}</flux:button>
                                @if ($r)
                                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="remove({{ $r->id }})" wire:confirm="Remove {{ $e->name }}'s tax before Mini HRIS?" aria-label="Remove" />
                                @endif
                            </flux:table.cell>
                        @endif
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    @if ($canManage)
        <flux:modal name="tax-before" class="w-full max-w-lg">
            <form wire:submit="save" class="space-y-4">
                <flux:heading size="lg">Tax before Mini HRIS, {{ $year }}</flux:heading>
                <flux:text class="text-sm">Totals for the months below, from the old payroll or the BPMP reports sent to Coretax.</flux:text>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model="from_month" label="From">
                        @foreach (range(1, 12) as $m)
                            <flux:select.option value="{{ $m }}">{{ $monthName($m) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="to_month" label="To">
                        @foreach (range(1, 12) as $m)
                            <flux:select.option value="{{ $m }}">{{ $monthName($m) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:input wire:model="tax_gross" type="number" min="0" step="1" label="Tax gross (Rp)"
                    description="All pay in those months, plus the company's BPJS JKK, JKM and Kesehatan (the gross the TER rate was applied to)." />
                <flux:input wire:model="pension" type="number" min="0" step="1" label="Employee's JHT + JP (Rp)" description="The employee's own 2% JHT and 1% JP." />
                <flux:input wire:model="pph21" type="number" min="0" step="1" label="PPh 21 withheld (Rp)" />
                <flux:input wire:model="note" label="Note" maxlength="300" placeholder="e.g. from the old payroll system" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Close</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">Save</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</section>
