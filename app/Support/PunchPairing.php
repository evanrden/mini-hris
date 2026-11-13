<?php

namespace App\Support;

/**
 * Turns one employee's scans for one day into a clock in and a clock out ("First In, Last Out",
 * as CATAPA does). The same rule is used for machine imports and for clock in/out in the app,
 * so a later upload can never undo what was recorded on the web.
 *
 *  - a time HR typed in (day-per-row import, source "manual") wins over scans
 *  - clock in  = the first scan
 *  - clock out = the last scan, if it is a clock out made in the app, or if it is at least
 *                hris.min_work_minutes after the clock in. Otherwise there is no clock out yet
 *                (a double tap, or someone who forgot to scan out), which HR can see and fix.
 *
 * The machine's in/out flag is not used: people often press the wrong key.
 */
final class PunchPairing
{
    public const SOURCE_WEB = 'web';

    /** A time HR typed in (day-per-row import). It wins over scans, so a correction stays. */
    public const SOURCE_MANUAL = 'manual';

    public const STATE_IN = 0;

    public const STATE_OUT = 1;

    /**
     * @param  array<string, array{state: ?int, source: string}>  $punches  keyed by "Y-m-d H:i:s"
     * @return array{in: string, out: ?string}|null null when there are no scans
     */
    public static function pair(array $punches): ?array
    {
        if ($punches === []) {
            return null;
        }

        ksort($punches);

        // HR's correction wins: its clock in, and its clock out when one was typed. Without a
        // typed clock out, a later scan or app clock-out can still close the day.
        $manual = array_filter($punches, fn (array $p) => $p['source'] === self::SOURCE_MANUAL);
        $manualIn = array_key_first(array_filter($manual, fn (array $p) => $p['state'] !== self::STATE_OUT));
        $manualOut = array_key_last(array_filter($manual, fn (array $p) => $p['state'] === self::STATE_OUT));

        $in = (string) ($manualIn ?? array_key_first($punches));
        if ($manualOut !== null && (string) $manualOut > $in) {
            return ['in' => $in, 'out' => (string) $manualOut];
        }

        $last = (string) array_key_last($punches);

        if ($last <= $in) {
            return ['in' => $in, 'out' => null];
        }

        $explicitOut = $punches[$last]['source'] === self::SOURCE_WEB && $punches[$last]['state'] === self::STATE_OUT;
        $longEnough = strtotime($last) - strtotime($in) >= (int) config('hris.min_work_minutes') * 60;

        return ['in' => $in, 'out' => $explicitOut || $longEnough ? $last : null];
    }
}
