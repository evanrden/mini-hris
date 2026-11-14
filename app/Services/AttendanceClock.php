<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Support\PunchPairing;
use Illuminate\Support\Facades\DB;

/**
 * Clock in / clock out in the app.
 *
 * Every clock in and clock out is also saved as a scan (source "web"), and the day's times are
 * worked out from all scans with the same rule as the fingerprint import (PunchPairing). So an
 * upload later that day never overwrites a web clock-in, and a lunch-break scan from the machine
 * can't stop someone from clocking out in the evening.
 */
class AttendanceClock
{
    /**
     * @return array{0: Attendance, 1: bool} the day, and whether this call clocked in
     */
    public function clockIn(Employee $employee): array
    {
        return DB::transaction(function () use ($employee) {
            $now = now()->startOfSecond();

            // createOrFirst: if two clicks or two tabs clock in at the same moment, the unique
            // (employee_id, date) index wins and we get the existing row instead of an error.
            $day = Attendance::createOrFirst(
                ['employee_id' => $employee->id, 'date' => $now->toDateString()],
                ['clock_in' => $now],
            );

            if (! $day->wasRecentlyCreated) {
                return [$day, false];
            }

            $this->punch($day, $now, 0);
            $this->recalculate($day);

            return [$day->refresh(), true];
        });
    }

    /**
     * Clocking out again later replaces an earlier clock out made in the app (pressed too
     * early by mistake): like the fingerprint machine, the last clock out counts. Only a clock
     * out HR typed in (a correction) can't be changed here.
     *
     * @return array{0: 'not_clocked_in'|'already'|'ok', 1: ?Attendance, 2: ?string} the earlier clock out (H:i) as the third value
     */
    public function clockOut(Employee $employee): array
    {
        return DB::transaction(function () use ($employee) {
            $now = now()->startOfSecond();
            $day = Attendance::where('employee_id', $employee->id)->where('date', $now->toDateString())->lockForUpdate()->first();

            if (! $day) {
                return ['not_clocked_in', null, null];
            }

            $typedOut = $day->punches()
                ->where('source', PunchPairing::SOURCE_MANUAL)
                ->where('state', PunchPairing::STATE_OUT)
                ->exists();
            if ($typedOut) {
                return ['already', $day, $day->clock_out?->format('H:i')];
            }
            $previous = $day->clock_out?->format('H:i');

            // A clock in without a scan (a day entered before scans were kept) would be lost when
            // the scans are paired: save it as a correction first.
            if (! $day->punches()->where('punched_at', $day->clock_in->format('Y-m-d H:i:s'))->exists()) {
                $this->punch($day, $day->clock_in, PunchPairing::STATE_IN, PunchPairing::SOURCE_MANUAL);
            }

            $this->punch($day, $now, PunchPairing::STATE_OUT);
            $this->recalculate($day);

            return ['ok', $day->refresh(), $previous];
        });
    }

    /** Work out the day's clock in/out from all of its scans and mark the two that are used. */
    public function recalculate(Attendance $day): void
    {
        $punches = AttendancePunch::where('employee_id', $day->employee_id)
            ->where('work_date', $day->date->toDateString())
            ->get();

        $pair = PunchPairing::pair($punches->mapWithKeys(fn (AttendancePunch $p) => [
            $p->punched_at->format('Y-m-d H:i:s') => ['state' => $p->state, 'source' => $p->source],
        ])->all());

        if ($pair === null) {
            return;
        }

        $day->update(['clock_in' => $pair['in'], 'clock_out' => $pair['out']]);

        foreach ($punches as $p) {
            $at = $p->punched_at->format('Y-m-d H:i:s');
            $p->update(['attendance_id' => $day->id, 'is_used' => $at === $pair['in'] || $at === $pair['out']]);
        }
    }

    private function punch(Attendance $day, \DateTimeInterface $at, int $state, string $source = PunchPairing::SOURCE_WEB): void
    {
        $key = ['employee_id' => $day->employee_id, 'punched_at' => $at->format('Y-m-d H:i:s')];
        $values = ['attendance_id' => $day->id, 'work_date' => $day->date->toDateString(), 'state' => $state, 'source' => $source];

        // A clock out in the app (or a correction) is what the person meant, so it wins over a
        // machine scan in the very same second. A clock in keeps the machine scan as it is.
        if ($state === PunchPairing::STATE_OUT || $source === PunchPairing::SOURCE_MANUAL) {
            AttendancePunch::updateOrCreate($key, $values);
        } else {
            AttendancePunch::firstOrCreate($key, $values);
        }
    }
}
