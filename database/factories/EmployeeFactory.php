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

        // Whole days from today(), not faker's dateTimeBetween(..., now()): a range that ends at the
        // current time puts the same random number on a different day as the clock moves, so two
        // seeds an hour apart gave different join dates (review 7, data L2). today() follows
        // travelTo() in tests; faker's '-8 years' would use the real clock.
        // Contracts and internships are recent, so they still run today (PKWT: 2 years, intern: 6 months).
        $join = today()->subDays($this->faker->numberBetween(30, match ($status) {
            'intern' => 150,            // up to 5 months
            'contract' => 660,          // up to 22 months
            default => 8 * 365,
        }))->toImmutable();

        $gender = $this->faker->randomElement(['M', 'F']);
        $name = $this->faker->name($gender === 'M' ? 'male' : 'female');
        $province = $this->faker->randomElement(['31', '32', '33', '35', '36', '12', '51', '64', '73']);

        return [
            // A counter, not faker's unique()->numberBetween(1, 9999): that gave up with "maximum
            // retries of 10000 reached" well before 1,000 rows (review 7, data L4).
            'employee_number' => sprintf('EMP-%04d', $this->nextNumber()),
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
            'birth_date' => fn (array $a) => ($a['employment_status'] === 'intern'
                ? today()->subYears(19)->subDays($this->faker->numberBetween(0, 5 * 365))
                : today()->subYears(21)->subDays($this->faker->numberBetween(0, 34 * 365)))->toDateString(),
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

    /** Employee numbers are handed out in order, so 1,000 of them never clash. */
    private ?int $nextNumber = null;

    /**
     * The next free number. It starts after whatever is already in the database (the demo seeder
     * hands out EMP-0001 and up itself), so adding people to a seeded database works too.
     *
     * The highest number is read as a number: as text, 'EMP-0999' sorts above 'EMP-10000'
     * (review 8, L2). Past 9,999 the numbers simply get longer instead of starting again at 1,
     * which would collide with the people already there.
     */
    private function nextNumber(): int
    {
        // Read in PHP, not with a cast in SQL: a test number like EMP-0099A is not an integer,
        // and PostgreSQL stops with "invalid input syntax" where SQLite shrugs.
        $this->nextNumber ??= Employee::query()
            ->where('employee_number', 'like', 'EMP-%')
            ->pluck('employee_number')
            ->map(fn (string $number) => substr($number, 4))
            ->filter(fn (string $digits) => ctype_digit($digits))
            ->map(fn (string $digits) => (int) $digits)
            ->max() ?? 0;

        return ++$this->nextNumber;
    }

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
        // fake(), not random_int: the demo seed sets fake()->seed(), so the numbers repeat.
        return $province.sprintf('%04d', fake()->numberBetween(101, 9999))
            .sprintf('%02d', (int) $birth->format('j') + ($gender === 'F' ? 40 : 0)).$birth->format('my')
            .sprintf('%04d', fake()->numberBetween(1, 9999));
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
