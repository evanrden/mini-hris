<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Employee;
use Illuminate\Database\Seeder;

class EmployeeSeeder extends Seeder
{
    /** 40 fake employees spread over the seeded departments, numbered EMP-0001 to EMP-0040. */
    public function run(): void
    {
        $departments = Department::all();

        for ($i = 1; $i <= 40; $i++) {
            Employee::factory()->create([
                'employee_number' => sprintf('EMP-%04d', $i),
                'department_id' => $departments->random()->id,
            ]);
        }
    }
}
