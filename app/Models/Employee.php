<?php

namespace App\Models;

use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $employee_number
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property int $department_id
 * @property string $position
 * @property string $employment_status
 * @property Carbon $join_date
 * @property int $base_salary
 * @property string $ptkp_status
 * @property bool $is_active
 */
#[Fillable([
    'employee_number', 'name', 'email', 'phone', 'department_id', 'position',
    'employment_status', 'join_date', 'base_salary', 'ptkp_status', 'is_active',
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

    /** Search by name, employee number, email or position. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('name', 'like', "%{$term}%")
                ->orWhere('employee_number', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")
                ->orWhere('position', 'like', "%{$term}%");
        });
    }

    /** Next free number in the EMP-0001 format. */
    public static function nextNumber(): string
    {
        $last = static::query()->orderByDesc('employee_number')->value('employee_number');
        $n = $last ? ((int) substr($last, 4)) + 1 : 1;

        return sprintf('EMP-%04d', $n);
    }
}
