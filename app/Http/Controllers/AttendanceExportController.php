<?php

namespace App\Http\Controllers;

use App\Services\AttendanceSpreadsheet;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AttendanceExportController extends Controller
{
    /** Download attendance as Excel. ?from=YYYY-MM-DD&to=YYYY-MM-DD (defaults to today). */
    public function export(Request $request, AttendanceSpreadsheet $sheet): BinaryFileResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = Carbon::parse($data['from'] ?? today());
        $to = Carbon::parse($data['to'] ?? $from);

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
