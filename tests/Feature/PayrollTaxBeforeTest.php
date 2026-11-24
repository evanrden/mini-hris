<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\Payslip;
use App\Models\TaxOpeningBalance;
use App\Models\User;
use App\Services\PayrollService;
use App\Services\TaxOpeningBalances;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review 6, batch C: a company that starts Mini HRIS mid-year enters the pay and tax of the
 * months before, so December's yearly tax covers the whole year (PMK 168/2023 Pasal 10, 15;
 * docs/research/17 §4). Here Mini HRIS starts with October 2026; the clock is 1 Dec 2026.
 */
class PayrollTaxBeforeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 09:00');
        $this->admin = User::factory()->create(['role' => Role::Admin]);
    }

    private function employee(array $attributes = []): Employee
    {
        $e = Employee::factory()->create(['join_date' => '2020-01-06', 'end_date' => null, 'employment_status' => 'permanent',
            'probation_end_date' => null, 'contract_end_date' => null, 'gender' => 'M', 'ptkp_status' => 'TK/0', 'birth_date' => '1990-01-01',
            'base_salary' => 9_000_000, 'fixed_allowance' => 0, ...$attributes]);
        $rows = [];
        for ($d = CarbonImmutable::parse('2026-10-01'); $d->toDateString() <= '2026-11-30'; $d = $d->addDay()) {
            if (WorkTime::isWorkingDay($d) && $e->isEmployedOn($d)) {
                $date = $d->toDateString();
                $rows[] = ['employee_id' => $e->id, 'date' => $date, 'clock_in' => "{$date} 07:55:00", 'clock_out' => "{$date} 17:05:00"];
            }
        }
        DB::table('attendances')->insert($rows);

        return $e;
    }

    private function service(): PayrollService
    {
        return app(PayrollService::class);
    }

    private function lockOctoberAndNovember(): void
    {
        foreach (['2026-10-01', '2026-11-01'] as $m) {
            $this->service()->lock($this->service()->runFor(CarbonImmutable::parse($m)), $this->admin);
        }
    }

    private function december(Employee $e): Payslip
    {
        return $this->service()->calculate(CarbonImmutable::parse('2026-12-01'), $this->admin)->payslips()->where('employee_id', $e->id)->first();
    }

    private function save(Employee $e, array $data = []): TaxOpeningBalance
    {
        return app(TaxOpeningBalances::class)->save(['employee_id' => $e->id, 'year' => 2026, 'from_month' => 1, 'to_month' => 9,
            'tax_gross' => 84_677_400, 'pension' => 2_430_000, 'pph21' => 1_481_850, ...$data], $this->admin);
    }

    private function errors(callable $fn): array
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return array_map(fn (array $m) => $m[0], $e->errors());
        }
        $this->fail('Expected a validation error.');
    }

    public function test_the_months_before_mini_hris_go_into_the_yearly_tax(): void
    {
        $e = $this->employee();
        $this->lockOctoberAndNovember();
        $this->save($e);   // 9 × 9,408,600 gross, 9 × 270,000 JHT + JP, 9 × 164,650 TER tax

        $p = $this->december($e);
        $months = Payslip::where('employee_id', $e->id)->get();
        $this->assertSame(12, $p->notes['annual']['months']);
        $this->assertSame(84_677_400 + (int) $months->sum('tax_gross'), $p->notes['annual']['gross']);
        $this->assertSame(1_481_850 + (int) $months->where('id', '!=', $p->id)->sum('pph21'), $p->notes['annual']['withheld']);
        $this->assertSame($p->notes['annual']['due'], $p->pph21);
        $this->assertEmpty(array_filter($p->notes['warnings'], fn (string $w) => str_contains($w, 'not in the yearly tax')));
    }

    public function test_without_them_the_refund_is_held_back(): void
    {
        $e = $this->employee();
        $this->lockOctoberAndNovember();

        $p = $this->december($e);
        $this->assertSame(3, $p->notes['annual']['months']);
        $this->assertLessThan(0, $p->notes['annual']['due']);   // three months' pay against a whole year's PTKP
        $this->assertSame(0, $p->pph21);
        $this->assertSame(0, $p->lines()->where('code', 'pph21_refund')->count());
        $this->assertContains('9 of the 12 months worked this year are not in the yearly tax: enter their pay and tax under Payroll > Tax before Mini HRIS. The refund is held back until then.',
            $p->notes['warnings']);
    }

    public function test_the_page_lists_who_needs_it_and_saves_it(): void
    {
        $e = $this->employee(['name' => 'Sekar Arum']);
        $this->employee(['name' => 'Baru Masuk', 'join_date' => '2026-10-05']);   // started with Mini HRIS
        Employee::factory()->create(['name' => 'Anak Magang', 'employment_status' => 'intern', 'join_date' => '2026-02-02', 'end_date' => null]);
        $this->service()->calculate(CarbonImmutable::parse('2026-10-01'), $this->admin);

        $rows = app(TaxOpeningBalances::class)->forYear(2026);
        $this->assertSame([['Sekar Arum', 1, 9]], array_map(fn (array $r) => [$r['employee']->name, $r['from'], $r['to']], $rows));

        $this->actingAs($this->admin);
        Livewire::test('pages::payroll.tax-before')->assertSee('Sekar Arum')->assertSee('1 person not entered yet')
            ->call('open', $e->id)->assertSet('from_month', '1')->assertSet('to_month', '9')
            ->set('tax_gross', '84677400')->set('pension', '2430000')->set('pph21', '1481850')->call('save')->assertHasNoErrors()
            ->assertSee('Jan-Sep 2026')->assertSee('Rp 1.481.850');
        $this->assertSame(1_481_850, TaxOpeningBalance::where('employee_id', $e->id)->value('pph21'));
    }

    public function test_viewers_cannot_open_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Viewer]));
        $this->get(route('payroll.tax-before'))->assertForbidden();
    }

    public function test_the_months_must_be_before_mini_hris_and_while_employed(): void
    {
        $e = $this->employee(['join_date' => '2026-03-02']);
        $this->service()->calculate(CarbonImmutable::parse('2026-10-01'), $this->admin);
        $intern = Employee::factory()->create(['employment_status' => 'intern', 'join_date' => '2026-02-02', 'end_date' => null]);

        $this->assertSame(['to_month' => "Mini HRIS has {$e->name}'s payslips from October: enter the months before it only."],
            $this->errors(fn () => $this->save($e, ['from_month' => 3, 'to_month' => 10])));
        $this->assertSame(['from_month' => "{$e->name} joined on 2 Mar 2026: start from March."],
            $this->errors(fn () => $this->save($e, ['from_month' => 1])));
        $this->assertSame(['pension' => 'JHT + JP can\'t be more than the gross.'],
            $this->errors(fn () => $this->save($e, ['from_month' => 3, 'tax_gross' => 100, 'pension' => 200])));
        $this->assertSame(['employee_id' => 'Interns are taxed on each payment, with no yearly calculation: nothing to enter.'],
            array_intersect_key($this->errors(fn () => $this->save($intern, ['from_month' => 2])), ['employee_id' => 1]));
        $this->assertSame(7, $this->save($e, ['from_month' => 3])->months());
    }

    public function test_it_cannot_change_under_a_final_yearly_tax(): void
    {
        $e = $this->employee();
        $record = $this->save($e);
        $this->lockOctoberAndNovember();
        $this->travelTo('2027-01-04 09:00');
        $this->service()->lock($this->service()->runFor(CarbonImmutable::parse('2026-12-01')), $this->admin);

        $message = "{$e->name}'s yearly tax in December 2026 is final and used these numbers: an admin must unlock that month first.";
        $this->assertSame(['employee_id' => $message], $this->errors(fn () => $this->save($e, ['pph21' => 1])));
        $this->assertSame(['employee_id' => $message], $this->errors(fn () => app(TaxOpeningBalances::class)->remove($record)));
    }

    public function test_a_month_also_in_the_record_is_flagged(): void
    {
        $e = $this->employee();
        $this->save($e, ['to_month' => 10]);
        $p = $this->service()->calculate(CarbonImmutable::parse('2026-10-01'), $this->admin)->payslips()->first();
        $this->assertContains('October is also in the tax before Mini HRIS: shorten that record, or the yearly tax counts the month twice.', $p->notes['warnings']);
    }

    public function test_the_demo_data_has_the_months_before_mini_hris(): void
    {
        $this->travelTo('2026-11-10 12:00');
        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThan(0, TaxOpeningBalance::count());
        $this->assertSame([], array_values(array_filter(app(TaxOpeningBalances::class)->forYear(2026), fn (array $r) => $r['record'] === null)));
        // December's yearly tax for everyone: Jan-Sep from the records, then October (paid),
        // November (draft) and December here.
        $december = $this->service()->calculate(CarbonImmutable::parse('2026-12-01'), $this->admin)->payslips()->where('tax_method', 'annual')->get();
        $this->assertNotEmpty($december);
        foreach ($december as $p) {
            $this->assertEmpty(array_filter($p->notes['warnings'], fn (string $w) => str_contains($w, 'not in the yearly tax')), $p->name);
        }
    }
}
