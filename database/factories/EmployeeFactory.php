<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Employee;
use Carbon\CarbonImmutable;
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

        // now() follows travelTo() in tests; faker's '-8 years' would use the real clock.
        // Contracts and internships are recent, so they still run today (PKWT: 2 years, intern: 6 months).
        $join = CarbonImmutable::parse($this->faker->dateTimeBetween(match ($status) {
            'intern' => now()->subMonths(5),
            'contract' => now()->subMonths(22),
            default => now()->subYears(8),
        }, now()->subMonth()));

        $gender = $this->faker->randomElement(['M', 'F']);
        $name = $this->faker->name($gender === 'M' ? 'male' : 'female');
        $birth = CarbonImmutable::parse($this->faker->dateTimeBetween(now()->subYears(55), now()->subYears(21)))->startOfDay();
        $nik = self::fakeNik($birth, $gender, $this->faker->randomElement(['31', '32', '33', '35', '36', '12', '51', '64', '73']));

        return [
            'employee_number' => sprintf('EMP-%04d', $this->faker->unique()->numberBetween(1, 9999)),
            'name' => $name,
            'email' => $this->faker->unique()->userName().'@mini-hris.test',
            'phone' => '08'.$this->faker->numerify('##########'),
            'department_id' => Department::factory(),
            'position' => $this->faker->randomElement(['Staff', 'Senior Staff', 'Supervisor', 'Officer', 'Analyst', 'Specialist']),
            'employment_status' => $status,
            'join_date' => $join->toDateString(),
            'base_salary' => $salary,
            'ptkp_status' => $this->faker->randomElement(Employee::PTKP),
            'end_date' => null,
            'gender' => $gender,
            'birth_date' => $birth->toDateString(),
            'nik' => $nik,
            // Since 2024 the NIK doubles as the NPWP for most people; some still have the old number.
            'npwp' => $this->faker->boolean(70) ? $nik : null,
            'bpjs_kesehatan_no' => '0'.$this->faker->numerify('############'),
            'bpjs_ketenagakerjaan_no' => $this->faker->numerify('2##########'),
            'bank_name' => $bank = $this->faker->randomElement(['BCA', 'BCA', 'Mandiri', 'BRI', 'BNI', 'BSI']),
            'bank_account_number' => $this->faker->numerify($bank === 'BCA' ? '##########' : '#############'),
            'bank_account_name' => $name,
            // Closures see the final attributes, so a test that overrides the status or join date
            // still gets dates that fit them (PKWT: 2 years, intern: 6 months, PKWTT: 3-month probation).
            'probation_end_date' => fn (array $a) => $a['employment_status'] === 'permanent'
                ? CarbonImmutable::parse($a['join_date'])->addMonths(3)->subDay()->toDateString() : null,
            'contract_end_date' => fn (array $a) => match ($a['employment_status']) {
                'contract' => CarbonImmutable::parse($a['join_date'])->addYears(2)->subDay()->toDateString(),
                'intern' => CarbonImmutable::parse($a['join_date'])->addMonths(6)->subDay()->toDateString(),
                default => null,
            },
        ];
    }

    /** A NIK whose birth-date part matches (women: day + 40), like a real KTP. Fake data only. */
    public static function fakeNik(CarbonImmutable $birth, string $gender, string $province = '31'): string
    {
        return $province.sprintf('%04d', random_int(101, 9999))
            .sprintf('%02d', (int) $birth->format('j') + ($gender === 'F' ? 40 : 0)).$birth->format('my')
            .sprintf('%04d', random_int(1, 9999));
    }

    /** Payroll data not filled in yet (an employee entered before Batch C). */
    public function withoutPersonalData(): static
    {
        return $this->state(fn () => [
            'gender' => null, 'birth_date' => null, 'nik' => null, 'npwp' => null,
            'bpjs_kesehatan_no' => null, 'bpjs_ketenagakerjaan_no' => null,
            'bank_name' => null, 'bank_account_number' => null, 'bank_account_name' => null,
        ]);
    }

    /** An employee who has already left: their last working day is in the past. */
    public function left(?string $endDate = null): static
    {
        return $this->state(function (array $attributes) use ($endDate) {
            $end = $endDate ?? now()->subMonths(2)->toDateString();
            $join = now()->subYears(3)->toImmutable();

            return [
                'end_date' => $end,
                'join_date' => $join->toDateString(),
                // A contract that ran until the last working day.
                'contract_end_date' => $attributes['employment_status'] === 'permanent' ? null : $end,
                'probation_end_date' => $attributes['employment_status'] === 'permanent' ? $join->addMonths(3)->subDay()->toDateString() : null,
            ];
        });
    }
}
