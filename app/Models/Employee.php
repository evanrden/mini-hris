<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Date;

/**
 * Employment is decided by dates only:
 *  - employed on day D  = join_date <= D and (no end_date, or end_date >= D)
 *  - current            = not past the last working day (includes new hires who start later)
 *  - former             = last working day has passed
 * There is no separate "active" switch that could disagree with the dates.
 *
 * @property int $id
 * @property string $employee_number
 * @property string|null $machine_pin
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property int $department_id
 * @property string $position
 * @property string $employment_status
 * @property CarbonImmutable $join_date
 * @property CarbonImmutable|null $end_date
 * @property int $base_salary
 * @property string $ptkp_status
 */
#[Fillable([
    'employee_number', 'machine_pin', 'name', 'email', 'phone', 'department_id', 'position',
    'employment_status', 'join_date', 'end_date', 'base_salary', 'ptkp_status',
])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory;

    public const STATUSES = ['permanent' => 'Permanent', 'contract' => 'Contract', 'intern' => 'Intern'];

    /** PTKP codes used by the Indonesian tax office (TK = single, K = married, number = dependants). */
    public const PTKP = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];

    protected function casts(): array
    {
        return [
            'base_salary' => 'integer',
        ];
    }

    /**
     * Join date and last working day are stored as plain Y-m-d (the `date` cast wrote
     * "Y-m-d 00:00:00" on SQLite), like attendances.date.
     *
     * @return Attribute<CarbonImmutable|null, mixed>
     */
    protected function joinDate(): Attribute
    {
        return $this->plainDate();
    }

    /** @return Attribute<CarbonImmutable|null, mixed> */
    protected function endDate(): Attribute
    {
        return $this->plainDate();
    }

    /** @return Attribute<CarbonImmutable|null, mixed> */
    private function plainDate(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? Date::parse($value)->startOfDay() : null,
            set: fn ($value) => $value === null || $value === '' ? null : Date::parse($value)->toDateString(),
        );
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return HasMany<Attendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /** @return HasMany<AttendancePunch, $this> */
    public function punches(): HasMany
    {
        return $this->hasMany(AttendancePunch::class);
    }

    /**
     * Machine PINs are numbers; exports sometimes pad them ("00012"), machines don't ("12").
     * Both become "12", so they always match.
     */
    public static function normalisePin(mixed $pin): string
    {
        $pin = trim((string) $pin);

        return preg_match('/^\d+$/', $pin) ? (ltrim($pin, '0') ?: '0') : $pin;
    }

    /**
     * Search by name, employee number, machine PIN, email or position, case-insensitive.
     * Written in plain standard SQL so it works on SQLite, MySQL and PostgreSQL:
     * "!" is the escape character, so % and _ typed by the user are matched literally.
     *
     * @param  Builder<Employee>  $query
     */
    #[Scope]
    protected function search(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }

        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';

        $query->where(function (Builder $q) use ($like) {
            foreach (['name', 'employee_number', 'machine_pin', 'email', 'position'] as $column) {
                $q->orWhereRaw("lower({$column}) like ? escape '!'", [$like]);
            }
        });
    }

    /**
     * Employees who were on the payroll on a given day (joined, not yet past their last day).
     * Works for any date, so history stays correct after someone leaves.
     *
     * @param  Builder<Employee>  $query
     */
    #[Scope]
    protected function employedOn(Builder $query, CarbonInterface|string $day): void
    {
        $date = $day instanceof CarbonInterface ? $day->toDateString() : $day;

        $query->whereDate('join_date', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $date));
    }

    /**
     * Current employees: not past their last working day. Includes new hires whose first day
     * is still ahead, so HR can prepare them.
     *
     * @param  Builder<Employee>  $query
     */
    #[Scope]
    protected function current(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()->toDateString()));
    }

    /** @param  Builder<Employee>  $query */
    #[Scope]
    protected function former(Builder $query): void
    {
        $query->whereNotNull('end_date')->whereDate('end_date', '<', today()->toDateString());
    }

    /** Whether this employee was on the payroll on the given day. */
    public function isEmployedOn(CarbonInterface $day): bool
    {
        return $this->join_date->lte($day)
            && (! $this->end_date || $this->end_date->gte($day->startOfDay()));
    }

    /** Not past the last working day (a new hire who starts next week counts as current). */
    public function isCurrent(): bool
    {
        return ! $this->end_date || $this->end_date->gte(today());
    }

    /** Hired, but the first day hasn't come yet. */
    public function startsLater(): bool
    {
        return $this->join_date->gt(today());
    }

    /**
     * Next free number in the EMP-0001 format. Done in PHP rather than with a SQL CAST,
     * because CAST(... AS INTEGER) is not valid on MySQL and fails on PostgreSQL for "EMP-12A".
     */
    public static function nextNumber(): string
    {
        $max = static::query()
            ->where('employee_number', 'like', 'EMP-%')
            ->pluck('employee_number')
            ->map(fn (string $n) => preg_match('/^EMP-(\d+)$/', $n, $m) ? (int) $m[1] : 0)
            ->max() ?? 0;

        return sprintf('EMP-%04d', $max + 1);
    }
}
