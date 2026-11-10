<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Employee;
use Illuminate\Database\Seeder;

class EmployeeSeeder extends Seeder
{
    /**
     * 40 fake employees spread over the seeded departments, numbered EMP-0001 to EMP-0040.
     * Three of them have already left, so the "inactive" view and history have something to show.
     */
    public function run(): void
    {
        $departments = Department::all();

        for ($i = 1; $i <= 40; $i++) {
            $factory = in_array($i, [9, 23, 34], true) ? Employee::factory()->left() : Employee::factory();

            $factory->create([
                'employee_number' => sprintf('EMP-%04d', $i),
                'department_id' => $departments->random()->id,
            ]);
        }
    }
}
