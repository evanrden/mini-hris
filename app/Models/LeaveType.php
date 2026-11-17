<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of leave with its legal numbers (LeaveTypeSeeder). The law references are kept with
 * each type so HR can see where a number comes from.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $recap_code
 * @property int $paid_percent
 * @property bool $uses_balance
 * @property string $unit
 * @property int|null $max_days
 * @property bool $requires_attachment
 * @property string|null $gender
 * @property bool $half_day
 * @property string|null $law
 * @property bool $active
 */
#[Fillable(['code', 'name', 'recap_code', 'paid_percent', 'uses_balance', 'unit', 'max_days', 'requires_attachment', 'gender', 'half_day', 'law', 'active', 'sort'])]
class LeaveType extends Model
{
    public const ANNUAL = 'annual';

    public const LONG_REST = 'long_rest';

    public const SICK = 'sick';

    public const MATERNITY = 'maternity';

    /** Recap codes and what they mean (also the legend in the recap and its Excel export). */
    public const RECAP_CODES = [
        'C' => 'leave (cuti)',
        'S' => 'sick (sakit)',
        'I' => 'permission (izin)',
    ];

    protected function casts(): array
    {
        return [
            'paid_percent' => 'integer',
            'uses_balance' => 'boolean',
            'max_days' => 'integer',
            'requires_attachment' => 'boolean',
            'half_day' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public static function byCode(string $code): self
    {
        return self::where('code', $code)->firstOrFail();
    }

    public function countsCalendarDays(): bool
    {
        return $this->unit === 'calendar';
    }

    /** Sick, menstrual, maternity and miscarriage leave are health data (UU PDP Pasal 4(2)a). */
    public function isHealthRelated(): bool
    {
        return in_array($this->code, ['sick', 'menstrual', 'maternity', 'miscarriage'], true);
    }

    public function isFor(?string $gender): bool
    {
        return $this->gender === null || $this->gender === $gender;
    }
}
