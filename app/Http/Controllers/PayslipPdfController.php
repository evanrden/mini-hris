<?php

namespace App\Http\Controllers;

use App\Models\Payslip;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * The payslip as a PDF (slip gaji) to print or send. HR and admin only (the route needs
 * view-salary). The bank account is masked, as on screen.
 */
class PayslipPdfController extends Controller
{
    public function __invoke(int $payslip): Response
    {
        $p = Payslip::with(['run', 'lines'])->findOrFail($payslip);
        $name = 'Payslip '.$p->run->month->format('Y-m').' '.$p->employee_number.'.pdf';

        return Pdf::loadView('payroll.payslip-pdf', ['p' => $p, 'company' => config('app.name')])
            ->setPaper('a4')
            ->setOption(['isFontSubsettingEnabled' => true])   // only the letters used: ~50 KB, not ~900 KB
            ->download($name);
    }
}
