<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $employee_number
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
 * @property bool $is_active
 */
#[Fillable([
    'employee_number', 'name', 'email', 'phone', 'department_id', 'position',
    'employment_status', 'join_date', 'end_date', 'base_salary', 'ptkp_status', 'is_active',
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
            'join_date' => 'date',
            'end_date' => 'date',
            'base_salary' => 'integer',
            'is_active' => 'boolean',
        ];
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

    /**
     * Search by name, employee number, email or position.
     * % and _ are escaped so they are matched literally instead of acting as wildcards.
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

        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $q) use ($like) {
            foreach (['name', 'employee_number', 'email', 'position'] as $column) {
                $q->orWhereRaw("{$column} like ? escape '\\'", [$like]);
            }
        });
    }

    /**
     * Employees who are on the payroll on a given day: active, already joined,
     * and not past their last working day. Used for the absent count and clock-in checks.
     *
     * @param  Builder<Employee>  $query
     */
    #[Scope]
    protected function employedOn(Builder $query, CarbonInterface|string $day): void
    {
        $date = $day instanceof CarbonInterface ? $day->toDateString() : $day;

        $query->where('is_active', true)
            ->whereDate('join_date', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $date));
    }

    /** Whether this employee could have worked on the given day. */
    public function isEmployedOn(CarbonInterface $day): bool
    {
        return $this->is_active
            && $this->join_date->lte($day)
            && (! $this->end_date || $this->end_date->gte($day));
    }

    /** Next free number in the EMP-0001 format (numeric max, so EMP-10000 follows EMP-9999). */
    public static function nextNumber(): string
    {
        $max = (int) static::query()
            ->where('employee_number', 'like', 'EMP-%')
            ->max(DB::raw('CAST(substr(employee_number, 5) AS INTEGER)'));

        return sprintf('EMP-%04d', $max + 1);
    }
}
