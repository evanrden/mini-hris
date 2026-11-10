<?php

namespace App\Http\Controllers;

use App\Services\AttendanceSpreadsheet;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AttendanceExportController extends Controller
{
    /** Download attendance as Excel. ?from=YYYY-MM-DD&to=YYYY-MM-DD (defaults to today). */
    public function export(Request $request, AttendanceSpreadsheet $sheet): BinaryFileResponse|RedirectResponse
    {
        $validator = Validator::make($request->query(), [
            'from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:from'],
        ]);

        $validator->after(function ($v) use ($request) {
            if ($v->errors()->isEmpty() && $request->filled(['from', 'to'])
                && CarbonImmutable::parse($request->query('from'))->diffInDays(CarbonImmutable::parse($request->query('to'))) >= AttendanceSpreadsheet::MAX_EXPORT_DAYS) {
                $v->errors()->add('to', 'An export can cover at most '.AttendanceSpreadsheet::MAX_EXPORT_DAYS.' days.');
            }
        });

        if ($validator->fails()) {
            // Back to the attendance page, which shows the message as a toast.
            return redirect()->route('attendance.index')->with('export_error', $validator->errors()->first());
        }

        $from = CarbonImmutable::parse($request->query('from') ?? today()->toDateString());
        $to = CarbonImmutable::parse($request->query('to') ?? $from->toDateString());

        $name = $from->isSameDay($to)
            ? 'attendance-'.$from->toDateString().'.xlsx'
            : 'attendance-'.$from->toDateString().'-to-'.$to->toDateString().'.xlsx';

        return response()->download($sheet->export($from, $to), $name)->deleteFileAfterSend();
    }

    public function template(AttendanceSpreadsheet $sheet): BinaryFileResponse
    {
        return response()->download($sheet->template(), 'attendance-import-template.xlsx')->deleteFileAfterSend();
    }
}
