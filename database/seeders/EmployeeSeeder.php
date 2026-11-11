<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Employee;
use Illuminate\Database\Seeder;

class EmployeeSeeder extends Seeder
{
    /**
     * 40 fake employees spread over the seeded departments, numbered EMP-0001 to EMP-0040.
     * Three of them have already left, so the "former employees" view has something to show.
     * #34 left last week, so their final weeks of attendance are still in the demo history.
     * Machine PINs are the employee number's digits (EMP-0012 => 12), as many companies do.
     */
    public function run(): void
    {
        $departments = Department::all();

        for ($i = 1; $i <= 40; $i++) {
            $factory = match ($i) {
                9, 23 => Employee::factory()->left(),
                34 => Employee::factory()->left(today()->subWeekdays(5)->toDateString()),
                default => Employee::factory(),
            };

            $factory->create([
                'employee_number' => sprintf('EMP-%04d', $i),
                'machine_pin' => (string) $i,
                'department_id' => $departments->random()->id,
            ]);
        }
    }
}
