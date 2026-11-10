<?php

namespace Database\Factories;

use App\Models\Attendance;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    public function definition(): array
    {
        $date = now()->startOfDay();

        return [
            'employee_id' => Employee::factory(),
            'date' => $date->toDateString(),
            'clock_in' => $date->copy()->setTime(7, 50),
            'clock_out' => $date->copy()->setTime(17, 5),
        ];
    }
}
