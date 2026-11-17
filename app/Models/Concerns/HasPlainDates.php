<?php

namespace App\Models\Concerns;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Date;

/**
 * Dates stored as plain Y-m-d strings (no time, no time zone), the same on SQLite and
 * PostgreSQL, and read back as CarbonImmutable at midnight.
 */
trait HasPlainDates
{
    /** @return Attribute<CarbonImmutable|null, mixed> */
    protected function plainDateAttribute(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? Date::parse($value)->startOfDay() : null,
            set: fn ($value) => $value === null || $value === '' ? null : Date::parse($value)->toDateString(),
        );
    }
}
