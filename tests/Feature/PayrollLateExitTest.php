<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use App\Services\LeaveBalances;
use App\Services\OvertimeService;
use App\Services\PayrollExports;
use App\Services\PayrollService;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/**
 * Review 6, batch B (part 2): a last working day recorded after its month was paid. The last tax
 * period stays that month (PMK 168/2023 Pasal 1 angka 18, 15(1)); the next open month pays the
 * final settlement (docs/research/17 §3). The doc 16 §9 leaver: K/1, 15,000,000, leaves 30 Sep
 * 2026, 5 unused leave days. Clock: 1 Dec 2026.
 */
class PayrollLateExitTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Employee $e;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 09:00');
        $this->admin = User::factory()->create(['role' => Role::Admin]);
        $this->e = Employee::factory()->create(['join_date' => '2020-01-01', 'end_date' => null, 'employment_status' => 'permanent',
            'probation_end_date' => null, 'contract_end_date' => null, 'gender' => 'M', 'ptkp_status' => 'K/1', 'birth_date' => '1985-03-03',
            'nik' => null, 'base_salary' => 15_000_000, 'fixed_allowance' => 0]);
        $rows = [];
        for ($d = CarbonImmutable::parse('2026-01-01'); $d->toDateString() <= '2026-11-30'; $d = $d->addDay()) {
            if (WorkTime::isWorkingDay($d)) {
                $date = $d->toDateString();
                $rows[] = ['employee_id' => $this->e->id, 'date' => $date, 'clock_in' => "{$date} 07:55:00", 'clock_out' => "{$date} 17:05:00"];
            }
        }
        DB::table('attendances')->insert($rows);
        $balances = app(LeaveBalances::class);
        $balances->grantAllDue(CarbonImmutable::parse('2026-09-30'));
        $balances->adjust($this->e, LeaveType::byCode(LeaveType::ANNUAL), -7, 'Taken before Mini HRIS', $this->admin);
    }

    private function service(): PayrollService
    {
        return app(PayrollService::class);
    }

    /** January to September locked by TER (the exit wasn't known yet); September paid. */
    private function paidThroughSeptember(): void
    {
        for ($m = CarbonImmutable::parse('2026-01-01'); $m->month <= 9; $m = $m->addMonth()) {
            $run = $this->service()->lock($this->service()->runFor($m), $this->admin);
        }
        $this->service()->markPaid($run, $this->admin, '2026-09-30');
    }

    private function october(): Payslip
    {
        return $this->service()->calculate(CarbonImmutable::parse('2026-10-01'), $this->admin)->payslips()->with('lines')
            ->where('employee_id', $this->e->id)->firstOrFail();
    }

    public function test_the_next_open_month_pays_the_final_settlement(): void
    {
        $this->paidThroughSeptember();
        $this->assertSame(9 * 933_660, (int) Payslip::where('employee_id', $this->e->id)->sum('pph21'));   // September too, by TER
        $this->e->update(['end_date' => '2026-09-30']);

        $p = $this->october();
        $this->assertSame('2026-09-01', $p->settlement_for->toDateString());
        $this->assertSame('annual', $p->tax_method);
        $this->assertSame([68_862_000, 4_329_300, 9], [$p->notes['annual']['pkp'], $p->notes['annual']['annual_tax'], $p->notes['annual']['months']]);
        // On time, September would have refunded 3,139,980 instead of withholding 933,660.
        $this->assertSame(3_139_980 + 933_660, $p->line('pph21_correction'));
        $this->assertSame('PPh 21 refund: September 2026 recalculated as the last month', $p->lines->firstWhere('code', 'pph21_correction')->label);
        $this->assertSame(3_571_429, $p->line('leave_payout'));
        $this->assertSame(0, $p->final_tax);
        $this->assertSame([0, 0, 0], [$p->line('basic'), $p->employee_bpjs, $p->employer_bpjs]);
        $this->assertSame(3_139_980 + 933_660 + 3_571_429, $p->net_pay);
        $this->assertStringContainsString('The last tax period stays September 2026 (PMK 168/2023 Pasal 1 and 15): in Coretax, cancel September\'s BPMP for this person, issue the BPA1 for January to September and correct September\'s SPT Masa. A refund was due by the end of October 2026',
            implode(' ', $p->notes['warnings']));

        $this->assertStringContainsString('was recorded after September 2026 was paid.', implode(' ', $p->notes['warnings']));
        $this->actingAs($this->admin);
        Livewire::test('pages::payroll.payslip', ['payslip' => $p->id])->assertSee('None this month: a final settlement has no BPJS.')
            ->assertDontSee('JKK, JKM and BPJS Kesehatan count in the PPh 21 gross');

        // Locked in October: the Coretax file leaves it out with the reason, and November doesn't settle it again.
        config(['hris.company_npwp' => '0123456789012345']);
        $october = $this->service()->lock($p->run, $this->admin);
        $this->actingAs($this->admin);
        Livewire::withQueryParams(['month' => '2026-10'])->test('pages::payroll.index')
            ->assertSee('Final settlement: left in September 2026')
            ->assertSee('left in September 2026: cancel that month&#039;s BPMP and issue the BPA1', false);
        $this->assertSame(0, $this->service()->calculate(CarbonImmutable::parse('2026-11-01'), $this->admin)->payslips()->where('employee_id', $this->e->id)->count());
        $this->assertSame(1, $october->payslips()->count());
    }

    public function test_salary_paid_after_the_last_working_day_is_flagged_not_deducted(): void
    {
        $this->paidThroughSeptember();
        $overtime = app(OvertimeService::class);
        $r = $overtime->file(['employee_id' => $this->e->id, 'date' => '2026-09-14', 'start_time' => '17:00', 'end_time' => '19:00',
            'break_minutes' => 0, 'reason' => 'Handover', 'consent' => true], $this->admin);
        $overtime->approve($r, $this->admin);   // approved after September was locked
        $this->e->update(['end_date' => '2026-09-15']);
        $after = 0;
        for ($d = CarbonImmutable::parse('2026-09-16'); $d->month === 9; $d = $d->addDay()) {
            $after += WorkTime::isWorkingDay($d) ? 1 : 0;
        }

        $p = $this->october();
        $this->assertStringContainsString("September 2026 paid {$after} working days after the last working day: about Rp ", implode(' ', $p->notes['warnings']));
        $this->assertSame(0, $p->other_deductions);
        $this->assertGreaterThan(0, $p->line('overtime_late'));   // in the yearly tax of September
        $this->assertSame($p->line('overtime_late'), $p->tax_gross);
        $this->assertStringContainsString('Overtime from September 2026 is paid after its payday', implode(' ', $p->notes['warnings']));
    }

    public function test_a_locked_exit_month_is_unlocked_first_and_a_later_paid_month_blocks_it(): void
    {
        DB::table('attendances')->where('date', '>', '2026-09-30')->delete();   // they really stopped coming after September
        for ($m = CarbonImmutable::parse('2026-01-01'); $m->month <= 9; $m = $m->addMonth()) {
            $this->service()->lock($this->service()->runFor($m), $this->admin);
        }
        $this->actingAs($this->admin);
        $form = fn () => Livewire::test('pages::employees.index')->call('edit', $this->e->id)->set('end_date', '2026-09-30')->call('save');

        $this->assertSame(['September 2026\'s payroll is locked: an admin must unlock it first, so the final pay is worked out in that month.'],
            $form()->errors()->get('end_date'));

        $this->service()->markPaid(PayrollRun::where('month', '2026-09-01')->first(), $this->admin, '2026-09-30');
        $october = $this->service()->lock($this->service()->runFor(CarbonImmutable::parse('2026-10-01')), $this->admin);
        $this->assertSame(["{$this->e->name} is on October 2026's payroll, which is locked: the last working day can't be before 1 Oct 2026."],
            $form()->errors()->get('end_date'));
        $this->assertNull($this->e->fresh()->end_date);

        // Into the paid September with October still open: saved, and settled in October.
        $this->service()->unlock($october, $this->admin, 'Exit recorded late');
        $form()->assertHasNoErrors();
        $this->assertSame('2026-09-30', $this->e->fresh()->end_date->toDateString());
    }

    public function test_the_bpjs_report_leaves_the_settlement_out(): void
    {
        $this->paidThroughSeptember();
        $this->e->update(['end_date' => '2026-09-30']);
        Employee::factory()->create(['join_date' => '2025-01-06', 'end_date' => null, 'employment_status' => 'permanent', 'base_salary' => 6_000_000]);
        $run = $this->service()->lock($this->service()->runFor(CarbonImmutable::parse('2026-10-01')), $this->admin);

        $path = app(PayrollExports::class)->bpjs($run);
        try {
            $reader = new Reader;
            $reader->open($path);
            $names = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $names[] = (string) ($row->toArray()[1] ?? '');
                }
            }
            $reader->close();
        } finally {
            @unlink($path);
        }
        $this->assertNotContains($this->e->name, $names);
        $this->assertSame(2, $run->payslips()->count());
    }
}
