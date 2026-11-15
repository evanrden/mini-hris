<?php

namespace App\Models;

use App\Services\HolidayCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

/**
 * A day off for everyone: a national holiday or cuti bersama (from the yearly SKB 3 Menteri),
 * or a company holiday HR adds. One row per date.
 *
 * @property int $id
 * @property CarbonImmutable $date
 * @property string $name
 * @property string $type
 */
#[Fillable(['date', 'name', 'type'])]
class Holiday extends Model
{
    public const NATIONAL = 'national';

    public const CUTI_BERSAMA = 'cuti_bersama';

    public const COMPANY = 'company';

    public const TYPES = [
        self::NATIONAL => 'National holiday',
        self::CUTI_BERSAMA => 'Cuti bersama',
        self::COMPANY => 'Company holiday',
    ];

    protected static function booted(): void
    {
        // The calendar is cached for the request; a change must show at once.
        static::saved(fn () => app(HolidayCalendar::class)->flush());
        static::deleted(fn () => app(HolidayCalendar::class)->flush());
    }

    /**
     * Stored as plain Y-m-d, like attendances.date.
     *
     * @return Attribute<CarbonImmutable, mixed>
     */
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn (string $value) => Date::parse($value)->startOfDay(),
            set: fn ($value) => Date::parse($value)->toDateString(),
        );
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
