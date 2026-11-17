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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * One leave request. The number of days is worked out when it is filed (working days skip
 * weekends and holidays) and stored, so payroll later reads exactly what was approved.
 *
 * @property int $id
 * @property int $employee_id
 * @property int $leave_type_id
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable $end_date
 * @property bool $half_day
 * @property float $days
 * @property string|null $reason
 * @property string|null $attachment_path
 * @property string|null $attachment_name
 * @property string $status
 * @property int|null $requested_by
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_note
 * @property int|null $cancelled_by
 * @property CarbonImmutable|null $cancelled_at
 * @property-read Employee $employee
 * @property-read LeaveType $type
 */
#[Fillable(['employee_id', 'leave_type_id', 'start_date', 'end_date', 'half_day', 'days', 'reason',
    'attachment_path', 'attachment_name', 'status', 'requested_by', 'decided_by', 'decided_at', 'decision_note',
    'cancelled_by', 'cancelled_at'])]
class LeaveRequest extends Model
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
            'half_day' => 'boolean',
            'days' => 'float',
            'decided_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        // A doctor's letter is health data (UU PDP): it must not outlive its request.
        static::deleted(function (LeaveRequest $request) {
            if ($request->attachment_path) {
                Storage::disk('local')->delete($request->attachment_path);
            }
        });
    }

    /** @return Attribute<CarbonImmutable|null, mixed> */
    protected function startDate(): Attribute
    {
        return $this->plainDateAttribute();
    }

    /** @return Attribute<CarbonImmutable|null, mixed> */
    protected function endDate(): Attribute
    {
        return $this->plainDateAttribute();
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<LeaveType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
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

    /** @return HasMany<LeaveBalanceEntry, $this> */
    public function balanceEntries(): HasMany
    {
        return $this->hasMany(LeaveBalanceEntry::class);
    }

    /**
     * Pending and approved requests block the same days for another request.
     *
     * @param  Builder<LeaveRequest>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereIn('status', [self::PENDING, self::APPROVED]);
    }

    /**
     * Requests that touch the period from $from to $to (inclusive, Y-m-d).
     *
     * @param  Builder<LeaveRequest>  $query
     */
    #[Scope]
    protected function overlapping(Builder $query, string $from, string $to): void
    {
        $query->where('start_date', '<=', $to)->where('end_date', '>=', $from);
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

    /** A type that needs a doctor's letter, and none is attached yet: those days are unpaid. */
    public function missingLetter(): bool
    {
        return $this->type->requires_attachment && $this->attachment_path === null;
    }
}
