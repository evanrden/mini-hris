<?php

namespace Tests\Feature;

use App\Support\PayrollRules;
use LogicException;
use Tests\TestCase;

/**
 * The tax and BPJS rules against the worked examples in docs/research/16 §9: PMK 168/2023's
 * own example (Tuan B), BPJS Kesehatan's minimum at the Jakarta floor, and three cases checked
 * by hand.
 */
class PayrollRulesTest extends TestCase
{
    public function test_ptkp_follows_the_status(): void
    {
        $this->assertSame(54_000_000, PayrollRules::ptkp('TK/0'));
        $this->assertSame(58_500_000, PayrollRules::ptkp('TK/1'));
        $this->assertSame(63_000_000, PayrollRules::ptkp('K/1'));
        $this->assertSame(72_000_000, PayrollRules::ptkp('K/3'));
    }

    public function test_a_married_woman_is_taxed_on_her_own_ptkp_unless_her_husband_has_no_income(): void
    {
        $this->assertSame('TK/0', PayrollRules::taxStatus('K/2', 'F', false));   // PMK 168 Pasal 9(2)a
        $this->assertSame('K/2', PayrollRules::taxStatus('K/2', 'F', true));     // Pasal 9(3)
        $this->assertSame('TK/2', PayrollRules::taxStatus('TK/2', 'F', false));  // unmarried: keeps dependants
        $this->assertSame('K/2', PayrollRules::taxStatus('K/2', 'M', false));
    }

    public function test_ter_for_a_november_payslip(): void
    {
        // TK/0, basic 8,000,000 + fixed 1,000,000 + JKK 21,600 + JKM 27,000 + Kesehatan 360,000.
        $this->assertSame('A', PayrollRules::terCategory('TK/0'));
        $this->assertSame(175, PayrollRules::terRate('TK/0', 9_408_600));
        $this->assertSame(164_650, PayrollRules::terTax('TK/0', 9_408_600));
        // Band edges: the top of a band is still in it.
        $this->assertSame(0, PayrollRules::terRate('TK/0', 5_400_000));
        $this->assertSame(25, PayrollRules::terRate('TK/0', 5_400_001));
        $this->assertSame(600, PayrollRules::terRate('K/1', 15_561_000));
        $this->assertSame(3400, PayrollRules::terRate('K/3', 2_000_000_000));
    }

    public function test_pmk_168_example_tuan_b_joins_in_september(): void
    {
        // Lampiran: joined 1 Sep 2024, TK/0, 15,500,000 a month, pension 100,000 a month,
        // TER withheld Sep-Nov 3,255,000. Biaya jabatan is capped at 4 x 500,000.
        $a = PayrollRules::annual(62_000_000, 400_000, 'TK/0', 3_255_000, 4);
        $this->assertSame(2_000_000, $a['biaya_jabatan']);
        $this->assertSame(59_600_000, $a['neto']);
        $this->assertSame(5_600_000, $a['pkp']);
        $this->assertSame(280_000, $a['annual_tax']);
        $this->assertSame(-2_975_000, $a['due']);
    }

    public function test_a_july_joiner_is_refunded_in_december(): void
    {
        $a = PayrollRules::annual(6 * 9_408_600, 6 * 270_000, 'TK/0', 5 * 164_650, 6);
        $this->assertSame(2_822_580, $a['biaya_jabatan']);   // 5%, under the 6 x 500,000 cap
        $this->assertSame(0, $a['pkp']);
        $this->assertSame(-823_250, $a['due']);
    }

    public function test_a_september_leaver_gets_the_yearly_calculation(): void
    {
        $a = PayrollRules::annual(9 * 15_561_000, 3_686_989, 'K/1', 8 * 933_660, 9);
        $this->assertSame(4_500_000, $a['biaya_jabatan']);
        $this->assertSame(68_862_000, $a['pkp']);            // rounded down to thousands
        $this->assertSame(4_329_300, $a['annual_tax']);
        $this->assertSame(-3_139_980, $a['due']);
    }

    public function test_pasal_17_interns_and_the_leave_payout_tax(): void
    {
        $this->assertSame(3_000_000, PayrollRules::pasal17(60_000_000));
        $this->assertSame(4_329_300, PayrollRules::pasal17(68_862_000));
        $this->assertSame(180_000, PayrollRules::internTax(3_600_000));
        $this->assertSame(0, PayrollRules::pesangonTax(3_571_429));        // PP 68/2009: 0% up to 50M
        $this->assertSame(0, PayrollRules::pesangonTax(50_000_000));
        $this->assertSame(500_000, PayrollRules::pesangonTax(60_000_000));
        $this->assertSame(5_500_000, PayrollRules::pesangonTax(120_000_000));
    }

    public function test_bpjs_for_a_monthly_wage(): void
    {
        $b = PayrollRules::bpjs(9_000_000, '2026-11');
        $this->assertSame(['jht' => 333_000, 'jkk' => 21_600, 'jkm' => 27_000, 'jp' => 180_000, 'kes' => 360_000], $b['employer']);
        $this->assertSame(['jht' => 180_000, 'jp' => 90_000, 'kes' => 90_000], $b['employee']);
    }

    public function test_bpjs_kesehatan_rounds_five_percent_once_at_the_minimum_wage_floor(): void
    {
        // Perdir 67/2021: 5% x 5,729,876 = 286,493.8 -> 286,494 (BPJS's own figure for Jakarta 2026).
        $b = PayrollRules::bpjs(5_000_000, '2026-11', 5_729_876);
        $this->assertSame(5_729_876, $b['kes_base']);
        $this->assertSame(286_494, $b['employer']['kes'] + $b['employee']['kes']);
        $this->assertSame(57_299, $b['employee']['kes']);
        // Where the two ways part: 5% of 5,729,890 = 286,494.5 -> 286,495; employee 1% 57,299;
        // the employer pays the rest, 229,196 (4% rounded on its own would be 229,195).
        $b = PayrollRules::bpjs(5_729_890, '2026-11');
        $this->assertSame([57_299, 229_196], [$b['employee']['kes'], $b['employer']['kes']]);
        // The 12M cap.
        $this->assertSame(120_000, PayrollRules::bpjs(30_000_000, '2026-11')['employee']['kes']);
    }

    public function test_the_jp_cap_changes_in_march(): void
    {
        $this->assertSame(105_474, PayrollRules::bpjs(15_000_000, '2026-02')['employee']['jp']);
        $this->assertSame(110_863, PayrollRules::bpjs(15_000_000, '2026-03')['employee']['jp']);
        $this->expectException(LogicException::class);
        PayrollRules::bpjs(15_000_000, '2027-03');
    }

    public function test_interns_get_jkk_and_jkm_only(): void
    {
        $b = PayrollRules::bpjs(4_000_000, '2026-11', 0, true);
        $this->assertSame(['jkk' => 9_600, 'jkm' => 12_000], $b['employer']);
        $this->assertSame([], $b['employee']);
    }

    public function test_the_day_rate_is_a_21st_or_a_25th_of_the_month(): void
    {
        $this->assertSame(3_571_429, PayrollRules::days(15_000_000, 5));     // 5-day week: ÷ 21
        $this->assertSame(357_143, PayrollRules::days(15_000_000, 0.5));
        config(['hris.work_days' => '1,2,3,4,5,6']);
        $this->assertSame(3_000_000, PayrollRules::days(15_000_000, 5));     // 6-day week: ÷ 25
    }

    public function test_the_jkk_rate_follows_the_risk_class(): void
    {
        $this->assertSame(240, PayrollRules::jkkRate());
        config(['hris.jkk_class' => 'high']);
        $this->assertSame(114_300, PayrollRules::bpjs(9_000_000, '2026-11')['employer']['jkk']);
    }
}
