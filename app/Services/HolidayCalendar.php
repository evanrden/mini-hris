<?php

namespace App\Services;

use App\Models\Holiday;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The holiday calendar, loaded once per request (it's a few dozen rows a year), so WorkTime can
 * ask "is this a holiday?" for every row of a month export without a query each time.
 * Bound as a scoped singleton: a fresh copy per request, job and test.
 */
class HolidayCalendar
{
    /** @var array<string, array{name: string, type: string}>|null date => holiday */
    private ?array $days = null;

    /** @return array{name: string, type: string}|null */
    public function find(string $date): ?array
    {
        $this->days ??= $this->load();

        return $this->days[$date] ?? null;
    }

    /**
     * Whether nobody is expected to work on this date. Cuti bersama counts unless the company
     * works through it (HRIS_CUTI_BERSAMA_OFF=false): the SKB leaves that to private employers.
     */
    public function isDayOff(string $date): bool
    {
        $holiday = $this->find($date);

        return $holiday !== null && ($holiday['type'] !== Holiday::CUTI_BERSAMA || config('hris.cuti_bersama_off'));
    }

    public function flush(): void
    {
        $this->days = null;
    }

    /** @return array<string, array{name: string, type: string}> */
    private function load(): array
    {
        // Before the migration has run (e.g. while migrating) there is no calendar yet.
        if (! Schema::hasTable('holidays')) {
            return [];
        }

        return DB::table('holidays')->get(['date', 'name', 'type'])
            ->mapWithKeys(fn (object $h) => [substr((string) $h->date, 0, 10) => ['name' => (string) $h->name, 'type' => (string) $h->type]])
            ->all();
    }
}
