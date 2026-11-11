<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    public function definition(): array
    {
        $status = $this->faker->randomElement(['permanent', 'permanent', 'permanent', 'contract', 'contract', 'intern']);

        // Rough Jakarta salary bands in rupiah, rounded to the nearest 50,000.
        $salary = match ($status) {
            'intern' => $this->faker->numberBetween(60, 90) * 50_000,
            'contract' => $this->faker->numberBetween(110, 200) * 50_000,
            default => $this->faker->numberBetween(140, 500) * 50_000,
        };

        return [
            'employee_number' => sprintf('EMP-%04d', $this->faker->unique()->numberBetween(1, 9999)),
            'name' => $this->faker->name(),
            'email' => $this->faker->unique()->userName().'@mini-hris.test',
            'phone' => '08'.$this->faker->numerify('##########'),
            'department_id' => Department::factory(),
            'position' => $this->faker->randomElement(['Staff', 'Senior Staff', 'Supervisor', 'Officer', 'Analyst', 'Specialist']),
            'employment_status' => $status,
            // now() follows travelTo() in tests; faker's '-8 years' would use the real clock.
            'join_date' => $this->faker->dateTimeBetween(now()->subYears(8), now()->subMonth())->format('Y-m-d'),
            'base_salary' => $salary,
            'ptkp_status' => $this->faker->randomElement(Employee::PTKP),
            'end_date' => null,
        ];
    }

    /** An employee who has already left: their last working day is in the past. */
    public function left(?string $endDate = null): static
    {
        return $this->state(fn () => [
            'end_date' => $endDate ?? now()->subMonths(2)->toDateString(),
            'join_date' => now()->subYears(3)->toDateString(),
        ]);
    }
}
