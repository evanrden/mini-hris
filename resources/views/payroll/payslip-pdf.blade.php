@php
    $rp = fn (int $n) => ($n < 0 ? '-' : '').'Rp '.number_format(abs($n), 0, ',', '.');
    $earnings = $p->lines->where('kind', 'earning');
    $deductions = $p->lines->where('kind', 'deduction');
    $employer = $p->lines->where('kind', 'employer');
    $annual = $p->notes['annual'] ?? null;
    // Plain stand-ins for signs the PDF font may not show (•, ·, ×, dashes).
    $t = fn (?string $s) => strtr((string) $s, ['•' => '*', '·' => '-', '×' => 'x', '–' => '-', '−' => '-']);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payslip {{ $p->run->month->format('F Y') }} - {{ $p->name }}</title>
    <style>
        @page { margin: 28px 34px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #222; }
        h1 { font-size: 16px; margin: 0; }
        .muted { color: #666; }
        .small { font-size: 8.5px; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 3px 4px; vertical-align: top; }
        .head td { padding: 0; }
        .box { border: 1px solid #ccc; margin-top: 10px; }
        .box th { background: #f2f2f2; text-align: left; font-size: 10px; border-bottom: 1px solid #ccc; }
        .num { text-align: right; white-space: nowrap; }
        .total td { border-top: 1px solid #ccc; font-weight: bold; }
        .net { margin-top: 10px; border: 2px solid #222; padding: 6px 8px; font-size: 13px; font-weight: bold; }
        .draft { color: #b45309; font-weight: bold; }
        .cols td.col { width: 50%; padding: 0; }
        .cols td.col:first-child { padding-right: 6px; }
        .cols td.col:last-child { padding-left: 6px; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td>
                <h1>{{ $company }}</h1>
                <div class="muted">Payslip (slip gaji) - {{ $p->run->month->format('F Y') }}{{ $p->settlement_for ? ' - final settlement, left in '.$p->settlement_for->format('F Y') : '' }}</div>
            </td>
            <td class="num">
                @if ($p->run->isDraft())
                    <div class="draft">DRAFT: not final</div>
                @elseif ($p->run->isPaid())
                    <div>Paid on {{ $p->run->pay_date?->format('j F Y') }}</div>
                @endif
                <div class="muted small">Period {{ $p->run->month->format('j M') }} - {{ $p->run->month->endOfMonth()->format('j M Y') }}</div>
            </td>
        </tr>
    </table>

    <table class="box">
        <tr>
            <td><span class="muted">Employee</span><br><strong>{{ $p->name }}</strong><br>{{ $p->employee_number }}</td>
            <td><span class="muted">Position</span><br>{{ $p->position }}<br>{{ $p->department }}</td>
            <td><span class="muted">Tax</span><br>PTKP {{ $p->ptkp_status }}<br>{{ \App\Models\Payslip::METHODS[$p->tax_method] ?? $p->tax_method }}</td>
            <td><span class="muted">Paid to</span><br>{{ $p->bank_name ?: '-' }} {{ $t($p->maskedAccount()) }}<br>{{ $p->bank_account_name }}</td>
        </tr>
    </table>

    <table class="cols">
        <tr>
            @foreach ([['Earnings', $earnings, $p->earnings], ['Deductions', $deductions, (int) $deductions->sum('amount')]] as [$title, $lines, $total])
                <td class="col">
                    <table class="box">
                        <tr><th colspan="2">{{ $title }}</th></tr>
                        @forelse ($lines as $l)
                            <tr>
                                <td>{{ $t($l->label) }}@if ($l->basis)<br><span class="muted small">{{ $t($l->basis) }}</span>@endif</td>
                                <td class="num">{{ $rp($l->amount) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="muted">None</td></tr>
                        @endforelse
                        <tr class="total"><td>Total</td><td class="num">{{ $rp($total) }}</td></tr>
                    </table>
                </td>
            @endforeach
        </tr>
    </table>

    <div class="net">
        <table><tr><td>Net pay (take-home)</td><td class="num">{{ $rp($p->net_pay) }}</td></tr></table>
    </div>

    <table class="cols">
        <tr>
            <td class="col">
                <table class="box">
                    <tr><th colspan="2">Paid by the company on top (BPJS)</th></tr>
                    @foreach ($employer as $l)
                        <tr><td>{{ $l->label }}</td><td class="num">{{ $rp($l->amount) }}</td></tr>
                    @endforeach
                </table>
            </td>
            <td class="col">
                <table class="box">
                    <tr><th colspan="2">PPh 21</th></tr>
                    <tr><td>Gross for tax</td><td class="num">{{ $rp($p->tax_gross) }}</td></tr>
                    @if ($annual)
                        <tr><td>Gross this year ({{ $annual['months'] }} months)</td><td class="num">{{ $rp($annual['gross']) }}</td></tr>
                        <tr><td>Biaya jabatan</td><td class="num">{{ $rp(-$annual['biaya_jabatan']) }}</td></tr>
                        <tr><td>Employee JHT and JP</td><td class="num">{{ $rp(-$annual['pension']) }}</td></tr>
                        <tr><td>PTKP</td><td class="num">{{ $rp(-$annual['ptkp']) }}</td></tr>
                        <tr><td>Taxable income</td><td class="num">{{ $rp($annual['pkp']) }}</td></tr>
                        <tr><td>Tax for the year</td><td class="num">{{ $rp($annual['annual_tax']) }}</td></tr>
                        <tr><td>Withheld in earlier months</td><td class="num">{{ $rp(-$annual['withheld']) }}</td></tr>
                    @endif
                    <tr class="total"><td>{{ $p->pph21 < 0 ? 'Refund this month' : 'This month' }}</td><td class="num">{{ $rp(abs($p->pph21)) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <p class="muted small" style="margin-top: 14px;">
        This payslip lists every part of the wage (PP 36/2021 Pasal 53). Questions about it go to HR; wage
        information is confidential (Pasal 52). Made with Mini HRIS on {{ now()->format('j M Y') }}.
    </p>
</body>
</html>
