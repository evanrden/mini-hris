<?php

namespace App\Http\Controllers;

use App\Services\AttendanceSpreadsheet;
use App\Services\MonthlyRecap;
use App\Services\OvertimeReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AttendanceExportController extends Controller
{
    /**
     * Download attendance as Excel. ?from=YYYY-MM-DD&to=YYYY-MM-DD.
     * Only one of them given = that single day; neither = today.
     */
    public function export(Request $request, AttendanceSpreadsheet $sheet): BinaryFileResponse|RedirectResponse
    {
        $request->merge([
            'from' => $request->query('from') ?: $request->query('to'),
            'to' => $request->query('to') ?: $request->query('from'),
        ]);

        $validator = Validator::make($request->only(['from', 'to']), [
            'from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:from'],
        ], [
            'from.date_format' => 'The start date must be a date like 2026-11-01.',
            'to.date_format' => 'The end date must be a date like 2026-11-30.',
            'from.before_or_equal' => "The start date can't be in the future.",
            'to.before_or_equal' => "The end date can't be in the future.",
            'to.after_or_equal' => 'The end date must be on or after the start date.',
        ]);

        $validator->after(function ($v) use ($request) {
            if ($v->errors()->isEmpty() && $request->filled(['from', 'to'])
                && CarbonImmutable::parse($request->input('from'))->diffInDays(CarbonImmutable::parse($request->input('to'))) >= AttendanceSpreadsheet::MAX_EXPORT_DAYS) {
                $v->errors()->add('to', 'An export can cover at most '.AttendanceSpreadsheet::MAX_EXPORT_DAYS.' days. Export longer periods month by month.');
            }
        });

        if ($validator->fails()) {
            // Back to the attendance page (same day as before), which shows the message.
            $back = $request->query('date');

            return redirect()->route('attendance.index', is_string($back) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $back) ? ['date' => $back] : [])
                ->with('export_error', $validator->errors()->first());
        }

        $from = CarbonImmutable::parse($request->input('from') ?? today()->toDateString());
        $to = CarbonImmutable::parse($request->input('to') ?? $from->toDateString());

        $name = $from->isSameDay($to)
            ? 'attendance-'.$from->toDateString().'.xlsx'
            : 'attendance-'.$from->toDateString().'-to-'.$to->toDateString().'.xlsx';

        return response()->download($sheet->export($from, $to), $name)->deleteFileAfterSend();
    }

    /** The monthly recap as Excel: ?month=YYYY-MM (default this month), optional &department=id. */
    public function recap(Request $request, AttendanceSpreadsheet $sheet, MonthlyRecap $recap): BinaryFileResponse|RedirectResponse
    {
        $month = (string) $request->query('month', today()->format('Y-m'));
        $valid = preg_match('/^(\d{4})-(\d{2})$/', $month, $m) && checkdate((int) $m[2], 1, (int) $m[1]) && $month <= today()->format('Y-m');
        if (! $valid) {
            return redirect()->route('attendance.recap')->with('export_error', 'Choose a month like 2026-11 that is not in the future.');
        }

        $department = $request->query('department');
        $data = $recap->forMonth(CarbonImmutable::parse($month.'-01'), is_string($department) && ctype_digit($department) ? (int) $department : null);

        return response()->download($sheet->exportRecap($data), "attendance-recap-{$month}.xlsx")->deleteFileAfterSend();
    }

    /** Approved overtime of a month with hours, rate hours and pay: ?month=YYYY-MM. HR and admin only (pay). */
    public function overtime(Request $request, AttendanceSpreadsheet $sheet, OvertimeReport $report): BinaryFileResponse|RedirectResponse
    {
        $month = (string) $request->query('month', today()->format('Y-m'));
        if (! preg_match('/^(\d{4})-(\d{2})$/', $month, $m) || ! checkdate((int) $m[2], 1, (int) $m[1]) || (int) $m[1] < 2000 || (int) $m[1] > 2100) {
            return redirect()->route('overtime.index', ['tab' => 'report'])->with('export_error', 'Choose a month like 2026-11.');
        }

        return response()->download($sheet->exportOvertime($report->forMonth(CarbonImmutable::parse($month.'-01'))), "overtime-{$month}.xlsx")
            ->deleteFileAfterSend();
    }

    public function template(AttendanceSpreadsheet $sheet): BinaryFileResponse
    {
        return response()->download($sheet->template(), 'attendance-import-template.xlsx')->deleteFileAfterSend();
    }

    /** A sample fingerprint machine log (attlog.dat format) to try the scan import with. */
    public function sampleScans(AttendanceSpreadsheet $sheet): BinaryFileResponse
    {
        return response()->download($sheet->sampleScanLog(), 'attlog-sample.txt', ['Content-Type' => 'text/plain; charset=UTF-8'])->deleteFileAfterSend();
    }
}
