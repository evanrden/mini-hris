<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Date;

/**
 * One raw scan from a fingerprint machine.
 *
 * @property int $id
 * @property int $employee_id
 * @property int|null $attendance_id
 * @property CarbonImmutable $work_date
 * @property CarbonImmutable $punched_at
 * @property int|null $state
 * @property string $source
 * @property bool $is_used
 */
#[Fillable(['employee_id', 'attendance_id', 'work_date', 'punched_at', 'state', 'source', 'is_used'])]
class AttendancePunch extends Model
{
    /** ZKTeco in/out state codes. Machines often get these wrong, so they are only shown, not used. */
    public const STATES = [0 => 'Check in', 1 => 'Check out', 2 => 'Break out', 3 => 'Break in', 4 => 'Overtime in', 5 => 'Overtime out'];

    protected function casts(): array
    {
        return [
            'punched_at' => 'datetime',
            'state' => 'integer',
            'is_used' => 'boolean',
        ];
    }

    /**
     * Stored as plain Y-m-d, like attendances.date.
     *
     * @return Attribute<CarbonImmutable|null, mixed>
     */
    protected function workDate(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? Date::parse($value)->startOfDay() : null,
            set: fn ($value) => Date::parse($value)->toDateString(),
        );
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<Attendance, $this> */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }
}
