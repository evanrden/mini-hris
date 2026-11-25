<?php

use App\Models\Holiday;
use App\Services\LeaveService;
use Database\Seeders\HolidaySeeder;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Holidays')] class extends Component {
    // A string, not an int: a crafted Livewire update that sets "abc" on an int property is a
    // 500 (review 7, security L1). The URL form ?year=abc was already handled.
    #[Url] public string $year = '';

    // "Add a company holiday" form
    public string $newDate = '';
    public string $newName = '';

    public function mount(): void
    {
        $this->year = $this->validYear($this->year);
    }

    public function updatedYear(): void
    {
        $this->year = $this->validYear($this->year);
    }

    public function shiftYear(int $years): void
    {
        $this->year = $this->validYear((string) ((int) $this->year + ($years <=> 0)));
    }

    private function validYear(string $year): string
    {
        return ctype_digit($year) && (int) $year >= 2000 && (int) $year <= 2100 ? $year : (string) today()->year;
    }

    #[Computed]
    public function holidays()
    {
        return Holiday::whereBetween('date', ["{$this->year}-01-01", "{$this->year}-12-31"])->orderBy('date')->get();
    }

    /** "17 national holidays, 8 cuti bersama, ..." and how many fall on working weekdays. */
    #[Computed]
    public function summary(): array
    {
        $workDays = \App\Support\WorkTime::workDays();
        $counts = $this->holidays->countBy('type');
        $onWorkdays = $this->holidays
            ->filter(fn (Holiday $h) => in_array($h->date->dayOfWeekIso, $workDays, true))
            ->filter(fn (Holiday $h) => $h->type !== Holiday::CUTI_BERSAMA || config('hris.cuti_bersama_off'))
            ->count();

        return [
            'national' => $counts[Holiday::NATIONAL] ?? 0,
            'cuti_bersama' => $counts[Holiday::CUTI_BERSAMA] ?? 0,
            'company' => $counts[Holiday::COMPANY] ?? 0,
            'on_workdays' => $onWorkdays,
            'source' => HolidaySeeder::OFFICIAL[$this->year]['source'] ?? null,
        ];
    }

    public function add(): void
    {
        $this->authorize('manage-hr');

        $this->newName = trim($this->newName);
        $this->validate([
            'newDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31', Rule::unique('holidays', 'date')],
            'newName' => ['required', 'string', 'max:100', 'not_regex:/^[=+\-@]/'],
        ], [
            'newDate.unique' => 'That day is already in the calendar.',
            'newName.not_regex' => 'The name cannot start with = + - or @.',
        ], ['newDate' => 'date', 'newName' => 'name']);

        if ($closed = app(\App\Services\PayrollPeriods::class)->firstClosed($this->newDate)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['newDate' => \App\Services\PayrollPeriods::refusal($closed, 'the days off in that month')]);
        }
        $holiday = Holiday::create(['date' => $this->newDate, 'name' => $this->newName, 'type' => Holiday::COMPANY]);
        $recount = app(LeaveService::class)->recountDay($holiday->date, auth()->user(), "{$holiday->name} added as a holiday");

        Flux::toast(variant: 'success', text: "{$holiday->name} on {$holiday->date->translatedFormat('d M Y')} is now a day off.".$this->leaveNote($recount));
        $this->warnShort($recount);
        $this->year = (string) $holiday->date->year;
        $this->reset('newDate', 'newName');
        unset($this->holidays, $this->summary);
    }

    /** Only company holidays can be removed; the official calendar comes from the SKB. */
    public function remove(int $id): void
    {
        $this->authorize('manage-hr');

        $holiday = Holiday::where('type', Holiday::COMPANY)->findOrFail($id);
        if ($closed = app(\App\Services\PayrollPeriods::class)->firstClosed($holiday->date)) {
            Flux::toast(variant: 'danger', text: \App\Services\PayrollPeriods::refusal($closed, 'the days off in that month'));

            return;
        }
        $holiday->delete();
        $recount = app(LeaveService::class)->recountDay($holiday->date, auth()->user(), "{$holiday->name} removed from the holidays");

        Flux::toast(variant: 'success', text: "{$holiday->name} removed: {$holiday->date->translatedFormat('d M Y')} is a normal day again.".$this->leaveNote($recount));
        $this->warnShort($recount);
        unset($this->holidays, $this->summary);
    }

    /** @param array{changed: int, cancelled: int, short: list<string>} $recount */
    private function leaveNote(array $recount): string
    {
        $n = $recount['changed'] + $recount['cancelled'];

        return $n ? " Leave over that day was counted again ({$n} ".str('request')->plural($n).').' : '';
    }

    /** @param array{changed: int, cancelled: int, short: list<string>} $recount */
    private function warnShort(array $recount): void
    {
        if ($recount['short']) {
            Flux::toast(variant: 'warning', duration: 0, heading: 'Check leave',
                text: 'Not enough leave left to count that day for: '.implode(', ', $recount['short']).'. Their leave was kept as it was.');
        }
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Holidays</flux:heading>
            <flux:text class="mt-1">
                Days off for everyone. Nobody is absent or late on them.
            </flux:text>
        </div>
        <div class="flex items-center gap-2">
            <flux:button icon="chevron-left" wire:click="shiftYear(-1)" aria-label="Previous year" />
            <div class="w-20 text-center text-lg font-semibold tabular-nums">{{ $year }}</div>
            <flux:button icon="chevron-right" wire:click="shiftYear(1)" aria-label="Next year" />
        </div>
    </div>

    @php
        $s = $this->summary;
        $plural = fn (string $word, int $n) => $n.' '.\Illuminate\Support\Str::plural($word, $n);
    @endphp
    <flux:text>
        {{ $plural('national holiday', $s['national']) }}, {{ $s['cuti_bersama'] }} cuti bersama, {{ $plural('company holiday', $s['company']) }} &middot; {{ $s['on_workdays'] }} {{ $s['on_workdays'] === 1 ? 'falls' : 'fall' }} on working days.
        @if ($this->summary['source'])
            <span class="text-xs">Source: {{ $this->summary['source'] }}.</span>
        @endif
    </flux:text>

    @if (! $this->summary['source'] && ! $this->summary['national'])
        <flux:callout icon="information-circle" heading="No official calendar for {{ $year }} yet">
            <flux:callout.text>The government publishes next year's national holidays and cuti bersama every September (SKB 3 Menteri).</flux:callout.text>
        </flux:callout>
    @endif

    <div wire:loading.class="opacity-50" wire:target="shiftYear,year,add,remove">
        <flux:table>
            <flux:table.columns>
                <flux:table.column>Date</flux:table.column>
                <flux:table.column>Holiday</flux:table.column>
                <flux:table.column>Type</flux:table.column>
                <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->holidays as $h)
                    <flux:table.row :key="$h->id">
                        <flux:table.cell class="whitespace-nowrap tabular-nums {{ $h->date->isPast() && ! $h->date->isToday() ? 'text-zinc-400' : '' }}">{{ $h->date->translatedFormat('D, d M Y') }}</flux:table.cell>
                        <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $h->name }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" inset="top bottom" :color="match ($h->type) { 'national' => 'red', 'cuti_bersama' => 'amber', default => 'sky' }">{{ $h->typeLabel() }}</flux:badge>
                            @if ($h->type === 'cuti_bersama' && ! config('hris.cuti_bersama_off'))
                                <flux:badge size="sm" inset="top bottom" color="zinc">Working day here</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            @can('manage-hr')
                                @if ($h->type === 'company')
                                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="remove({{ $h->id }})" wire:confirm="Remove {{ $h->name }}? That day becomes a normal working day." aria-label="Remove {{ $h->name }}" />
                                @endif
                            @endcan
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="4" class="py-10 text-center text-zinc-500">No holidays in {{ $year }}.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>

    @can('manage-hr')
        <form wire:submit="add" class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="lg">Add a company holiday</flux:heading>
            <flux:text class="mt-1 text-xs">For example the company anniversary, or a local holiday at one estate. Everyone gets the day off.</flux:text>
            <div class="mt-3 grid gap-3 sm:grid-cols-[12rem_1fr_auto] sm:items-start">
                <flux:input wire:model="newDate" type="date" label="Date" />
                <flux:input wire:model="newName" label="Name" placeholder="HUT Perusahaan" maxlength="100" />
                <flux:button type="submit" variant="primary" icon="plus" class="sm:mt-6">Add</flux:button>
            </div>
        </form>
    @endcan

    <flux:text class="text-xs">
        Cuti bersama {{ config('hris.cuti_bersama_off') ? 'counts as a day off' : 'is a normal working day' }} here (setting HRIS_CUTI_BERSAMA_OFF).
        Since 28 Oct 2026 it no longer reduces annual leave (UU 27/2026 Pasal 118(6)).
    </flux:text>
</section>
