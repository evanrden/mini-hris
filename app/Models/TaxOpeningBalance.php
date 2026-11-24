<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a person earned and paid in tax at this company in the months of a year before
 * Mini HRIS ran their payroll (Gadjian's "PPh 21 awal", CATAPA's tax migration). December and a
 * leaver's last month add it to the payslips here (docs/research/17 §4).
 *
 * @property int $id
 * @property int $employee_id
 * @property int $year
 * @property int $from_month 1-12
 * @property int $to_month 1-12
 * @property int $tax_gross pay + employer JKK, JKM and Kesehatan
 * @property int $pension the employee's JHT + JP
 * @property int $pph21 PPh 21 withheld
 * @property string|null $note
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Employee $employee
 */
#[Fillable(['employee_id', 'year', 'from_month', 'to_month', 'tax_gross', 'pension', 'pph21', 'note', 'created_by'])]
class TaxOpeningBalance extends Model
{
    protected function casts(): array
    {
        return ['year' => 'integer', 'from_month' => 'integer', 'to_month' => 'integer', 'tax_gross' => 'integer',
            'pension' => 'integer', 'pph21' => 'integer'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function months(): int
    {
        return $this->to_month - $this->from_month + 1;
    }

    /** "Jan-Sep 2026" */
    public function period(): string
    {
        $from = CarbonImmutable::create($this->year, $this->from_month, 1);
        $to = CarbonImmutable::create($this->year, $this->to_month, 1);

        return $from->format('M').($this->from_month === $this->to_month ? '' : '-'.$to->format('M')).' '.$this->year;
    }
}
