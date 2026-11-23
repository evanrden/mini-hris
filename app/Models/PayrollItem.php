<?php

namespace App\Models;

use App\Models\Concerns\HasPlainDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A one-off line HR adds for one person in one month: THR, a bonus, other income, a deduction of
 * a kind PP 36/2021 Pasal 63 allows, or "don't deduct the absent days this month".
 *
 * @property int $id
 * @property int $employee_id
 * @property CarbonImmutable $month the 1st of the month
 * @property string $type
 * @property string|null $deduction_kind
 * @property int $amount
 * @property string $note
 * @property int|null $created_by
 * @property-read Employee $employee
 */
#[Fillable(['employee_id', 'month', 'type', 'deduction_kind', 'amount', 'note', 'created_by'])]
class PayrollItem extends Model
{
    use HasPlainDates;

    public const TYPES = [
        'thr' => 'THR (religious holiday allowance)',
        'bonus' => 'Bonus',
        'other_income' => 'Other income',
        'deduction' => 'Deduction',
        'waive_absence' => "Don't deduct absent days",
    ];

    /** PP 36/2021 Pasal 63(1): the only things that may be taken off a wage. */
    public const DEDUCTION_KINDS = [
        'fine' => 'Fine (denda)',
        'damages' => 'Damages (ganti rugi)',
        'advance' => 'Wage advance (uang muka upah)',
        'rent' => 'Company housing or goods (sewa)',
        'debt' => 'Loan instalment (utang)',
        'overpaid' => 'Overpaid wages (kelebihan pembayaran)',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    /** @return Attribute<CarbonImmutable|null, mixed> */
    protected function month(): Attribute
    {
        return $this->plainDateAttribute();
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function label(): string
    {
        return $this->type === 'deduction'
            ? (self::DEDUCTION_KINDS[$this->deduction_kind] ?? 'Deduction')
            : (self::TYPES[$this->type] ?? $this->type);
    }
}
