<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use LogicException;

/**
 * The tax and BPJS rules of an Indonesian payslip in one place (docs/research/02, 12, 16).
 * Plain functions on whole rupiah, no database, so every rule can be tested with the
 * official worked examples.
 *
 *  - PTKP (UU PPh Pasal 7, PMK 101/2016): 54M, +4.5M married, +4.5M per dependant (max 3);
 *    fixed on 1 January; a married woman gets her own PTKP only (PMK 168/2023 Pasal 9(2)-(3)).
 *  - TER (PP 58/2023): January to November, category A/B/C by PTKP status, on the month's gross.
 *  - The last tax period (December, or the month someone leaves): annual gross - biaya jabatan
 *    (5%, at most 500,000 x months worked) - employee JHT + JP - PTKP, Pasal 17 rates, minus
 *    what was withheld (PMK 168/2023 Pasal 10, 15(3)). No annualising for residents.
 *  - Interns (peserta magang): Pasal 17 rates on each payment's gross (PMK 168 Pasal 12(6)).
 *  - Leave paid out on exit is uang pesangon: final tax 0/5/15/25% (PP 68/2009 Pasal 1(4), 4).
 *  - BPJS: JHT 3.7% + 2%, JKK 0.24-1.74%, JKM 0.3%, JP 2% + 1% (capped base), Kesehatan 4% + 1%
 *    (base between the UMK and 12M, 5% rounded half-up once: Perdir BPJS Kesehatan 67/2021).
 *    Interns: JKK and JKM only (UU 27/2026 Pasal 37).
 *
 * Tax is rounded down to the rupiah, as in the PMK 168 examples; contributions are rounded
 * half-up.
 */
final class PayrollRules
{
    public const STATUSES = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];

    public const PTKP_SELF = 54_000_000;

    public const PTKP_STEP = 4_500_000;

    public const TER_CATEGORY = ['TK/0' => 'A', 'TK/1' => 'A', 'K/0' => 'A', 'TK/2' => 'B', 'TK/3' => 'B',
        'K/1' => 'B', 'K/2' => 'B', 'K/3' => 'C'];

    /**
     * Monthly TER (PP 58/2023 Lampiran): [highest gross in the band, rate in basis points].
     * null = no upper limit. Checked row by row against DJP's "Cermat Pemotongan PPh 21/26".
     *
     * @var array<string, list<array{?int, int}>>
     */
    public const TER = [
        'A' => [
            [5_400_000, 0], [5_650_000, 25], [5_950_000, 50], [6_300_000, 75], [6_750_000, 100],
            [7_500_000, 125], [8_550_000, 150], [9_650_000, 175], [10_050_000, 200], [10_350_000, 225],
            [10_700_000, 250], [11_050_000, 300], [11_600_000, 350], [12_500_000, 400],
            [13_750_000, 500], [15_100_000, 600], [16_950_000, 700], [19_750_000, 800],
            [24_150_000, 900], [26_450_000, 1000], [28_000_000, 1100], [30_050_000, 1200],
            [32_400_000, 1300], [35_400_000, 1400], [39_100_000, 1500], [43_850_000, 1600],
            [47_800_000, 1700], [51_400_000, 1800], [56_300_000, 1900], [62_200_000, 2000],
            [68_600_000, 2100], [77_500_000, 2200], [89_000_000, 2300], [103_000_000, 2400],
            [125_000_000, 2500], [157_000_000, 2600], [206_000_000, 2700], [337_000_000, 2800],
            [454_000_000, 2900], [550_000_000, 3000], [695_000_000, 3100], [910_000_000, 3200],
            [1_400_000_000, 3300], [null, 3400],
        ],
        'B' => [
            [6_200_000, 0], [6_500_000, 25], [6_850_000, 50], [7_300_000, 75], [9_200_000, 100],
            [10_750_000, 150], [11_250_000, 200], [11_600_000, 250], [12_600_000, 300],
            [13_600_000, 400], [14_950_000, 500], [16_400_000, 600], [18_450_000, 700],
            [21_850_000, 800], [26_000_000, 900], [27_700_000, 1000], [29_350_000, 1100],
            [31_450_000, 1200], [33_950_000, 1300], [37_100_000, 1400], [41_100_000, 1500],
            [45_800_000, 1600], [49_500_000, 1700], [53_800_000, 1800], [58_500_000, 1900],
            [64_000_000, 2000], [71_000_000, 2100], [80_000_000, 2200], [93_000_000, 2300],
            [109_000_000, 2400], [129_000_000, 2500], [163_000_000, 2600], [211_000_000, 2700],
            [374_000_000, 2800], [459_000_000, 2900], [555_000_000, 3000], [704_000_000, 3100],
            [957_000_000, 3200], [1_405_000_000, 3300], [null, 3400],
        ],
        'C' => [
            [6_600_000, 0], [6_950_000, 25], [7_350_000, 50], [7_800_000, 75], [8_850_000, 100],
            [9_800_000, 125], [10_950_000, 150], [11_200_000, 175], [12_050_000, 200],
            [12_950_000, 300], [14_150_000, 400], [15_550_000, 500], [17_050_000, 600],
            [19_500_000, 700], [22_700_000, 800], [26_600_000, 900], [28_100_000, 1000],
            [30_100_000, 1100], [32_600_000, 1200], [35_400_000, 1300], [38_900_000, 1400],
            [43_000_000, 1500], [47_400_000, 1600], [51_200_000, 1700], [55_800_000, 1800],
            [60_400_000, 1900], [66_700_000, 2000], [74_500_000, 2100], [83_200_000, 2200],
            [95_600_000, 2300], [110_000_000, 2400], [134_000_000, 2500], [169_000_000, 2600],
            [221_000_000, 2700], [390_000_000, 2800], [463_000_000, 2900], [561_000_000, 3000],
            [709_000_000, 3100], [965_000_000, 3200], [1_419_000_000, 3300], [null, 3400],
        ],
    ];

    /** @var list<array{?int, int}> Pasal 17(1)a (UU HPP 7/2021): [top of the band, percent] */
    public const PASAL17 = [[60_000_000, 5], [250_000_000, 15], [500_000_000, 25], [5_000_000_000, 30], [null, 35]];

    /** @var list<array{?int, int}> PP 68/2009 Pasal 4: final tax on uang pesangon */
    public const PESANGON = [[50_000_000, 0], [100_000_000, 5], [500_000_000, 15], [null, 25]];

    public const BIAYA_JABATAN_MONTH = 500_000;

    /** Rates in units of 1/100,000 (1% = 1,000), so 0.24% stays a whole number. */
    public const JHT_ER = 3700;

    public const JHT_EE = 2000;

    public const JKM_ER = 300;

    public const JP_ER = 2000;

    public const JP_EE = 1000;

    public const KES_TOTAL = 5000;

    public const KES_EE = 1000;

    public const KES_CAP = 12_000_000;

    /** JKK by risk class (PP 44/2015 Lampiran I). */
    public const JKK = ['very_low' => 240, 'low' => 540, 'medium' => 890, 'high' => 1270, 'very_high' => 1740];

    /**
     * JP wage cap, indexed every March (PP 45/2015 Pasal 29; BPJS letters).
     *
     * @var array<string, int>
     */
    public const JP_CAP = ['2024-03' => 10_042_300, '2025-03' => 10_547_400, '2026-03' => 11_086_300];

    /** After this month the March 2027 cap is missing: refuse to guess. */
    public const JP_CAP_KNOWN_UNTIL = '2027-02';

    // ------------------------------------------------------------------ PTKP and TER

    public static function checkStatus(string $status): string
    {
        if (! in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException("Unknown PTKP status {$status}.");
        }

        return $status;
    }

    /**
     * The status the tax uses. A married woman is taxed as TK/0 unless her husband has no income
     * (PMK 168/2023 Pasal 9(2)a, (3)); an unmarried woman keeps her dependants (9(2)b).
     */
    public static function taxStatus(string $status, ?string $gender, bool $husbandNoIncome): string
    {
        self::checkStatus($status);

        return $gender === 'F' && str_starts_with($status, 'K/') && ! $husbandNoIncome ? 'TK/0' : $status;
    }

    public static function ptkp(string $status): int
    {
        self::checkStatus($status);

        return self::PTKP_SELF + (str_starts_with($status, 'K/') ? self::PTKP_STEP : 0) + self::PTKP_STEP * (int) substr($status, -1);
    }

    public static function terCategory(string $status): string
    {
        return self::TER_CATEGORY[self::checkStatus($status)];
    }

    /** The TER rate in basis points (175 = 1.75%) for a month's gross. */
    public static function terRate(string $status, int $gross): int
    {
        foreach (self::TER[self::terCategory($status)] as [$top, $bp]) {
            if ($top === null || $gross <= $top) {
                return $bp;
            }
        }

        throw new LogicException('unreachable');
    }

    /** PPh 21 for January to November: the TER rate x the month's gross, rounded down. */
    public static function terTax(string $status, int $gross): int
    {
        return $gross <= 0 ? 0 : intdiv($gross * self::terRate($status, $gross), 10_000);
    }

    // ---------------------------------------------------------- Pasal 17 and the last period

    public static function pasal17(int $pkp): int
    {
        return self::bands($pkp, self::PASAL17);
    }

    /**
     * The last tax period (December, or the month someone leaves): the year's tax and what is
     * still to withhold (negative = refund).
     *
     * @return array{gross: int, biaya_jabatan: int, pension: int, neto: int, ptkp: int, pkp: int, annual_tax: int, withheld: int, due: int}
     */
    public static function annual(int $gross, int $employeeJhtJp, string $status, int $withheld, int $months): array
    {
        if ($months < 1 || $months > 12) {
            throw new InvalidArgumentException('Months worked must be 1 to 12.');
        }
        $biayaJabatan = min(intdiv($gross * 5, 100), self::BIAYA_JABATAN_MONTH * $months);
        $neto = $gross - $biayaJabatan - $employeeJhtJp;
        $ptkp = self::ptkp($status);
        $pkp = intdiv(max(0, $neto - $ptkp), 1000) * 1000;   // rounded down to thousands
        $tax = self::pasal17($pkp);

        return ['gross' => $gross, 'biaya_jabatan' => $biayaJabatan, 'pension' => $employeeJhtJp, 'neto' => $neto,
            'ptkp' => $ptkp, 'pkp' => $pkp, 'annual_tax' => $tax, 'withheld' => $withheld, 'due' => $tax - $withheld];
    }

    /** Interns (peserta magang): Pasal 17 rates on the payment's whole gross, no PTKP. */
    public static function internTax(int $gross): int
    {
        return self::pasal17(max(0, $gross));
    }

    /** Final tax on uang pesangon, which includes leave paid out on exit (PP 68/2009). */
    public static function pesangonTax(int $amount): int
    {
        return self::bands(max(0, $amount), self::PESANGON);
    }

    /** @param  list<array{?int, int}>  $bands */
    private static function bands(int $amount, array $bands): int
    {
        $tax = 0;
        $lower = 0;
        foreach ($bands as [$top, $pct]) {
            $part = ($top === null ? $amount : min($amount, $top)) - $lower;
            if ($part <= 0) {
                break;
            }
            $tax += intdiv($part * $pct, 100);
            if ($top === null) {
                break;
            }
            $lower = $top;
        }

        return $tax;
    }

    // ----------------------------------------------------------------------------- BPJS

    public static function jpCap(string $month): int
    {
        if ($month > self::JP_CAP_KNOWN_UNTIL) {
            throw new LogicException('The BPJS pension (JP) wage cap from March '.substr($month, 0, 4)." isn't in Mini HRIS yet. BPJS announces it each March: add it to PayrollRules::JP_CAP.");
        }
        $cap = null;
        foreach (self::JP_CAP as $from => $value) {
            if ($from <= $month) {
                $cap = $value;
            }
        }
        if ($cap === null) {
            throw new LogicException("Mini HRIS has no BPJS pension (JP) wage cap for {$month}: payroll starts from March 2024.");
        }

        return $cap;
    }

    /** The JKK rate for the company's risk class (HRIS_JKK_CLASS), in 1/100,000. */
    public static function jkkRate(): int
    {
        $class = (string) config('hris.jkk_class');
        if (! isset(self::JKK[$class])) {
            throw new LogicException("HRIS_JKK_CLASS \"{$class}\" isn't a JKK risk class: use one of ".implode(', ', array_keys(self::JKK)).'.');
        }

        return self::JKK[$class];
    }

    /**
     * BPJS for one month on the monthly wage (basic + fixed allowance; never overtime, THR or
     * bonuses). Not pro-rated for a joiner or leaver: BPJS charges the whole month.
     *
     * @param  int  $kesFloor  the UMK/UMP: the BPJS Kesehatan base can't be lower (0 = none)
     * @return array{employer: array<string, int>, employee: array<string, int>, kes_base: int, jp_base: int}
     */
    public static function bpjs(int $wage, string $month, int $kesFloor = 0, bool $intern = false, bool $jp = true): array
    {
        $pct = fn (int $base, int $rate) => intdiv($base * $rate * 2 + 100_000, 200_000);   // half-up

        $employer = ['jkk' => $pct($wage, self::jkkRate()), 'jkm' => $pct($wage, self::JKM_ER)];
        if ($intern) {
            return ['employer' => $employer, 'employee' => [], 'kes_base' => 0, 'jp_base' => 0];
        }

        $jpBase = $jp ? min($wage, self::jpCap($month)) : 0;   // no JP after the pension age (self::jp())
        $kesBase = min(max($wage, $kesFloor), self::KES_CAP);
        $kesTotal = $pct($kesBase, self::KES_TOTAL);
        $kesEmployee = $pct($kesBase, self::KES_EE);

        return [
            'employer' => ['jht' => $pct($wage, self::JHT_ER)] + $employer + ['jp' => $pct($jpBase, self::JP_ER), 'kes' => $kesTotal - $kesEmployee],
            'employee' => ['jht' => $pct($wage, self::JHT_EE), 'jp' => $pct($jpBase, self::JP_EE), 'kes' => $kesEmployee],
            'kes_base' => $kesBase,
            'jp_base' => $jpBase,
        ];
    }

    // --------------------------------------------------------------------- JP pension age

    /** The JP pension age in a year: 56, 57 from 2019, +1 every 3 years, at most 65 (PP 45/2015 Pasal 15). */
    public static function jpPensionAge(int $year): int
    {
        return $year < 2019 ? 56 : min(65, 57 + intdiv($year - 2019, 3));
    }

    /**
     * Whether JP is charged in a month, and what the payslip says about it (docs/research/17 §7).
     * The pension month is the birthday month of the first year the person is at least that
     * year's pension age (as BPJS's SIPP and CATAPA count it). JP is charged up to and including
     * it; with a deferral (Pasal 15(4)) up to 36 months more. Someone who joins less than a month
     * before it, or after it, can't be registered for JP (Permenaker 29/2015 Pasal 5).
     *
     * @return array{due: bool, note: ?string}
     */
    public static function jp(?CarbonImmutable $birth, CarbonImmutable $join, bool $deferred, string $month): array
    {
        if ($birth === null) {
            return ['due' => true, 'note' => null];
        }
        $year = max($birth->year, 2015);
        while ($year - $birth->year < self::jpPensionAge($year)) {
            $year++;
        }
        $age = self::jpPensionAge($year);
        $pension = CarbonImmutable::create($year, $birth->month, 1)->startOfDay();
        $at = $pension->format('F Y');
        $m = CarbonImmutable::parse($month.'-01')->startOfDay();

        // Registration closes a month before the day the age is reached (Permenaker 29/2015 Pasal 5).
        $birthday = CarbonImmutable::create($year, $birth->month, min($birth->day, $pension->daysInMonth))->startOfDay();
        if ($join->startOfDay()->gte($birthday->subMonthNoOverflow())) {
            return ['due' => false, 'note' => "No BPJS JP: joined less than a month before the JP pension age of {$age} ({$at}), so JP can't be registered (Permenaker 29/2015 Pasal 5)."];
        }
        $last = $deferred ? $pension->addMonthsNoOverflow(36) : $pension;
        if ($m->gt($last)) {
            return ['due' => false, 'note' => $deferred
                ? "No BPJS JP: the pension could be put off for at most 3 years after the JP pension age of {$age} ({$at}) (PP 45/2015 Pasal 15(4))."
                : "No BPJS JP: past the JP pension age of {$age} ({$at}) (PP 45/2015 Pasal 15, Permenaker 29/2015 Pasal 18(5))."];
        }
        if ($m->eq($last)) {
            return ['due' => true, 'note' => $deferred
                ? 'Last BPJS JP contribution: 3 years after the JP pension age, the longest the pension can be put off (PP 45/2015 Pasal 15(4)).'
                : "Last BPJS JP contribution: the JP pension age of {$age} is reached in {$at} (PP 45/2015 Pasal 15)."];
        }
        if ($deferred && $m->gte($pension)) {
            return ['due' => true, 'note' => "BPJS JP goes on after the pension age at the employee's choice, until they stop work or {$last->format('F Y')} (PP 45/2015 Pasal 15(4))."];
        }

        return ['due' => true, 'note' => null];
    }

    // --------------------------------------------------------------------- Day rate

    /** Monthly wage ÷ 21 for a 5-day week, ÷ 25 for a 6-day week (PP 36/2021 Pasal 17). */
    public static function dayDivisor(): int
    {
        return count(WorkTime::workDays()) >= 6 ? 25 : 21;
    }

    /** $days (may be 0.5) at the day rate, rounded to the rupiah. */
    public static function days(int $monthly, float $days): int
    {
        return (int) round($monthly * $days / self::dayDivisor());
    }
}
