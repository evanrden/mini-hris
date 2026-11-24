<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One employee's payslip in a run, with a copy of the employee's details at that time, so a
 * later change to the employee never changes a payslip already given.
 *
 * @property int $id
 * @property int $payroll_run_id
 * @property int $employee_id
 * @property string $employee_number
 * @property string $name
 * @property string|null $department
 * @property string $position
 * @property string $employment_status
 * @property string $ptkp_status the status the tax used (after the PMK 168 Pasal 9 rule for women)
 * @property string $tax_method ter, annual or intern
 * @property CarbonImmutable|null $settlement_for a final settlement: the month whose exit it settles
 * @property int|null $ter_rate_bp
 * @property string|null $bank_name
 * @property string|null $bank_account_number
 * @property string|null $bank_account_name
 * @property int $earnings
 * @property int $tax_gross
 * @property int $employee_bpjs
 * @property int $employer_bpjs
 * @property int $pph21
 * @property int $final_tax
 * @property int $other_deductions
 * @property int $net_pay
 * @property array<string, mixed>|null $notes
 * @property-read PayrollRun $run
 * @property-read Employee $employee
 * @property-read Collection<int, PayslipLine> $lines
 */
#[Fillable(['payroll_run_id', 'employee_id', 'employee_number', 'name', 'department', 'position', 'employment_status',
    'ptkp_status', 'tax_method', 'settlement_for', 'ter_rate_bp', 'bank_name', 'bank_account_number', 'bank_account_name', 'earnings',
    'tax_gross', 'employee_bpjs', 'employer_bpjs', 'pph21', 'final_tax', 'other_deductions', 'net_pay', 'notes'])]
class Payslip extends Model
{
    public const METHODS = ['ter' => 'TER (monthly rate)', 'annual' => 'Last tax period (yearly calculation)', 'intern' => 'Intern (Pasal 17 rate)'];

    /** Bank numbers are personal data (UU PDP 27/2022): encrypted, never in arrays or JSON. */
    protected $hidden = ['bank_account_number'];

    protected function casts(): array
    {
        return [
            'bank_account_number' => 'encrypted',
            'notes' => 'array',
            'settlement_for' => 'immutable_date',
            'ter_rate_bp' => 'integer',
            'earnings' => 'integer',
            'tax_gross' => 'integer',
            'employee_bpjs' => 'integer',
            'employer_bpjs' => 'integer',
            'pph21' => 'integer',
            'final_tax' => 'integer',
            'other_deductions' => 'integer',
            'net_pay' => 'integer',
        ];
    }

    /** @return BelongsTo<PayrollRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return HasMany<PayslipLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PayslipLine::class)->orderBy('position');
    }

    /** "•••• 7890": enough for HR to check, without the full number on screen or paper. */
    public function maskedAccount(): ?string
    {
        $number = (string) $this->bank_account_number;

        return $number === '' ? null : '•••• '.substr($number, -4);
    }

    /** @return list<string> */
    public function warnings(): array
    {
        return array_values($this->notes['warnings'] ?? []);
    }

    /** The line amount for a code (0 when the payslip has no such line). */
    public function line(string $code, string $kind = 'earning'): int
    {
        return (int) $this->lines->where('code', $code)->where('kind', $kind)->sum('amount');
    }
}
