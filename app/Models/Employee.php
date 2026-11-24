<?php

namespace App\Models;

use App\Support\IndonesianId;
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
use Illuminate\Support\Facades\Crypt;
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
 * @property int $fixed_allowance tunjangan tetap per month: in the overtime hourly wage (and the payslip)
 * @property string $ptkp_status
 * @property bool $husband_no_income a married woman showed the kecamatan letter (PMK 168/2023 Pasal 9(3))
 * @property bool $jp_deferred keeps paying JP after the pension age, at most 3 years (PP 45/2015 Pasal 15(4))
 * @property string|null $gender
 * @property CarbonImmutable|null $birth_date
 * @property string|null $nik
 * @property string|null $nik_hash
 * @property string|null $npwp
 * @property string|null $bpjs_kesehatan_no
 * @property string|null $bpjs_ketenagakerjaan_no
 * @property string|null $bank_name
 * @property string|null $bank_account_number
 * @property string|null $bank_account_name
 * @property CarbonImmutable|null $probation_end_date
 * @property CarbonImmutable|null $contract_end_date
 */
#[Fillable([
    'employee_number', 'machine_pin', 'name', 'email', 'phone', 'department_id', 'position',
    'employment_status', 'join_date', 'end_date', 'base_salary', 'fixed_allowance', 'ptkp_status', 'husband_no_income', 'jp_deferred',
    'gender', 'birth_date', 'nik', 'npwp', 'bpjs_kesehatan_no', 'bpjs_ketenagakerjaan_no',
    'bank_name', 'bank_account_number', 'bank_account_name', 'probation_end_date', 'contract_end_date',
])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory;

    /** Permanent = PKWTT, contract = PKWT (UU 27/2026). Interns work under a separate apprenticeship agreement. */
    public const STATUSES = ['permanent' => 'Permanent (PKWTT)', 'contract' => 'Contract (PKWT)', 'intern' => 'Intern'];

    public const GENDERS = ['M' => 'Male', 'F' => 'Female'];

    /** The banks most Indonesian payroll files use; anything else is "Other". */
    public const BANKS = [
        'BCA', 'Mandiri', 'BRI', 'BNI', 'BSI', 'CIMB Niaga', 'Permata', 'Danamon', 'BTN', 'OCBC',
        'Maybank', 'Panin', 'Bank Jago', 'SeaBank', 'Other',
    ];

    /**
     * ID and bank numbers are personal data (UU PDP 27/2022): encrypted in the database and never
     * included when a model is turned into an array or JSON.
     */
    protected $hidden = [
        'nik', 'nik_hash', 'npwp', 'bpjs_kesehatan_no', 'bpjs_ketenagakerjaan_no', 'bank_name', 'bank_account_number',
        'bank_account_name', 'birth_date', 'gender',
    ];

    /**
     * The NIK is encrypted, and its blind index (nik_hash) is written in the same step. This is
     * a mutator, not a model event, so seeders (WithoutModelEvents), factories and mass
     * assignment can't skip it. An empty NIK is stored as null.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function nik(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? null : Crypt::decryptString($value),
            set: fn (?string $value) => blank($value)
                ? ['nik' => null, 'nik_hash' => null]
                : ['nik' => Crypt::encryptString($value), 'nik_hash' => IndonesianId::nikHash($value)],
        );
    }

    /** PTKP codes used by the Indonesian tax office (TK = single, K = married, number = dependants). */
    public const PTKP = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];

    protected function casts(): array
    {
        return [
            'base_salary' => 'integer',
            'fixed_allowance' => 'integer',
            'husband_no_income' => 'boolean',
            'jp_deferred' => 'boolean',
            'npwp' => 'encrypted',
            'bpjs_kesehatan_no' => 'encrypted',
            'bpjs_ketenagakerjaan_no' => 'encrypted',
            'bank_account_number' => 'encrypted',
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
    protected function birthDate(): Attribute
    {
        return $this->plainDate();
    }

    /** @return Attribute<CarbonImmutable|null, mixed> */
    protected function probationEndDate(): Attribute
    {
        return $this->plainDate();
    }

    /** @return Attribute<CarbonImmutable|null, mixed> */
    protected function contractEndDate(): Attribute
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

    /** @return HasMany<LeaveRequest, $this> */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /** @return HasMany<Payslip, $this> payslips are never deleted (UU 27/2026 Pasal 152) */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /** @return HasMany<OvertimeRequest, $this> */
    public function overtimeRequests(): HasMany
    {
        return $this->hasMany(OvertimeRequest::class);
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
     * With $byNik (HR only), a full 16-digit NIK also finds its owner through the blind index.
     *
     * @param  Builder<Employee>  $query
     */
    #[Scope]
    protected function search(Builder $query, ?string $term, bool $byNik = false): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }

        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';

        $nik = IndonesianId::digits($term);
        $byNik = $byNik && strlen($nik) === 16 && strlen($term) <= 22;   // allows "3201 0123 4567 8901"

        $query->where(function (Builder $q) use ($like, $byNik, $nik) {
            foreach (['name', 'employee_number', 'machine_pin', 'email', 'position'] as $column) {
                $q->orWhereRaw("lower({$column}) like ? escape '!'", [$like]);
            }
            if ($byNik) {
                $q->orWhere('nik_hash', IndonesianId::nikHash($nik));
            }
        });
    }

    /**
     * Current employees missing data that payroll needs: NIK, birth date, gender, both BPJS
     * numbers or a bank account.
     *
     * @param  Builder<Employee>  $query
     */
    #[Scope]
    protected function incomplete(Builder $query): void
    {
        $query->current()->where(function (Builder $q) {
            foreach (self::REQUIRED_FOR_PAYROLL as $column => $label) {
                $q->orWhereNull($column);
            }
        });
    }

    /**
     * Contracts (PKWT) and internships that end within the next $days days, or have already
     * ended while the person is still employed (no last working day set).
     *
     * @param  Builder<Employee>  $query
     */
    #[Scope]
    protected function contractEndingWithin(Builder $query, int $days): void
    {
        $query->current()
            ->whereIn('employment_status', ['contract', 'intern'])
            ->whereNull('end_date')
            ->whereDate('contract_end_date', '<=', today()->addDays($days)->toDateString());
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

    /** Columns payroll needs, with the label HR sees when one is missing. */
    public const REQUIRED_FOR_PAYROLL = [
        'nik' => 'NIK', 'birth_date' => 'birth date', 'gender' => 'gender',
        'bpjs_kesehatan_no' => 'BPJS Kesehatan', 'bpjs_ketenagakerjaan_no' => 'BPJS TK', 'bank_account_number' => 'bank account',
    ];

    /** @return list<string> labels of what payroll still needs */
    public function missingData(): array
    {
        return array_values(array_filter(
            self::REQUIRED_FOR_PAYROLL,
            fn (string $label, string $column) => blank($this->getAttribute($column)),
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /** Still in probation today (PKWTT only). */
    public function onProbation(): bool
    {
        return $this->probation_end_date !== null && $this->probation_end_date->gte(today()) && ! $this->startsLater();
    }

    /** Days until the contract or internship ends (negative = already ended), or null. */
    public function contractDaysLeft(): ?int
    {
        return $this->contract_end_date ? (int) today()->diffInDays($this->contract_end_date, false) : null;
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
