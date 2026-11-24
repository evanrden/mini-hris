<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Services\Concerns\WritesXlsx;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;
use XMLWriter;

/**
 * The files a payroll month produces (docs/research/16 §7):
 *  - summary: every payslip with its lines in columns, totals, and totals per department;
 *  - bank:    a transfer list (CSV) of net pay per account, in the columns every Indonesian bank's
 *             bulk-transfer upload asks for; reformat it to your bank's template if needed;
 *  - bpjs:    contributions per employee and programme, as on the BPJS invoices;
 *  - bpmp:    Coretax e-Bupot 21 for permanent employees taxed by TER this month, as XML (what
 *             Coretax imports) or as the official converter's DATA sheet (to check).
 * December and a leaver's last month go on the yearly BPA1, interns on the BP21: neither is in
 * the BPMP.
 */
class PayrollExports
{
    use WritesXlsx;

    public function __construct(private SpreadsheetReader $reader) {}

    /** @return Collection<int, Payslip> */
    private function payslips(PayrollRun $run): Collection
    {
        return $run->payslips()->with('lines')->orderBy('name')->orderBy('id')->get();
    }

    private function monthLabel(PayrollRun $run): string
    {
        return $run->month->format('F Y').($run->isDraft() ? ' (DRAFT: not final)' : '');
    }

    // ---- Summary -------------------------------------------------------------------------

    public function summary(PayrollRun $run): string
    {
        $columns = [
            'basic' => 'Basic', 'fixed_allowance' => 'Fixed allowance', 'overtime' => 'Overtime', 'thr' => 'THR', 'bonus' => 'Bonus',
            'other_income' => 'Other income', 'leave_payout' => 'Leave payout', 'pph21_refund' => 'PPh 21 refund',
        ];
        $cuts = ['absence' => 'Absent days', 'unpaid_leave' => 'Unpaid leave', 'sick_pay' => 'Long sickness', 'maternity_pay' => 'Maternity 75%'];
        $payslips = $this->payslips($run);

        return $this->writeXlsx(function (XlsxWriter $writer) use ($run, $columns, $cuts, $payslips) {
            $writer->addRow(Row::fromValuesWithStyle(['Payroll '.$this->monthLabel($run)], new Style(fontBold: true)));
            $writer->addRow($this->headerRow(array_merge(['Employee number', 'Name', 'Department', 'Position', 'Status', 'PTKP', 'Tax'],
                array_values($columns), ['Earnings'], array_values($cuts),
                ['Employee BPJS', 'PPh 21', 'Final tax', 'Other deductions', 'Net pay', 'Company BPJS', 'Gross for tax', 'Notes'])));

            $totals = [];
            $departments = [];
            foreach ($payslips as $p) {
                $values = [];
                foreach ($columns as $code => $label) {
                    $values[$code] = $p->line($code);
                }
                $values['earnings'] = $p->earnings;
                foreach ($cuts as $code => $label) {
                    $values[$code] = $p->line($code, 'deduction');
                }
                $values += ['employee_bpjs' => $p->employee_bpjs, 'pph21' => max(0, $p->pph21), 'final_tax' => $p->final_tax,
                    'other_deductions' => $p->other_deductions, 'net_pay' => $p->net_pay, 'employer_bpjs' => $p->employer_bpjs, 'tax_gross' => $p->tax_gross];
                foreach ($values as $k => $v) {
                    $totals[$k] = ($totals[$k] ?? 0) + $v;
                }
                $dept = $p->department ?? 'No department';
                $departments[$dept] ??= ['people' => 0, 'earnings' => 0, 'employee_bpjs' => 0, 'pph21' => 0, 'net_pay' => 0, 'employer_bpjs' => 0];
                $departments[$dept]['people']++;
                foreach (['earnings', 'employee_bpjs', 'pph21', 'net_pay', 'employer_bpjs'] as $k) {
                    $departments[$dept][$k] += $values[$k];
                }

                $writer->addRow(new Row(array_merge(
                    [$this->safeText($p->employee_number), $this->safeText($p->name), $this->safeText($p->department), $this->safeText($p->position),
                        $this->safeText(Employee::STATUSES[$p->employment_status] ?? $p->employment_status), $this->safeText($p->ptkp_status),
                        $this->safeText(match ($p->tax_method) {
                            'ter' => 'TER '.($p->ter_rate_bp / 100).'%', 'annual' => 'Yearly', default => 'Intern'
                        })],
                    array_map(fn ($v) => Cell::fromValue($v), array_values($values)),
                    [$this->safeText(implode(' ', $p->warnings()))],
                )));
            }
            $writer->addRow(Row::fromValuesWithStyle(array_merge(['Total ('.$payslips->count().')', '', '', '', '', '', ''], array_values($totals)), new Style(fontBold: true)));

            $writer->addRow(new Row([]));
            $writer->addRow($this->headerRow(['Department', 'People', 'Earnings', 'Employee BPJS', 'PPh 21', 'Net pay', 'Company BPJS', 'Cost (earnings + company BPJS)']));
            ksort($departments);
            foreach ($departments as $name => $d) {
                $writer->addRow(new Row([$this->safeText($name), Cell::fromValue($d['people']), Cell::fromValue($d['earnings']), Cell::fromValue($d['employee_bpjs']),
                    Cell::fromValue($d['pph21']), Cell::fromValue($d['net_pay']), Cell::fromValue($d['employer_bpjs']), Cell::fromValue($d['earnings'] + $d['employer_bpjs'])]));
            }
            $writer->addRow(new Row([]));
            $writer->addRow(Row::fromValues(['PPh 21 refunds are under "PPh 21 refund" and not in the PPh 21 column. Final tax = PP 68/2009 on a leave payout.']));
        }, [1 => 14.0, 2 => 28.0, 3 => 22.0, 4 => 20.0]);
    }

    // ---- Bank transfer -------------------------------------------------------------------

    /**
     * The transfer list as CSV. Full account numbers: this file is for the bank, so it is for HR
     * only, like the rest of payroll. Returns the path and who was left out (no account, or
     * nothing to pay).
     *
     * @return array{path: string, skipped: list<string>}
     */
    public function bank(PayrollRun $run): array
    {
        $path = $this->reader->tempPath('csv');
        $out = fopen($path, 'w');
        if ($out === false) {
            throw new RuntimeException('Could not write the transfer file.');
        }
        // A plain cell that Excel won't run as a formula (CSV injection).
        $cell = fn (?string $v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v;
        $note = 'Gaji '.$run->month->format('M Y');
        $payslips = $this->payslips($run);
        fputcsv($out, ['No', 'Bank', 'Account number', 'Account name', 'Amount', 'Employee number', 'Employee name', 'Note'], escape: '');
        $n = 0;
        foreach ($payslips as $p) {
            if ($this->bankProblem($p) === null) {
                fputcsv($out, [++$n, $cell($p->bank_name), $cell($p->bank_account_number), $cell($p->bank_account_name ?: $p->name),
                    $p->net_pay, $cell($p->employee_number), $cell($p->name), $note], escape: '');
            }
        }
        fclose($out);

        return ['path' => $path, 'skipped' => $this->bankSkipped($run, $payslips)];
    }

    /**
     * Who the transfer list leaves out, and why.
     *
     * @param  Collection<int, Payslip>|null  $payslips
     * @return list<string>
     */
    public function bankSkipped(PayrollRun $run, ?Collection $payslips = null): array
    {
        $out = [];
        foreach ($payslips ?? $run->payslips()->orderBy('name')->get() as $p) {
            $problem = $this->bankProblem($p);
            if ($problem !== null) {
                $out[] = "{$p->employee_number} {$p->name} ({$problem})";
            }
        }

        return $out;
    }

    private function bankProblem(Payslip $p): ?string
    {
        return match (true) {
            $p->net_pay <= 0 => 'nothing to pay',
            ! $p->bank_name || ! $p->bank_account_number => 'no bank account',
            default => null,
        };
    }

    // ---- BPJS ----------------------------------------------------------------------------

    public function bpjs(PayrollRun $run): string
    {
        $payslips = $this->payslips($run)->whereNull('settlement_for')->values();   // a final settlement has no BPJS
        $numbers = Employee::whereIn('id', $payslips->pluck('employee_id'))->get(['id', 'bpjs_ketenagakerjaan_no', 'bpjs_kesehatan_no'])->keyBy('id');
        $codes = [['employer', 'jht'], ['deduction', 'jht'], ['employer', 'jkk'], ['employer', 'jkm'], ['employer', 'jp'], ['deduction', 'jp'], ['employer', 'kes'], ['deduction', 'kes']];

        return $this->writeXlsx(function (XlsxWriter $writer) use ($run, $payslips, $numbers, $codes) {
            $writer->addRow(Row::fromValuesWithStyle(['BPJS contributions '.$this->monthLabel($run)], new Style(fontBold: true)));
            $writer->addRow($this->headerRow(['Employee number', 'Name', 'KPJ (Ketenagakerjaan)', 'BPJS Kesehatan no.', 'Wage', 'JP wage', 'Kesehatan wage',
                'JHT company 3.7%', 'JHT employee 2%', 'JKK', 'JKM 0.3%', 'JP company 2%', 'JP employee 1%', 'Kesehatan company 4%', 'Kesehatan employee 1%',
                'Ketenagakerjaan total', 'Kesehatan total']));
            $totals = array_fill(0, count($codes) + 2, 0);
            foreach ($payslips as $p) {
                $bases = $p->notes['bpjs'] ?? [];
                $values = array_map(fn (array $c) => $p->line($c[1], $c[0]), $codes);
                $values[] = array_sum(array_slice($values, 0, 6));   // JHT, JKK, JKM, JP
                $values[] = $values[6] + $values[7];                  // Kesehatan
                foreach ($values as $i => $v) {
                    $totals[$i] += $v;
                }
                $employee = $numbers->get($p->employee_id);
                $writer->addRow(new Row(array_merge([
                    $this->safeText($p->employee_number), $this->safeText($p->name),
                    $this->safeText($employee?->bpjs_ketenagakerjaan_no), $this->safeText($employee?->bpjs_kesehatan_no),
                    Cell::fromValue($bases['wage'] ?? null), Cell::fromValue($bases['jp_base'] ?: null), Cell::fromValue($bases['kes_base'] ?: null),
                ], array_map(fn ($v) => Cell::fromValue($v), $values))));
            }
            $writer->addRow(Row::fromValuesWithStyle(array_merge(['Total ('.$payslips->count().')', '', '', '', '', '', ''], $totals), new Style(fontBold: true)));
            $writer->addRow(new Row([]));
            $writer->addRow(Row::fromValues(['Wage = basic + fixed allowance, the whole month (not pro-rated). JP wage capped by BPJS each March; Kesehatan wage between the minimum wage and Rp 12.000.000. Interns: JKK and JKM only.']));
            $writer->addRow(Row::fromValues(['Pay BPJS Ketenagakerjaan by the 15th and BPJS Kesehatan by the 10th of the following month.']));
        }, [1 => 14.0, 2 => 28.0, 3 => 20.0, 4 => 20.0]);
    }

    // ---- Coretax BPMP --------------------------------------------------------------------

    /**
     * The rows of the BPMP: permanent and contract employees taxed by TER this month, with a
     * valid NIK. Everyone else is listed as left out, with the reason.
     *
     * @return array{rows: list<array<string, string|int|float>>, skipped: list<string>, npwp: string, id_tku: string, date: string}
     */
    public function bpmpRows(PayrollRun $run): array
    {
        $npwp = preg_replace('/\D/', '', (string) config('hris.company_npwp')) ?? '';
        if (strlen($npwp) !== 16) {
            throw new RuntimeException('Set the company NPWP (16 digits) as HRIS_COMPANY_NPWP first.');
        }
        $idTku = preg_replace('/\D/', '', (string) config('hris.company_id_tku')) ?: $npwp.'000000';
        $date = ($run->pay_date ?? $run->month->endOfMonth())->toDateString();
        $niks = Employee::whereIn('id', $run->payslips()->select('employee_id'))->get(['id', 'nik'])->pluck('nik', 'id');

        $rows = [];
        $skipped = [];
        foreach ($this->payslips($run) as $p) {
            $reason = match (true) {
                $p->tax_method === 'intern' => 'intern: goes on a BP21 (21-100-16)',
                $p->settlement_for !== null => 'left in '.$p->settlement_for->format('F Y').': cancel that month\'s BPMP and issue the BPA1',
                $p->tax_method === 'annual' => 'last tax period: goes on the BPA1',
                ! preg_match('/^\d{16}$/', (string) ($niks[$p->employee_id] ?? '')) => 'no valid NIK on file',
                default => null,
            };
            if ($reason) {
                $skipped[] = "{$p->employee_number} {$p->name} ({$reason})";

                continue;
            }
            $rows[] = ['TaxPeriodMonth' => $run->month->month, 'TaxPeriodYear' => $run->month->year, 'CounterpartOpt' => 'Resident',
                'CounterpartTin' => (string) $niks[$p->employee_id], 'StatusTaxExemption' => $p->ptkp_status, 'Position' => mb_substr($p->position, 0, 100),
                'TaxCertificate' => 'N/A', 'TaxObjectCode' => '21-100-01', 'Gross' => $p->tax_gross, 'Rate' => ($p->ter_rate_bp ?? 0) / 100,
                'IDPlaceOfBusinessActivity' => $idTku, 'WithholdingDate' => $date];
        }

        return ['rows' => $rows, 'skipped' => $skipped, 'npwp' => $npwp, 'id_tku' => $idTku, 'date' => $date];
    }

    /** The BPMP as the XML Coretax imports (root MmPayrollBulk, as DJP's sample file). */
    public function bpmpXml(PayrollRun $run): string
    {
        $data = $this->bpmpRows($run);
        $x = new XMLWriter;
        $x->openMemory();
        $x->setIndent(true);
        $x->setIndentString("\t");
        $x->startDocument('1.0', 'UTF-8', 'yes');
        $x->startElement('MmPayrollBulk');
        $x->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $x->writeElement('TIN', $data['npwp']);
        $x->startElement('ListOfMmPayroll');
        foreach ($data['rows'] as $row) {
            $x->startElement('MmPayroll');
            foreach (['TaxPeriodMonth', 'TaxPeriodYear', 'CounterpartOpt'] as $k) {
                $x->writeElement($k, (string) $row[$k]);
            }
            $x->startElement('CounterpartPassport');
            $x->writeAttribute('xsi:nil', 'true');
            $x->endElement();
            foreach (['CounterpartTin', 'StatusTaxExemption', 'Position', 'TaxCertificate', 'TaxObjectCode', 'Gross', 'Rate', 'IDPlaceOfBusinessActivity', 'WithholdingDate'] as $k) {
                $x->writeElement($k, (string) $row[$k]);
            }
            $x->endElement();
        }
        $x->endElement();
        $x->endElement();
        $x->endDocument();

        $path = $this->reader->tempPath('xml');
        file_put_contents($path, $x->outputMemory());

        return $path;
    }

    /** The BPMP in the layout of the DATA sheet of DJP's "BPMP Excel to XML" converter, plus who is left out. */
    public function bpmpXlsx(PayrollRun $run): string
    {
        $data = $this->bpmpRows($run);

        return $this->writeXlsx(function (XlsxWriter $writer) use ($data) {
            $writer->addRow(new Row([$this->safeText('NPWP Pemotong'), $this->safeText($data['npwp'])]));
            $writer->addRow($this->headerRow(['Masa Pajak', 'Tahun Pajak', 'Status Pegawai', 'NPWP/NIK/TIN', 'Nomor Passport', 'Status', 'Posisi',
                'Sertifikat/Fasilitas', 'Kode Objek Pajak', 'Penghasilan Kotor', 'Tarif', 'ID TKU', 'Tgl Pemotongan']));
            foreach ($data['rows'] as $r) {
                $writer->addRow(new Row([Cell::fromValue($r['TaxPeriodMonth']), Cell::fromValue($r['TaxPeriodYear']), $this->safeText((string) $r['CounterpartOpt']),
                    $this->safeText((string) $r['CounterpartTin']), $this->safeText(''), $this->safeText((string) $r['StatusTaxExemption']),
                    $this->safeText((string) $r['Position']), $this->safeText((string) $r['TaxCertificate']), $this->safeText((string) $r['TaxObjectCode']),
                    Cell::fromValue($r['Gross']), Cell::fromValue($r['Rate']), $this->safeText((string) $r['IDPlaceOfBusinessActivity']),
                    $this->safeText((string) $r['WithholdingDate'])]));
            }
            $writer->addRow(new Row([]));
            $writer->addRow(Row::fromValuesWithStyle(['Not in this file'], new Style(fontBold: true)));
            foreach ($data['skipped'] ?: ['Nobody'] as $line) {
                $writer->addRow(new Row([$this->safeText($line)]));
            }
        }, [1 => 14.0, 2 => 12.0, 3 => 14.0, 4 => 20.0, 7 => 22.0, 12 => 26.0, 13 => 14.0]);
    }
}
