<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\Employee;
use Illuminate\Database\Seeder;

class AttendanceSeeder extends Seeder
{
    /**
     * Fake attendance for active employees over the last 3 weeks (Mon to Fri).
     * Most people arrive between 07:30 and 08:15, so a few are late each day.
     * Today only gets clock-ins, so the "not clocked out yet" state is visible.
     */
    public function run(): void
    {
        $employees = Employee::all();
        $today = now()->startOfDay();

        // Laravel 13 dates are immutable: addDay() returns a new date, so assign it back.
        for ($day = $today->subWeeks(3); $day->lte($today); $day = $day->addDay()) {
            if ($day->isWeekend()) {
                continue;
            }

            foreach ($employees as $employee) {
                // Only days the person was actually employed (joined, not yet left).
                if (! $employee->isEmployedOn($day) || fake()->boolean(8)) {   // about 8% absent on any day
                    continue;
                }

                $in = $day->copy()->setTime(7, 30)->addMinutes(fake()->numberBetween(0, 45));
                $out = $day->isSameDay($today)
                    ? null
                    : $day->copy()->setTime(17, 0)->addMinutes(fake()->numberBetween(0, 90));

                // Today: only people whose clock-in time has already passed.
                if ($day->isSameDay($today) && $in->gt(now())) {
                    continue;
                }

                Attendance::updateOrCreate(
                    ['employee_id' => $employee->id, 'date' => $day->toDateString()],
                    ['clock_in' => $in, 'clock_out' => $out],
                );
            }
        }
    }
}
