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
     * @return array{0: 'not_clocked_in'|'already'|'ok', 1: ?Attendance}
     */
    public function clockOut(Employee $employee): array
    {
        return DB::transaction(function () use ($employee) {
            $now = now()->startOfSecond();
            $day = Attendance::where('employee_id', $employee->id)->where('date', $now->toDateString())->lockForUpdate()->first();

            if (! $day) {
                return ['not_clocked_in', null];
            }

            $alreadyOut = $day->punches()
                ->where('source', PunchPairing::SOURCE_WEB)
                ->where('state', PunchPairing::STATE_OUT)
                ->exists();
            if ($alreadyOut) {
                return ['already', $day];
            }

            // A day entered before scans were kept (or typed in a day-per-row file) has no scans
            // yet: save its clock in as one, so the pairing doesn't lose it.
            if (! $day->punches()->exists()) {
                $this->punch($day, $day->clock_in, 0, 'import');
            }

            $this->punch($day, $now, PunchPairing::STATE_OUT);
            $this->recalculate($day);

            return ['ok', $day->refresh()];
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
        // firstOrCreate: a machine scan in the very same second is kept as it is.
        AttendancePunch::firstOrCreate(
            ['employee_id' => $day->employee_id, 'punched_at' => $at->format('Y-m-d H:i:s')],
            ['attendance_id' => $day->id, 'work_date' => $day->date->toDateString(), 'state' => $state, 'source' => $source],
        );
    }
}
