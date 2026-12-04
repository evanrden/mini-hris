<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Support\WorkTime;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AttendanceSeeder extends Seeder
{
    /**
     * Fake attendance for active employees from the 1st of last month to today (so last month's
     * payroll has a whole month of attendance), on the working days set in
     * HRIS_WORK_DAYS (Mon to Fri by default). One transaction: about 20x faster on SQLite.
     * Most people arrive between 07:30 and 08:15, so a few are late each day.
     * Today only gets clock-ins, so the "not clocked out yet" state is visible.
     * Days before today come "from the fingerprint machine": they get raw scans, sometimes with
     * a double tap, and the first and last scan are the clock in and clock out.
     */
    public function run(): void
    {
        // Run on its own with db:seed --class, this used to add a second set of days on top of
        // the seeded ones (review 8, data L1).
        if (Attendance::query()->exists()) {
            $this->command?->warn('AttendanceSeeder: attendance already exists, nothing seeded.');

            return;
        }

        DB::transaction(fn () => $this->seedDays());
    }

    private function seedDays(): void
    {
        $employees = Employee::all();
        $today = now()->startOfDay();

        // Laravel 13 dates are immutable: addDay() returns a new date, so assign it back.
        for ($day = $today->subMonthNoOverflow()->startOfMonth(); $day->lte($today); $day = $day->addDay()) {
            if (! WorkTime::isWorkingDay($day)) {
                continue;
            }

            foreach ($employees as $employee) {
                // Only days the person was actually employed (joined, not yet left).
                if (! $employee->isEmployedOn($day) || fake()->boolean(3)) {   // about 3% absent on any day
                    continue;
                }

                $in = $day->copy()->setTime(7, 30)->addMinutes(fake()->numberBetween(0, 45))->addSeconds(fake()->numberBetween(0, 59));
                $out = $day->isSameDay($today)
                    ? null
                    : $day->copy()->setTime(17, 0)->addMinutes(fake()->numberBetween(0, 90))->addSeconds(fake()->numberBetween(0, 59));

                // Today: only people whose clock-in time has already passed.
                if ($day->isSameDay($today) && $in->gt(now())) {
                    continue;
                }

                $attendance = Attendance::updateOrCreate(
                    ['employee_id' => $employee->id, 'date' => $day->toDateString()],
                    ['clock_in' => $in, 'clock_out' => $out],
                );

                // Running the seeder again replaces the day's scans (random times could clash).
                AttendancePunch::where('employee_id', $employee->id)->where('work_date', $day->toDateString())->delete();

                // Past days come from the fingerprint machine, today's clock-ins from the app.
                $scans = $out ? [[$in, 0, true], [$out, 1, true]] : [[$in, 0, true]];
                if ($out && fake()->boolean(25)) {
                    $scans[] = [$in->addSeconds(fake()->numberBetween(1, 4)), 0, false];   // double tap
                }
                foreach ($scans as [$at, $state, $used]) {
                    AttendancePunch::create([
                        'employee_id' => $employee->id,
                        'attendance_id' => $attendance->id,
                        'work_date' => $day->toDateString(),
                        'punched_at' => $at,
                        'state' => $state,
                        'source' => $out ? 'machine' : 'web',
                        'is_used' => $used,
                    ]);
                }
            }
        }
    }
}
