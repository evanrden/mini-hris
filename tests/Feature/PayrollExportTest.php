<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\PayrollService;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/**
 * The payroll files (docs/research/16 §7). Test clock: Tuesday 10 Nov 2026.
 */
class PayrollExportTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tempFiles = [];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => Role::Admin]);
        config(['hris.company_npwp' => '0123456789012345']);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    private function employee(array $attributes = []): Employee
    {
        return Employee::factory()->create(['join_date' => '2025-01-06', 'end_date' => null, 'employment_status' => 'permanent',
            'probation_end_date' => null, 'contract_end_date' => null, 'gender' => 'M', 'ptkp_status' => 'TK/0', 'nik' => null,
            'base_salary' => 8_000_000, 'fixed_allowance' => 1_000_000, 'bank_name' => 'BCA', 'bank_account_number' => '5432109876',
            'bank_account_name' => 'Account Holder', ...$attributes]);
    }

    /** A November run, everyone at work every day, locked on 1 December and (optionally) paid. */
    private function lockedRun(bool $paid = false): PayrollRun
    {
        $this->travelTo('2026-12-01 09:00');
        $rows = [];
        foreach (Employee::pluck('id') as $id) {
            for ($d = CarbonImmutable::parse('2026-11-01'); $d->month === 11; $d = $d->addDay()) {
                if (WorkTime::isWorkingDay($d)) {
                    $date = $d->toDateString();
                    $rows[] = ['employee_id' => $id, 'date' => $date, 'clock_in' => "{$date} 07:55:00", 'clock_out' => "{$date} 17:05:00"];
                }
            }
        }
        DB::table('attendances')->insert($rows);
        $service = app(PayrollService::class);
        $run = $service->lock($service->runFor(CarbonImmutable::parse('2026-11-01')), $this->admin);

        return $paid ? $service->markPaid($run, $this->admin, '2026-11-25') : $run;
    }

    /** @return list<list<mixed>> */
    private function download(PayrollRun $run, string $kind, string $name): array
    {
        $response = $this->get(route('payroll.export', [$run->id, $kind]))->assertOk()->assertDownload($name);
        $this->tempFiles[] = $path = $response->getFile()->getPathname();
        if (str_ends_with($name, '.csv')) {
            return array_map(fn ($line) => str_getcsv($line, escape: ''), file($path, FILE_IGNORE_NEW_LINES));
        }
        if (str_ends_with($name, '.xml')) {
            return [[file_get_contents($path)]];
        }
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        return $rows;
    }

    public function test_viewers_get_no_payroll_files(): void
    {
        $this->employee();
        $run = $this->lockedRun();
        $this->actingAs(User::factory()->create(['role' => Role::Viewer]));
        foreach (['summary', 'bank', 'bpjs', 'bpmp-xml', 'bpmp-xlsx'] as $kind) {
            $this->get(route('payroll.export', [$run->id, $kind]))->assertForbidden();
        }
    }

    public function test_a_draft_gives_the_summary_but_not_the_files_to_pay_or_report(): void
    {
        $this->employee();
        $run = app(PayrollService::class)->calculate(CarbonImmutable::parse('2026-11-01'), $this->admin);
        $this->actingAs($this->admin);

        $rows = $this->download($run, 'summary', 'payroll-2026-11.xlsx');
        $this->assertSame('Payroll November 2026 (DRAFT: not final)', $rows[0][0]);
        foreach (['bank', 'bpjs', 'bpmp-xml'] as $kind) {
            $this->get(route('payroll.export', [$run->id, $kind]))->assertRedirect()
                ->assertSessionHas('export_error', 'Lock the month first: the bank, BPJS and Coretax files are made from final payslips.');
        }
        $this->get("/payroll/{$run->id}/export/other")->assertNotFound();
    }

    public function test_the_summary_adds_up(): void
    {
        $this->employee(['name' => 'Agus Salim', 'base_salary' => 8_000_000]);
        $this->employee(['name' => 'Bintang Laut', 'base_salary' => 12_000_000]);
        $run = $this->lockedRun();
        $this->actingAs($this->admin);

        $rows = $this->download($run, 'summary', 'payroll-2026-11.xlsx');
        $header = $rows[1];
        $agus = collect($rows)->first(fn ($r) => ($r[1] ?? null) === 'Agus Salim');
        $total = collect($rows)->first(fn ($r) => str_starts_with((string) ($r[0] ?? ''), 'Total'));
        $net = array_search('Net pay', $header, true);
        $this->assertSame(8_000_000, $agus[array_search('Basic', $header, true)]);
        $this->assertSame((int) $run->payslips()->sum('net_pay'), $total[$net]);
        $this->assertSame('Total (2)', $total[0]);
    }

    public function test_the_bank_list_has_net_pay_per_account_and_no_formulas(): void
    {
        $this->employee(['name' => '=HYPERLINK("http://x","pay")', 'bank_account_name' => 'Rina', 'bank_account_number' => '1234567890']);
        $this->employee(['name' => 'Tanpa Rekening', 'bank_name' => null, 'bank_account_number' => null, 'bank_account_name' => null]);
        $this->employee(['name' => 'Cuti Di Luar Tanggungan', 'base_salary' => 0, 'fixed_allowance' => 0]);   // net pay 0
        $run = $this->lockedRun(true);
        $this->actingAs($this->admin);

        $rows = $this->download($run, 'bank', 'bank-transfer-2026-11.csv');
        $this->assertSame(['No', 'Bank', 'Account number', 'Account name', 'Amount', 'Employee number', 'Employee name', 'Note'], $rows[0]);
        $this->assertCount(2, $rows);   // no account, or nothing to pay: left out
        $net = $run->payslips()->where('bank_account_name', 'Rina')->value('net_pay');
        $this->assertSame(['1', 'BCA', '1234567890', 'Rina', (string) $net], array_slice($rows[1], 0, 5));
        $this->assertSame('\'=HYPERLINK("http://x","pay")', $rows[1][6]);
        $this->assertSame('Gaji Nov 2026', $rows[1][7]);

        Livewire::withQueryParams(['month' => '2026-11'])->test('pages::payroll.index')->assertSee('Bank list leaves out 2')->assertSee('Tanpa Rekening (no bank account)')
            ->assertSee('Cuti Di Luar Tanggungan (nothing to pay)');
    }

    public function test_the_bpjs_report_matches_the_payslips(): void
    {
        $this->employee(['base_salary' => 15_000_000, 'fixed_allowance' => 0, 'bpjs_ketenagakerjaan_no' => '12345678901']);
        $run = $this->lockedRun();
        $this->actingAs($this->admin);

        $rows = $this->download($run, 'bpjs', 'bpjs-2026-11.xlsx');
        $row = $rows[2];
        $this->assertSame('12345678901', $row[2]);
        $this->assertSame([15_000_000, 11_086_300, 12_000_000], [$row[4], $row[5], $row[6]]);
        // JHT 3.7% + 2%, JKK 0.24%, JKM 0.3%, JP 2% + 1% on the cap, Kesehatan 4% + 1% on the cap.
        $this->assertSame([555_000, 300_000, 36_000, 45_000, 221_726, 110_863, 480_000, 120_000], array_slice($row, 7, 8));
        $this->assertSame([1_268_589, 600_000], [$row[15], $row[16]]);
    }

    public function test_the_coretax_bpmp_has_the_ter_payslips_with_a_nik(): void
    {
        $this->employee(['nik' => '3171012501900001', 'position' => 'Payroll Officer']);
        $this->employee(['name' => 'Magang Satu', 'employment_status' => 'intern', 'nik' => '3171012501900002']);
        $this->employee(['name' => 'Keluar November', 'end_date' => '2026-11-30', 'nik' => '3171012501900003']);
        $this->employee(['name' => 'Tanpa NIK']);
        $run = $this->lockedRun(true);
        $this->actingAs($this->admin);

        $xml = simplexml_load_string($this->download($run, 'bpmp-xml', 'coretax-bpmp-2026-11.xml')[0][0]);
        $this->assertSame('0123456789012345', (string) $xml->TIN);
        $this->assertCount(1, $xml->ListOfMmPayroll->MmPayroll);
        $row = $xml->ListOfMmPayroll->MmPayroll[0];
        $p = $run->payslips()->where('position', 'Payroll Officer')->first();   // no attendance: absent days cut the gross
        $this->assertSame(['11', '2026', 'Resident', '3171012501900001', 'TK/0', 'Payroll Officer', 'N/A', '21-100-01',
            (string) $p->tax_gross, (string) ($p->ter_rate_bp / 100),
            '0123456789012345000000', '2026-11-25'],
            [(string) $row->TaxPeriodMonth, (string) $row->TaxPeriodYear, (string) $row->CounterpartOpt, (string) $row->CounterpartTin,
                (string) $row->StatusTaxExemption, (string) $row->Position, (string) $row->TaxCertificate, (string) $row->TaxObjectCode,
                (string) $row->Gross, (string) $row->Rate, (string) $row->IDPlaceOfBusinessActivity, (string) $row->WithholdingDate]);
        $this->assertSame('true', (string) $row->CounterpartPassport->attributes('http://www.w3.org/2001/XMLSchema-instance')['nil']);

        $rows = $this->download($run, 'bpmp-xlsx', 'coretax-bpmp-2026-11.xlsx');
        $this->assertSame(['NPWP Pemotong', '0123456789012345'], array_slice($rows[0], 0, 2));   // the reader pads short rows
        $this->assertSame('Masa Pajak', $rows[1][0]);
        $left = implode(' | ', array_map(fn ($r) => (string) ($r[0] ?? ''), array_slice($rows, 4)));
        $this->assertStringContainsString('Magang Satu (intern: goes on a BP21 (21-100-16))', $left);
        $this->assertStringContainsString('Keluar November (last tax period: goes on the BPA1)', $left);
        $this->assertStringContainsString('Tanpa NIK (no valid NIK on file)', $left);
    }

    public function test_the_coretax_file_needs_the_company_npwp(): void
    {
        config(['hris.company_npwp' => null]);
        $this->employee();
        $run = $this->lockedRun();
        $this->actingAs($this->admin);

        $this->get(route('payroll.export', [$run->id, 'bpmp-xml']))->assertRedirect()
            ->assertSessionHas('export_error', 'Set the company NPWP (16 digits) as HRIS_COMPANY_NPWP first.');
        Livewire::withQueryParams(['month' => '2026-11'])->test('pages::payroll.index')->assertSee('Coretax file: Set the company NPWP');
    }
}
