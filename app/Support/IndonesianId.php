<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Indonesian ID numbers (docs/research/06 §1).
 *
 * NIK (KTP), 16 digits: province (2) + regency/city (2) + district (2) + birth date DDMMYY (6)
 * + sequence (4). For women the day is +40, so a woman born on the 5th has "45".
 */
final class IndonesianId
{
    /** Keeps only the digits: "3201.0123-4567 8901" -> "3201012345678901". */
    public static function digits(?string $value): string
    {
        return (string) preg_replace('/\D/', '', (string) $value);
    }

    /** 16 digits, a real province code, and a birth-date part that can be a date. */
    public static function nikLooksValid(string $nik): bool
    {
        if (! preg_match('/^(\d{2})\d{4}(\d{2})(\d{2})\d{2}(\d{4})$/', $nik, $m)) {
            return false;
        }
        [, $province, $day, $month, $sequence] = $m;
        $day = (int) $day > 40 ? (int) $day - 40 : (int) $day;

        return (int) $province >= 11 && (int) $province <= 96
            && $day >= 1 && $day <= 31
            && (int) $month >= 1 && (int) $month <= 12
            && $sequence !== '0000';
    }

    /**
     * Whether the NIK's birth-date part (digits 7-12) matches the birth date and gender.
     * With no gender given, either form (day, or day + 40) is accepted.
     */
    public static function nikMatches(string $nik, CarbonInterface $birthDate, ?string $gender = null): bool
    {
        if (strlen($nik) !== 16) {
            return false;
        }
        $part = fn (int $plus) => sprintf('%02d', (int) $birthDate->format('j') + $plus).$birthDate->format('my');

        return match ($gender) {
            'F' => substr($nik, 6, 6) === $part(40),
            'M' => substr($nik, 6, 6) === $part(0),
            default => in_array(substr($nik, 6, 6), [$part(0), $part(40)], true),
        };
    }

    /**
     * Blind index for the encrypted NIK: a keyed hash, so a NIK can be found and kept unique
     * without decrypting every row, and the hash alone doesn't reveal the number.
     */
    public static function nikHash(string $nik): string
    {
        return hash_hmac('sha256', $nik, (string) (config('hris.blind_index_key') ?: config('app.key')));
    }
}
