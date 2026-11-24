<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    public function definition(): array
    {
        $status = $this->faker->randomElement(['permanent', 'permanent', 'permanent', 'contract', 'contract', 'intern']);

        // now() follows travelTo() in tests; faker's '-8 years' would use the real clock.
        // Contracts and internships are recent, so they still run today (PKWT: 2 years, intern: 6 months).
        $join = CarbonImmutable::parse($this->faker->dateTimeBetween(match ($status) {
            'intern' => now()->subMonths(5),
            'contract' => now()->subMonths(22),
            default => now()->subYears(8),
        }, now()->subMonth()));

        $gender = $this->faker->randomElement(['M', 'F']);
        $name = $this->faker->name($gender === 'M' ? 'male' : 'female');
        $province = $this->faker->randomElement(['31', '32', '33', '35', '36', '12', '51', '64', '73']);

        return [
            'employee_number' => sprintf('EMP-%04d', $this->faker->unique()->numberBetween(1, 9999)),
            'name' => $name,
            'email' => self::emailFor($name),
            'phone' => '08'.$this->faker->numerify('##########'),
            'department_id' => Department::factory(),
            'position' => $this->faker->randomElement(['Staff', 'Senior Staff', 'Supervisor', 'Officer', 'Analyst', 'Specialist']),
            'employment_status' => $status,
            'join_date' => $join->toDateString(),
            // Closures see the final attributes, so a test or seeder that overrides the status,
            // join date or birth date still gets values that fit them.
            // Rough Jakarta salary bands (UMP DKI 2026 is Rp 5,729,876), rounded to 50,000.
            'base_salary' => fn (array $a) => match ($a['employment_status']) {
                'intern' => $this->faker->numberBetween(70, 100) * 50_000,
                'contract' => $this->faker->numberBetween(116, 200) * 50_000,
                default => $this->faker->numberBetween(140, 500) * 50_000,
            },
            'ptkp_status' => $this->faker->randomElement(Employee::PTKP),
            'end_date' => null,
            'gender' => $gender,
            // Interns are students or fresh graduates; staff are 21-55.
            'birth_date' => fn (array $a) => CarbonImmutable::parse($a['employment_status'] === 'intern'
                ? $this->faker->dateTimeBetween(now()->subYears(24), now()->subYears(19))
                : $this->faker->dateTimeBetween(now()->subYears(55), now()->subYears(21)))->toDateString(),
            'nik' => fn (array $a) => $a['birth_date'] && $a['gender']
                ? self::fakeNik(CarbonImmutable::parse($a['birth_date']), $a['gender'], $province) : null,
            // Since 2024 the NIK doubles as the NPWP for most people; some still have the old number.
            'npwp' => fn (array $a) => $a['nik'] && $this->faker->boolean(70) ? $a['nik'] : null,
            'bpjs_kesehatan_no' => '0'.$this->faker->numerify('############'),
            'bpjs_ketenagakerjaan_no' => $this->faker->numerify('2##########'),
            'bank_name' => $bank = $this->faker->randomElement(['BCA', 'BCA', 'Mandiri', 'BRI', 'BNI', 'BSI']),
            'bank_account_number' => $this->faker->numerify($bank === 'BCA' ? '##########' : '#############'),
            'bank_account_name' => $name,
            // PKWT: 2 years, intern: 6 months, PKWTT: 3-month probation.
            'probation_end_date' => fn (array $a) => $a['employment_status'] === 'permanent'
                ? CarbonImmutable::parse($a['join_date'])->addMonthsNoOverflow(3)->subDay()->toDateString() : null,
            'contract_end_date' => fn (array $a) => match ($a['employment_status']) {
                'contract' => CarbonImmutable::parse($a['join_date'])->addYears(2)->subDay()->toDateString(),
                'intern' => CarbonImmutable::parse($a['join_date'])->addMonths(6)->subDay()->toDateString(),
                default => null,
            },
        ];
    }

    /** @var array<string, true> addresses handed out in this process */
    private static array $emails = [];

    /** "Sari Jasmin Mandasari M.Farm" -> sari.mandasari@mini-hris.test (titles left out), numbered when taken. */
    public static function emailFor(string $name): string
    {
        $words = array_values(array_filter(preg_split('/\s+/', trim($name)) ?: [], fn (string $w) => ! str_contains($w, '.')));
        $parts = count($words) > 1 ? [$words[0], end($words)] : ($words ?: ['employee']);
        $base = implode('.', array_map(fn (string $w) => strtolower((string) preg_replace('/[^A-Za-z]/', '', Str::ascii($w))), $parts));
        $email = $base;
        for ($i = 2; isset(self::$emails[$email]); $i++) {
            $email = $base.$i;
        }
        self::$emails[$email] = true;

        return $email.'@mini-hris.test';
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
            $end = CarbonImmutable::parse($endDate ?? now()->subMonths(2)->toDateString());
            // Permanent staff worked 3 years; a contract or internship ran its normal length.
            $join = match ($attributes['employment_status']) {
                'contract' => $end->subYears(2)->addDay(),
                'intern' => $end->subMonthsNoOverflow(6)->addDay(),
                default => now()->subYears(3)->toImmutable(),
            };

            return [
                'end_date' => $end->toDateString(),
                'join_date' => $join->toDateString(),
                'contract_end_date' => $attributes['employment_status'] === 'permanent' ? null : $end->toDateString(),
                'probation_end_date' => $attributes['employment_status'] === 'permanent' ? $join->addMonthsNoOverflow(3)->subDay()->toDateString() : null,
            ];
        });
    }
}
