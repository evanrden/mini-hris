<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Services\OvertimeService;
use App\Support\WorkTime;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;

/**
 * Demo overtime, relative to today: two approved and paid (a weekday evening and a Saturday),
 * one waiting with the employee's agreement, one waiting without it. Goes through
 * OvertimeService, so every rule is checked. Safe to run again: does nothing if any exist.
 */
class OvertimeSeeder extends Seeder
{
    public function run(): void
    {
        if (OvertimeRequest::exists()) {
            return;
        }
        $hr = User::where('email', 'admin@mini-hris.test')->first() ?? User::first();
        if (! $hr) {
            return;
        }

        $service = app(OvertimeService::class);
        $people = Employee::current()->where('employment_status', '!=', 'intern')->orderBy('employee_number')->get()->values();
        $lastWorkday = today()->toImmutable()->subDay();
        while (! WorkTime::isWorkingDay($lastWorkday)) {
            $lastWorkday = $lastWorkday->subDay();
        }
        $saturday = today()->toImmutable()->previous(6);
        $nextWorkday = today()->toImmutable()->addDay();
        while (! WorkTime::isWorkingDay($nextWorkday)) {
            $nextWorkday = $nextWorkday->addDay();
        }

        $plans = [
            // [date, start, end, break, reason, consent, approve, clocked in-out]
            [$lastWorkday, '17:00', '19:00', 0, 'Month-end stock count', true, true, ['07:55', '19:10']],
            [$saturday, '08:00', '14:00', 30, 'Machine maintenance', true, true, ['07:58', '14:05']],
            [$nextWorkday, '17:00', '20:00', 0, 'Customer delivery deadline', true, false, null],
            [$nextWorkday, '17:00', '19:00', 0, 'Customer delivery deadline', false, false, null],
        ];

        $next = 0;
        foreach ($plans as [$date, $start, $end, $break, $reason, $consent, $approve, $clocked]) {
            for (; $next < $people->count(); $next++) {
                $e = $people[$next];
                try {
                    $request = $service->file(['employee_id' => $e->id, 'date' => $date->toDateString(), 'start_time' => $start,
                        'end_time' => $end, 'break_minutes' => $break, 'reason' => $reason, 'consent' => $consent], $hr);
                } catch (ValidationException) {
                    continue;   // on leave, not employed yet, ...
                }
                if ($clocked) {
                    Attendance::updateOrCreate(['employee_id' => $e->id, 'date' => $date->toDateString()],
                        ['clock_in' => $date->toDateString().' '.$clocked[0].':00', 'clock_out' => $date->toDateString().' '.$clocked[1].':00']);
                }
                if ($approve) {
                    $service->approve($request, $hr);
                }
                $next++;
                break;
            }
        }
    }
}
