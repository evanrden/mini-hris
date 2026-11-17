<?php

namespace App\Models;

use App\Models\Concerns\HasPlainDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One line in an employee's leave balance (a ledger, never edited):
 *  - grant:   days given, e.g. 12 on a work anniversary (expires_on set)
 *  - adjust:  a correction by HR, + (its own grant) or - (taken from a grant)
 *  - use:     days taken by an approved request (negative, from a grant)
 *  - forfeit: days lost, e.g. annual leave in the year long rest is taken (Pasal 118(4))
 *  - refund:  a cancelled request gives its days back to the same grant
 *
 * @property int $id
 * @property int $employee_id
 * @property int $leave_type_id
 * @property int|null $grant_id
 * @property int|null $leave_request_id
 * @property string $kind
 * @property string|null $grant_key employee:type:date, unique, set on automatic grants only
 * @property float $days
 * @property CarbonImmutable $date
 * @property CarbonImmutable|null $expires_on
 * @property string|null $note
 * @property int|null $user_id
 */
#[Fillable(['employee_id', 'leave_type_id', 'grant_id', 'leave_request_id', 'kind', 'grant_key', 'days', 'date', 'expires_on', 'note', 'user_id'])]
class LeaveBalanceEntry extends Model
{
    use HasPlainDates;

    public const GRANT = 'grant';

    public const ADJUST = 'adjust';

    public const USE = 'use';

    public const FORFEIT = 'forfeit';

    public const REFUND = 'refund';

    protected function casts(): array
    {
        return ['days' => 'float'];
    }

    /** @return Attribute<CarbonImmutable|null, mixed> */
    protected function date(): Attribute
    {
        return $this->plainDateAttribute();
    }

    /** @return Attribute<CarbonImmutable|null, mixed> */
    protected function expiresOn(): Attribute
    {
        return $this->plainDateAttribute();
    }

    /** @return BelongsTo<LeaveType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    /** @return HasMany<LeaveBalanceEntry, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(self::class, 'grant_id');
    }
}
