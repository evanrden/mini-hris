<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\PayrollService;
use App\Services\TaxOpeningBalances;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review 7, batch F: the payroll must not run a query per payslip, nor render every person on
 * one page (found in the data review 7, items M2 and M3, and the code review 7, item L5).
 * The numbers below are head room, not targets: what matters is that they stay flat as people
 * are added.
 */
class PayrollPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => Role::Admin]);
    }

    /**
     * @param  array<string, mixed>  $attrs
     * @return Collection<int, Employee>
     */
    private function staff(int $count, array $attrs = [])
    {
        return Employee::factory()->count($count)->create($attrs + ['join_date' => '2020-01-01', 'end_date' => null,
            'employment_status' => 'permanent', 'probation_end_date' => null, 'contract_end_date' => null, 'ptkp_status' => 'TK/0',
            'birth_date' => '1985-03-03', 'base_salary' => 10_000_000, 'fixed_allowance' => 0, 'jp_deferred' => false]);
    }

    /** Attendance for everyone who has none yet, written in bulk so the test itself stays quick. */
    private function attendAll(string $month, int $days = 10): void
    {
        $start = CarbonImmutable::parse($month);
        $dates = [];
        for ($d = $start, $n = 0; $n < $days && $d->month === $start->month; $d = $d->addDay()) {
            if (WorkTime::isWorkingDay($d)) {
                $dates[] = $d->toDateString();
                $n++;
            }
        }
        $rows = [];
        foreach (Employee::whereDoesntHave('attendances')->pluck('id') as $id) {
            foreach ($dates as $date) {
                $rows[] = ['employee_id' => $id, 'date' => $date, 'clock_in' => "{$date} 07:55:00", 'clock_out' => "{$date} 17:05:00"];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('attendances')->insert($chunk);
        }
    }

    /**
     * The SQL run while $fn works.
     *
     * @return list<string>
     */
    private function queriesOf(callable $fn): array
    {
        $sql = [];
        DB::listen(function (QueryExecuted $q) use (&$sql) {
            $sql[] = $q->sql;
        });
        try {
            $fn();
        } finally {
            // Laravel can't forget one listener, so drop every query listener of this test.
            DB::getEventDispatcher()->forget(QueryExecuted::class);
        }

        return $sql;
    }

    private function calculate(string $month): PayrollRun
    {
        return app(PayrollService::class)->calculate(CarbonImmutable::parse($month), $this->admin);
    }

    public function test_calculating_a_month_writes_the_payslips_in_bulk(): void
    {
        $this->staff(40);
        $this->attendAll('2026-11-01');

        $sql = $this->queriesOf(function () {
            $run = $this->calculate('2026-11-01');
            $this->assertSame(40, $run->payslips()->count());
        });
        $this->assertGreaterThan(200, DB::table('payslip_lines')->count());   // one INSERT each would be 200+

        $inserts = count(array_filter($sql, fn (string $s) => str_starts_with($s, 'insert into')));
        $this->assertLessThanOrEqual(6, $inserts, "INSERT statements: {$inserts}");
        $this->assertLessThanOrEqual(40, count($sql), 'queries: '.count($sql));
    }

    public function test_twice_the_people_does_not_mean_twice_the_queries(): void
    {
        $this->staff(20);
        $this->attendAll('2026-11-01');
        $small = count($this->queriesOf(fn () => $this->calculate('2026-11-01')));

        $this->staff(20);
        $this->attendAll('2026-11-01');
        $big = count($this->queriesOf(fn () => $this->calculate('2026-11-01')));

        $this->assertSame(40, PayrollRun::where('month', '2026-11-01')->first()->payslips()->count());
        $this->assertLessThanOrEqual($small, $big, "20 people: {$small} queries, 40 people: {$big}");
    }

    public function test_many_leavers_are_settled_without_a_query_each(): void
    {
        $this->travelTo('2026-12-02 09:00');
        $staff = $this->staff(12);
        $this->attendAll('2026-11-01', 15);
        $service = app(PayrollService::class);
        $november = $service->lock($service->runFor(CarbonImmutable::parse('2026-11-01')), $this->admin);
        $service->markPaid($november, $this->admin, '2026-11-30');
        // Every last working day recorded only after November was paid: 12 settlements in December.
        Employee::whereKey($staff->pluck('id'))->update(['end_date' => '2026-11-27']);

        $sql = $this->queriesOf(function () {
            $run = $this->calculate('2026-12-01');
            $this->assertSame(12, $run->payslips()->whereNotNull('settlement_for')->count());
        });

        $this->assertLessThanOrEqual(70, count($sql), 'queries: '.count($sql));
    }

    public function test_the_payslip_list_shows_one_page_and_counts_the_notes_of_the_whole_run(): void
    {
        // Basic salary below 75% of basic + allowance (UU 27/2026 Pasal 150): every payslip gets a note.
        $this->staff(60, ['base_salary' => 2_000_000, 'fixed_allowance' => 8_000_000]);
        $this->attendAll('2026-11-01');
        $this->calculate('2026-11-01');

        $this->actingAs($this->admin);
        $first = Livewire::withQueryParams(['month' => '2026-11'])->test('pages::payroll.index');
        $this->assertSame(50, substr_count($first->html(), 'aria-label="Open the payslip of'));
        $first->assertSee('60 payslips with notes to check');

        $second = Livewire::withQueryParams(['month' => '2026-11', 'page' => '2'])->test('pages::payroll.index');
        $this->assertSame(10, substr_count($second->html(), 'aria-label="Open the payslip of'));

        // Paging inside the component (what the buttons do) must keep the month and the totals.
        $first->call('gotoPage', 2);
        $this->assertSame(10, substr_count($first->html(), 'aria-label="Open the payslip of'));
        $first->assertSee('November 2026')->assertSee('60 payslips with notes to check');
    }

    public function test_the_tax_before_list_shows_one_page(): void
    {
        $this->staff(60, ['join_date' => '2026-01-05']);
        $this->attendAll('2026-11-01');
        $this->calculate('2026-11-01');
        $this->assertCount(60, app(TaxOpeningBalances::class)->forYear(2026));

        $this->actingAs($this->admin);
        $first = Livewire::test('pages::payroll.tax-before');
        $this->assertSame(50, substr_count($first->html(), 'wire:click="open('));
        $first->assertSee('60 people not entered yet');

        $second = Livewire::withQueryParams(['page' => '2'])->test('pages::payroll.tax-before');
        $this->assertSame(10, substr_count($second->html(), 'wire:click="open('));
    }
}
