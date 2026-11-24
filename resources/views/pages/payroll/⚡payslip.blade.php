<?php

use App\Models\Payslip;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * One payslip (slip gaji): every earning and deduction with how it was worked out (PP 36/2021
 * Pasal 53(2)), the company's BPJS on top, and the tax calculation. HR and admin only.
 */
new #[Title('Payslip')] class extends Component {
    #[Locked] public int $payslipId;

    public function mount(int $payslip): void
    {
        $this->payslipId = Payslip::whereKey($payslip)->firstOrFail()->id;
    }

    public function with(): array
    {
        return ['p' => Payslip::with(['run', 'lines'])->findOrFail($this->payslipId)];
    }
}; ?>

<section class="w-full max-w-4xl space-y-6">
    @php
        $rp = fn (int $n) => ($n < 0 ? '−' : '').'Rp '.number_format(abs($n), 0, ',', '.');
        $earnings = $p->lines->where('kind', 'earning');
        $deductions = $p->lines->where('kind', 'deduction');
        $employer = $p->lines->where('kind', 'employer');
        $annual = $p->notes['annual'] ?? null;
        $days = $p->notes['days'] ?? [];
        $statusColor = ['draft' => 'amber', 'locked' => 'blue', 'paid' => 'green'];
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:link :href="route('payroll.index', ['month' => $p->run->month->format('Y-m')])" wire:navigate class="text-sm">&larr; Payroll {{ $p->run->month->format('F Y') }}</flux:link>
            <div class="mt-1 flex items-center gap-2">
                <flux:heading size="xl" level="1">Payslip {{ $p->run->month->format('F Y') }}</flux:heading>
                <flux:badge size="sm" :color="$statusColor[$p->run->status] ?? 'zinc'">{{ $p->run->statusLabel() }}</flux:badge>
            </div>
            @if ($p->settlement_for)
                <flux:text class="mt-1">Final settlement: left in {{ $p->settlement_for->format('F Y') }}, recorded after that month was paid. No salary or BPJS this month.</flux:text>
            @endif
            @if ($p->run->isDraft())
                <flux:text class="mt-1">Draft: it changes when the payroll is calculated again.</flux:text>
            @endif
        </div>
        <flux:button icon="arrow-down-tray" :href="route('payroll.payslip.pdf', $p->id)">PDF</flux:button>
    </div>

    <flux:card class="grid gap-4 sm:grid-cols-3">
        <div>
            <flux:text class="text-xs">Employee</flux:text>
            <div class="font-medium text-zinc-800 dark:text-white">{{ $p->name }}</div>
            <div class="font-mono text-xs text-zinc-500">{{ $p->employee_number }}</div>
        </div>
        <div>
            <flux:text class="text-xs">Position</flux:text>
            <div class="text-zinc-800 dark:text-white">{{ $p->position }}</div>
            <div class="text-xs text-zinc-500">{{ $p->department }} · {{ \App\Models\Employee::STATUSES[$p->employment_status] ?? $p->employment_status }}</div>
        </div>
        <div>
            <flux:text class="text-xs">Tax and bank</flux:text>
            <div class="text-zinc-800 dark:text-white">PTKP {{ $p->ptkp_status }} · {{ \App\Models\Payslip::METHODS[$p->tax_method] ?? $p->tax_method }}</div>
            <div class="text-xs text-zinc-500">{{ $p->bank_name ? $p->bank_name.' '.$p->maskedAccount().($p->bank_account_name ? ', '.$p->bank_account_name : '') : 'No bank account on file' }}</div>
        </div>
    </flux:card>

    @if ($p->warnings())
        <flux:callout variant="warning" icon="exclamation-triangle" heading="To check">
            <flux:callout.text>
                <ul class="list-disc space-y-1 ps-4">
                    @foreach ($p->warnings() as $w)
                        <li>{{ $w }}</li>
                    @endforeach
                </ul>
            </flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid gap-6 md:grid-cols-2">
        @foreach ([['Earnings', $earnings, $p->earnings], ['Deductions', $deductions, $deductions->sum('amount')]] as [$title, $lines, $total])
            <flux:card class="space-y-2">
                <flux:heading>{{ $title }}</flux:heading>
                @forelse ($lines as $l)
                    <div class="flex items-start justify-between gap-4 text-sm">
                        <div>
                            <div class="text-zinc-800 dark:text-white">{{ $l->label }}</div>
                            @if ($l->basis)
                                <div class="text-xs text-zinc-500">{{ $l->basis }}</div>
                            @endif
                        </div>
                        <div class="whitespace-nowrap tabular-nums">{{ $rp($l->amount) }}</div>
                    </div>
                @empty
                    <flux:text class="text-sm">None.</flux:text>
                @endforelse
                <div class="flex justify-between border-t border-zinc-100 pt-2 text-sm font-semibold dark:border-zinc-700">
                    <span>Total</span><span class="tabular-nums">{{ $rp((int) $total) }}</span>
                </div>
            </flux:card>
        @endforeach
    </div>

    <flux:card class="flex flex-wrap items-center justify-between gap-2">
        <flux:heading size="lg">Net pay</flux:heading>
        <div class="text-2xl font-semibold tabular-nums text-zinc-800 dark:text-white">{{ $rp($p->net_pay) }}</div>
    </flux:card>

    <div class="grid gap-6 md:grid-cols-2">
        <flux:card class="space-y-2">
            <flux:heading>Paid by the company on top</flux:heading>
            @forelse ($employer as $l)
                <div class="flex justify-between text-sm"><span>{{ $l->label }}</span><span class="tabular-nums">{{ $rp($l->amount) }}</span></div>
            @empty
                <flux:text class="text-sm">None this month{{ $p->settlement_for ? ': a final settlement has no BPJS' : '' }}.</flux:text>
            @endforelse
            @if ($employer->isNotEmpty())
                <flux:text class="text-xs">JKK, JKM and BPJS Kesehatan count in the PPh 21 gross (PMK 168/2023 Pasal 5).</flux:text>
            @endif
        </flux:card>

        <flux:card class="space-y-2">
            <flux:heading>PPh 21</flux:heading>
            <div class="flex justify-between text-sm"><span>Gross for tax</span><span class="tabular-nums">{{ $rp($p->tax_gross) }}</span></div>
            @if ($annual)
                @foreach ([
                    ['Gross this year ('.$annual['months'].' '.\Illuminate\Support\Str::plural('month', $annual['months']).')', $annual['gross']],
                    ['Biaya jabatan (5%, at most Rp 500.000 a month)', -$annual['biaya_jabatan']],
                    ['Employee JHT and JP', -$annual['pension']],
                    ['PTKP '.$p->ptkp_status, -$annual['ptkp']],
                    ['Taxable income (rounded down)', $annual['pkp']],
                    ['Tax for the year (Pasal 17)', $annual['annual_tax']],
                    ['Withheld in earlier months', -$annual['withheld']],
                ] as [$label, $value])
                    <div class="flex justify-between text-sm"><span>{{ $label }}</span><span class="tabular-nums">{{ $rp($value) }}</span></div>
                @endforeach
            @endif
            <div class="flex justify-between border-t border-zinc-100 pt-2 text-sm font-semibold dark:border-zinc-700">
                <span>{{ $p->pph21 < 0 ? 'Refund this month' : 'PPh 21 this month' }}</span><span class="tabular-nums">{{ $rp(abs($p->pph21)) }}</span>
            </div>
        </flux:card>
    </div>

    @if ($days)
        <flux:text class="text-xs">
            {{ $days['employed'] }} of {{ $days['working'] }} working days employed;
            {{ rtrim(rtrim(number_format((float) $days['absent'], 1, '.', ''), '0'), '.') }} absent;
            {{ rtrim(rtrim(number_format((float) $days['unpaid_leave'], 1, '.', ''), '0'), '.') }} on unpaid leave.
            {{ $days['counted_until'] ? 'Attendance counted up to '.\Carbon\CarbonImmutable::parse($days['counted_until'])->format('j M Y').'.' : '' }}
        </flux:text>
    @endif
</section>
