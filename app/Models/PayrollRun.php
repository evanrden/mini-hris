<?php

namespace App\Models;

use App\Models\Concerns\HasPlainDates;
use App\Support\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One month's payroll. Draft: recalculated whenever HR asks (attendance, leave and overtime
 * changes flow in). Locked: the payslips are final. Paid: the money has gone out; it can't be
 * unlocked, so a mistake is fixed with a line in the next month (docs/research/16 §8).
 *
 * @property int $id
 * @property CarbonImmutable $month the 1st of the month
 * @property string $status
 * @property CarbonImmutable|null $pay_date
 * @property int|null $calculated_by
 * @property CarbonImmutable|null $calculated_at
 * @property int|null $locked_by
 * @property CarbonImmutable|null $locked_at
 * @property int|null $paid_by
 * @property CarbonImmutable|null $paid_at
 * @property list<array{at: string, by: string, action: string, note?: string}>|null $history
 * @property-read Collection<int, Payslip> $payslips
 */
#[Fillable(['month', 'status', 'pay_date', 'calculated_by', 'calculated_at', 'locked_by', 'locked_at', 'paid_by', 'paid_at', 'history'])]
class PayrollRun extends Model
{
    use HasPlainDates;

    public const DRAFT = 'draft';

    public const LOCKED = 'locked';

    public const PAID = 'paid';

    public const STATUSES = [self::DRAFT => 'Draft', self::LOCKED => 'Locked', self::PAID => 'Paid'];

    protected function casts(): array
    {
        return [
            'calculated_at' => 'immutable_datetime',
            'locked_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'history' => 'array',
        ];
    }

    /** @return Attribute<CarbonImmutable|null, mixed> */
    protected function month(): Attribute
    {
        return $this->plainDateAttribute();
    }

    /** @return Attribute<CarbonImmutable|null, mixed> */
    protected function payDate(): Attribute
    {
        return $this->plainDateAttribute();
    }

    /** @return HasMany<Payslip, $this> */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /** @return BelongsTo<User, $this> */
    public function calculator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calculated_by');
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function isLocked(): bool
    {
        return $this->status === self::LOCKED;
    }

    public function isPaid(): bool
    {
        return $this->status === self::PAID;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** The status inside a sentence: "October 2026 is locked". */
    public function statusWord(): string
    {
        return strtolower($this->statusLabel());
    }

    /**
     * The first day the month can be locked: the day after its last working day, so every
     * absent day is counted (the attendance recap counts up to yesterday).
     */
    public function lockableFrom(): CarbonImmutable
    {
        return self::lockableFromFor($this->month);
    }

    public static function lockableFromFor(CarbonImmutable $month): CarbonImmutable
    {
        $start = $month->startOfMonth();
        $last = $start->endOfMonth()->startOfDay();
        while ($last->gt($start) && ! WorkTime::isWorkingDay($last)) {
            $last = $last->subDay();
        }

        return $last->addDay();
    }

    /** Add a line to the run's history: who did what, and why. */
    public function log(User $by, string $action, ?string $note = null): void
    {
        $history = $this->history ?? [];
        $entry = ['at' => now()->toDateTimeString(), 'by' => $by->name, 'action' => $action];
        if ($note !== null && $note !== '') {
            $entry['note'] = $note;
        }
        $history[] = $entry;
        $this->history = $history;
    }
}
