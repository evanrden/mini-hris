<?php

namespace Tests\Unit;

use App\Support\EmploymentRules;
use App\Support\IndonesianId;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class IndonesianIdTest extends TestCase
{
    public function test_nik_format(): void
    {
        $this->assertTrue(IndonesianId::nikLooksValid('3174014503950001'));   // woman, 5 Mar 1995
        $this->assertTrue(IndonesianId::nikLooksValid('3174010503950001'));   // man, 5 Mar 1995
        $this->assertFalse(IndonesianId::nikLooksValid('0074010503950001'));  // province 00
        $this->assertFalse(IndonesianId::nikLooksValid('3174013203950001'));  // day 32
        $this->assertFalse(IndonesianId::nikLooksValid('3174017203950001'));  // day 72 (= 32 + 40)
        $this->assertFalse(IndonesianId::nikLooksValid('3174010513950001'));  // month 13
        $this->assertFalse(IndonesianId::nikLooksValid('3174010503950000'));  // sequence 0000
        $this->assertFalse(IndonesianId::nikLooksValid('317401050395000'));   // 15 digits
    }

    public function test_nik_birth_date_and_gender(): void
    {
        $birth = CarbonImmutable::parse('1995-03-05');
        $this->assertTrue(IndonesianId::nikMatches('3174014503950001', $birth, 'F'));
        $this->assertFalse(IndonesianId::nikMatches('3174014503950001', $birth, 'M'));
        $this->assertTrue(IndonesianId::nikMatches('3174010503950001', $birth, 'M'));
        $this->assertTrue(IndonesianId::nikMatches('3174017112990001', CarbonImmutable::parse('1999-12-31'), 'F'));
    }

    public function test_digits(): void
    {
        $this->assertSame('3174014503950001', IndonesianId::digits('3174.0145-0395 0001'));
        $this->assertSame('', IndonesianId::digits(null));
    }

    public function test_contract_rules(): void
    {
        $join = CarbonImmutable::parse('2026-11-02');
        $d = fn (string $s) => CarbonImmutable::parse($s);

        $this->assertSame([], EmploymentRules::check('contract', $join, $d('2030-11-01'), null));
        $this->assertArrayHasKey('contract_end_date', EmploymentRules::check('contract', $join, $d('2030-11-02'), null));
        $this->assertArrayHasKey('contract_end_date', EmploymentRules::check('contract', $join, null, null));
        $this->assertArrayHasKey('probation_end_date', EmploymentRules::check('contract', $join, $d('2027-11-01'), $d('2027-01-01')));
        $this->assertSame([], EmploymentRules::check('intern', $join, null, null));
        $this->assertArrayHasKey('probation_end_date', EmploymentRules::check('intern', $join, null, $d('2026-12-01')));
        $this->assertSame([], EmploymentRules::check('permanent', $join, null, $d('2027-02-02')));
        $this->assertArrayHasKey('probation_end_date', EmploymentRules::check('permanent', $join, null, $d('2027-02-03')));
        $this->assertArrayHasKey('contract_end_date', EmploymentRules::check('permanent', $join, $d('2027-02-03'), null));
    }
}
