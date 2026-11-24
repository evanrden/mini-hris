<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\User;
use App\Services\PayrollService;
use App\Support\PayrollRules;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review 6, batch E: BPJS JP stops at the JP pension age (PP 45/2015 Pasal 15, Permenaker 29/2015
 * Pasal 5 and 18; docs/research/17 §7). Test clock: Tue 10 Nov 2026.
 */
class PayrollPensionAgeTest extends TestCase
{
    use RefreshDatabase;

    private function jp(string $birth, string $join, string $month, bool $deferred = false): array
    {
        return PayrollRules::jp(CarbonImmutable::parse($birth), CarbonImmutable::parse($join), $deferred, $month);
    }

    public function test_the_jp_pension_age_rises_a_year_every_three_years(): void
    {
        $ages = [];
        foreach ([2018, 2019, 2021, 2022, 2024, 2025, 2027, 2028, 2030, 2042, 2043, 2060] as $year) {
            $ages[$year] = PayrollRules::jpPensionAge($year);
        }
        $this->assertSame([2018 => 56, 2019 => 57, 2021 => 57, 2022 => 58, 2024 => 58, 2025 => 59, 2027 => 59, 2028 => 60, 2030 => 60,
            2042 => 64, 2043 => 65, 2060 => 65], $ages);
    }

    public function test_jp_stops_after_the_birthday_month_of_the_pension_year(): void
    {
        // Born Aug 1967: 58 in 2025 (the age is already 59), 59 in 2026, so August 2026 (CATAPA's example).
        $this->assertSame(['due' => true, 'note' => null], $this->jp('1967-08-03', '2010-01-04', '2026-07'));
        $this->assertSame(['due' => true, 'note' => 'Last BPJS JP contribution: the JP pension age of 59 is reached in August 2026 (PP 45/2015 Pasal 15).'],
            $this->jp('1967-08-03', '2010-01-04', '2026-08'));
        $this->assertSame(['due' => false, 'note' => 'No BPJS JP: past the JP pension age of 59 (August 2026) (PP 45/2015 Pasal 15, Permenaker 29/2015 Pasal 18(5)).'],
            $this->jp('1967-08-03', '2010-01-04', '2026-09'));

        $this->assertTrue($this->jp('1966-12-20', '2010-01-04', '2024-12')['due']);      // 58 in 2024
        $this->assertFalse($this->jp('1966-12-20', '2010-01-04', '2025-01')['due']);
        $this->assertTrue($this->jp('1969-05-01', '2010-01-04', '2029-05')['due']);      // 60 in 2029 (59 in 2028 is too young)
        $this->assertFalse($this->jp('1969-05-01', '2010-01-04', '2029-06')['due']);
        $this->assertFalse($this->jp('1960-05-10', '2010-01-04', '2026-11')['due']);     // the reviewer's case: 2016
    }

    public function test_a_deferral_keeps_jp_for_at_most_three_more_years(): void
    {
        $this->assertSame(['due' => true, 'note' => 'BPJS JP goes on after the pension age at the employee\'s choice, until they stop work or August 2029 (PP 45/2015 Pasal 15(4)).'],
            $this->jp('1967-08-03', '2010-01-04', '2026-09', true));
        $this->assertSame('Last BPJS JP contribution: 3 years after the JP pension age, the longest the pension can be put off (PP 45/2015 Pasal 15(4)).',
            $this->jp('1967-08-03', '2010-01-04', '2029-08', true)['note']);
        $this->assertFalse($this->jp('1967-08-03', '2010-01-04', '2029-09', true)['due']);
    }

    public function test_someone_joining_within_a_month_of_the_pension_age_has_no_jp(): void
    {
        $this->assertSame(['due' => false, 'note' => 'No BPJS JP: joined less than a month before the JP pension age of 59 (August 2026), so JP can\'t be registered (Permenaker 29/2015 Pasal 5).'],
            $this->jp('1967-08-03', '2026-07-15', '2026-07'));
        $this->assertFalse($this->jp('1966-12-20', '2025-03-03', '2026-11')['due']);   // joined after it
        $this->assertTrue($this->jp('1967-08-03', '2026-06-30', '2026-07')['due']);    // more than a month before
        $this->assertTrue(PayrollRules::jp(null, CarbonImmutable::parse('2010-01-04'), false, '2026-11')['due']);   // no birth date: charged
    }

    public function test_the_payslip_has_no_jp_past_the_pension_age_but_keeps_the_other_bpjs(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $e = Employee::factory()->create(['join_date' => '2010-01-04', 'end_date' => null, 'employment_status' => 'permanent',
            'probation_end_date' => null, 'contract_end_date' => null, 'gender' => 'M', 'ptkp_status' => 'TK/0', 'birth_date' => '1960-05-10',
            'base_salary' => 9_000_000, 'fixed_allowance' => 0]);
        $p = app(PayrollService::class)->calculate(CarbonImmutable::parse('2026-11-01'), $admin)->payslips()->with('lines')->first();

        $this->assertSame(0, $p->line('jp', 'deduction'));
        $this->assertSame(0, $p->line('jp', 'employer'));
        $this->assertSame(180_000, $p->line('jht', 'deduction'));
        $this->assertSame(90_000, $p->line('kes', 'deduction'));
        $this->assertSame(0, $p->notes['bpjs']['jp_base']);
        $this->assertContains('No BPJS JP: past the JP pension age of 56 (May 2016) (PP 45/2015 Pasal 15, Permenaker 29/2015 Pasal 18(5)).', $p->notes['warnings']);
    }

    public function test_hr_records_a_jp_deferral_on_the_employee(): void
    {
        $e = Employee::factory()->create(['join_date' => '2010-01-04', 'employment_status' => 'permanent', 'end_date' => null,
            'probation_end_date' => null, 'contract_end_date' => null, 'nik' => null]);
        $this->actingAs(User::factory()->create(['role' => Role::Admin]));

        Livewire::test('pages::employees.index')->call('edit', $e->id)->assertSee('Keeps paying BPJS JP after the JP pension age')
            ->set('jp_deferred', true)->call('save')->assertHasNoErrors();
        $this->assertTrue($e->fresh()->jp_deferred);
        Livewire::test('pages::employees.index')->call('edit', $e->id)->assertSet('jp_deferred', true);   // shown again when edited
    }
}
