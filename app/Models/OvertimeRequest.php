<?php

namespace App\Models;

use App\Models\Concerns\HasPlainDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One overtime request (order) for one person on one day. The planned window and break are
 * stored; the paid time comes from the attendance (OvertimeCalculator).
 *
 * @property int $id
 * @property int $employee_id
 * @property CarbonImmutable $date
 * @property string $start_time HH:MM
 * @property string $end_time HH:MM
 * @property int $break_minutes
 * @property int $planned_minutes
 * @property string $reason
 * @property string $status
 * @property int|null $ordered_by
 * @property CarbonImmutable|null $consent_at
 * @property int|null $consent_by
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_note
 * @property int|null $payroll_run_id the run that paid it (set when that run is locked)
 * @property int|null $cancelled_by
 * @property CarbonImmutable|null $cancelled_at
 * @property-read Employee $employee
 * @property-read PayrollRun|null $payrollRun
 */
#[Fillable(['employee_id', 'date', 'start_time', 'end_time', 'break_minutes', 'planned_minutes', 'reason', 'status',
    'ordered_by', 'consent_at', 'consent_by', 'decided_by', 'decided_at', 'decision_note', 'cancelled_by', 'cancelled_at', 'payroll_run_id'])]
class OvertimeRequest extends Model
{
    use HasPlainDates;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [
        self::PENDING => 'Waiting for approval',
        self::APPROVED => 'Approved',
        self::REJECTED => 'Rejected',
        self::CANCELLED => 'Cancelled',
    ];

    protected function casts(): array
    {
        return [
            'break_minutes' => 'integer',
            'planned_minutes' => 'integer',
            'consent_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /** @return Attribute<CarbonImmutable|null, mixed> */
    protected function date(): Attribute
    {
        return $this->plainDateAttribute();
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<PayrollRun, $this> the run that paid it */
    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    /** @return BelongsTo<User, $this> */
    public function orderer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * Waiting and approved requests: they hold the day and count toward the caps.
     *
     * @param  Builder<OvertimeRequest>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereIn('status', [self::PENDING, self::APPROVED]);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::APPROVED;
    }
}
