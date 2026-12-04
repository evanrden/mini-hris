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
     *
     * A few are set up so the dashboard's "Needs attention" card has real cases to show:
     * a PKWT ending in 12 days, an internship ending in 25 days, a PKWT that ended 3 days ago
     * with no decision yet, a probation ending in 8 days, and two new hires whose ID, BPJS and
     * bank papers haven't been entered yet.
     */
    public function run(): void
    {
        // db:seed --class=EmployeeSeeder walks around DatabaseSeeder's guard, and these numbers
        // are fixed, so a second run died on the unique index (review 8, data L1).
        if (Employee::query()->exists()) {
            $this->command?->warn('EmployeeSeeder: employees already exist, nothing seeded.');

            return;
        }

        $departments = Department::all();

        for ($i = 1; $i <= 40; $i++) {
            $factory = match ($i) {
                9, 23 => Employee::factory()->left(),
                34 => Employee::factory()->left(today()->subWeekdays(5)->toDateString()),
                28, 31 => Employee::factory()->withoutPersonalData(),
                default => Employee::factory(),
            };

            $today = today()->toImmutable();
            $special = match ($i) {
                5 => ['employment_status' => 'contract', 'join_date' => $today->addDays(12)->subYears(2)->addDay()->toDateString(), 'contract_end_date' => $today->addDays(12)->toDateString()],
                17 => ['employment_status' => 'intern', 'join_date' => $today->addDays(25)->subMonths(6)->addDay()->toDateString(), 'contract_end_date' => $today->addDays(25)->toDateString()],
                38 => ['employment_status' => 'contract', 'join_date' => $today->subDays(3)->subYear()->addDay()->toDateString(), 'contract_end_date' => $today->subDays(3)->toDateString()],
                12 => ['employment_status' => 'permanent', 'join_date' => $today->addDays(8)->subMonths(3)->addDay()->toDateString(), 'probation_end_date' => $today->addDays(8)->toDateString()],
                // New hires whose papers are still coming: one started last week, one starts next week.
                28 => ['employment_status' => 'permanent', 'join_date' => $today->subDays(6)->toDateString()],
                31 => ['employment_status' => 'contract', 'join_date' => $today->addDays(7)->toDateString()],
                default => [],
            };

            $factory->create([
                'employee_number' => sprintf('EMP-%04d', $i),
                'machine_pin' => (string) $i,
                'department_id' => fake()->randomElement($departments->all())->id,   // seeded, unlike Collection::random()
                ...$special,
            ]);
        }

        // Fixed allowances (tunjangan tetap, e.g. position and transport): in the overtime
        // hourly wage. Interns get an allowance (uang saku), not a wage, so none here.
        Employee::where('employment_status', 'permanent')->update(['fixed_allowance' => 1_000_000]);
        Employee::where('employment_status', 'contract')->update(['fixed_allowance' => 500_000]);
    }
}
