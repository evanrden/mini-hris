<?php

namespace App\Http\Controllers;

use App\Models\PayrollRun;
use App\Services\PayrollExports;
use Illuminate\Http\RedirectResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Payroll files for a month (HR and admin only: the route needs view-salary). The summary can be
 * downloaded from a draft to check it; the bank, BPJS and Coretax files only once the month is
 * locked, so nobody pays or reports numbers that can still change.
 */
class PayrollExportController extends Controller
{
    public const KINDS = ['summary', 'bank', 'bpjs', 'bpmp-xml', 'bpmp-xlsx'];

    public function __invoke(int $run, string $kind, PayrollExports $exports): BinaryFileResponse|RedirectResponse
    {
        $run = PayrollRun::findOrFail($run);
        $back = redirect()->route('payroll.index', ['month' => $run->month->format('Y-m')]);
        $month = $run->month->format('Y-m');

        if ($kind !== 'summary' && $run->isDraft()) {
            return $back->with('export_error', 'Lock the month first: the bank, BPJS and Coretax files are made from final payslips.');
        }

        try {
            [$path, $name, $type] = match ($kind) {
                'summary' => [$exports->summary($run), "payroll-{$month}.xlsx", null],
                'bank' => [$exports->bank($run)['path'], "bank-transfer-{$month}.csv", 'text/csv; charset=UTF-8'],
                'bpjs' => [$exports->bpjs($run), "bpjs-{$month}.xlsx", null],
                'bpmp-xml' => [$exports->bpmpXml($run), "coretax-bpmp-{$month}.xml", 'application/xml'],
                'bpmp-xlsx' => [$exports->bpmpXlsx($run), "coretax-bpmp-{$month}.xlsx", null],
                default => abort(404),   // the route only lets KINDS through
            };
        } catch (RuntimeException $e) {
            return $back->with('export_error', $e->getMessage());
        }

        return response()->download($path, $name, $type ? ['Content-Type' => $type] : [])->deleteFileAfterSend();
    }
}
