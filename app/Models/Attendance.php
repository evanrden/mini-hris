<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Date;

/**
 * @property int $id
 * @property int $employee_id
 * @property CarbonImmutable $date
 * @property CarbonImmutable $clock_in
 * @property CarbonImmutable|null $clock_out
 */
#[Fillable(['employee_id', 'date', 'clock_in', 'clock_out'])]
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'clock_in' => 'datetime',
            'clock_out' => 'datetime',
        ];
    }

    /**
     * Always store the work date as plain Y-m-d, so the unique (employee_id, date) rule
     * and `where('date', ...)` lookups (which can use the index) always match.
     *
     * @return Attribute<CarbonImmutable|null, mixed>
     */
    protected function date(): Attribute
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

    /**
     * Raw fingerprint scans this day was worked out from (empty for web clock-ins and
     * day-per-row imports).
     *
     * @return HasMany<AttendancePunch, $this>
     */
    public function punches(): HasMany
    {
        return $this->hasMany(AttendancePunch::class)->orderBy('punched_at');
    }

    /** Office start time on this attendance's day, e.g. 2026-11-10 08:00. */
    public function workStart(): CarbonInterface
    {
        return $this->date->setTimeFromTimeString(config('hris.work_start'));
    }

    /**
     * Late = clocked in after start time + tolerance. Compared per minute, so 08:00:30
     * still counts as 08:00 (fingerprint machines and payroll work in whole minutes).
     */
    public function isLate(): bool
    {
        $deadline = $this->workStart()->addMinutes((int) config('hris.late_tolerance_minutes'));

        return $this->clock_in->startOfMinute()->greaterThan($deadline);
    }

    /** Minutes late counted from the start time (not from the tolerance), 0 when on time. */
    public function minutesLate(): int
    {
        return $this->isLate()
            ? (int) $this->workStart()->diffInMinutes($this->clock_in->startOfMinute())
            : 0;
    }

    /** Hours worked, rounded to 1 decimal. Null if the employee hasn't clocked out yet. */
    public function hoursWorked(): ?float
    {
        if (! $this->clock_out) {
            return null;
        }

        return round($this->clock_in->diffInMinutes($this->clock_out) / 60, 1);
    }
}
