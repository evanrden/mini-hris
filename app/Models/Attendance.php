<?php

namespace App\Models;

use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $employee_id
 * @property Carbon $date
 * @property Carbon $clock_in
 * @property Carbon|null $clock_out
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
     * and date lookups match no matter how the date was passed in.
     */
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? Carbon::parse($value) : null,
            set: fn ($value) => Carbon::parse($value)->toDateString(),
        );
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Late = clocked in after the office start time on that day (08:00 by default). */
    public function isLate(): bool
    {
        $start = $this->date->copy()->setTimeFromTimeString(config('hris.work_start'));

        return $this->clock_in->greaterThan($start);
    }

    /** Minutes late, 0 when on time. */
    public function minutesLate(): int
    {
        $start = $this->date->copy()->setTimeFromTimeString(config('hris.work_start'));

        return $this->isLate() ? (int) $start->diffInMinutes($this->clock_in) : 0;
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
