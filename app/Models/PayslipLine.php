<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of a payslip. kind: earning (paid to the employee), deduction (taken off), employer
 * (paid by the company on top, shown for information). Amounts are never negative; the kind
 * says which way they go.
 *
 * @property int $id
 * @property int $payslip_id
 * @property string $kind
 * @property string $code
 * @property string $label
 * @property int $amount
 * @property string|null $basis
 * @property bool $taxable
 * @property string|null $a1_bucket
 * @property int $position
 */
#[Fillable(['payslip_id', 'kind', 'code', 'label', 'amount', 'basis', 'taxable', 'a1_bucket', 'position'])]
class PayslipLine extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['amount' => 'integer', 'taxable' => 'boolean', 'position' => 'integer'];
    }
}
