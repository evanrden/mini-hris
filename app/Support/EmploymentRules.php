<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Contract rules from UU 27/2026 Pelindungan Ketenagakerjaan (in force 28 Oct 2026),
 * docs/research/06 §3:
 *  - PKWT (contract): total length incl. extensions at most 4 years (Pasal 82(2)),
 *    and no probation; a probation clause is void (Pasal 86).
 *  - PKWTT (permanent): no end date; probation at most 3 months (Pasal 92).
 *  - Internship (pemagangan): at most 1 year (Permenaker 6/2020).
 *  - While a contract or internship is still running, the last working day can't be after its
 *    end: extend it first. (For one that already ended, HR records when the person really left.)
 * Month and year limits never overflow: 3 months from 30 Nov ends on 28 Feb, not 2 Mar.
 * The 4-year cap is applied to contracts starting on or after 28 Oct 2026: how it applies to
 * contracts signed earlier waits for the implementing PP.
 */
final class EmploymentRules
{
    public const UU_27_2026_FROM = '2026-10-28';

    public const PKWT_MAX_YEARS = 4;

    public const PROBATION_MAX_MONTHS = 3;

    public const INTERNSHIP_MAX_YEARS = 1;

    /**
     * @return array<string, string> field => message; empty when everything is fine
     */
    public static function check(string $status, CarbonInterface $join, ?CarbonInterface $contractEnd, ?CarbonInterface $probationEnd, ?CarbonInterface $lastDay = null): array
    {
        $errors = [];
        $join = $join->toImmutable();   // addMonths() below must not change the caller's date

        if ($status === 'permanent') {
            if ($contractEnd) {
                $errors['contract_end_date'] = 'Permanent (PKWTT) employees have no contract end date.';
            }
            if ($probationEnd && $probationEnd->lt($join)) {
                $errors['probation_end_date'] = 'Probation must end on or after the join date.';
            } elseif ($probationEnd && $probationEnd->gt($join->addMonthsNoOverflow(self::PROBATION_MAX_MONTHS))) {
                $errors['probation_end_date'] = 'Probation can be at most 3 months (UU 27/2026 Pasal 92).';
            }

            return $errors;
        }

        if ($probationEnd) {
            $errors['probation_end_date'] = $status === 'contract'
                ? 'Contract (PKWT) employees can\'t have probation (UU 27/2026 Pasal 86).'
                : 'Interns don\'t have probation.';
        }

        if ($status === 'contract' && ! $contractEnd) {
            $errors['contract_end_date'] = 'A contract (PKWT) needs an end date.';
        } elseif ($contractEnd && $contractEnd->lte($join)) {
            $errors['contract_end_date'] = 'The end date must be after the join date.';
        } elseif ($status === 'contract' && $join->toDateString() >= self::UU_27_2026_FROM
            && $contractEnd->gt($join->addYearsNoOverflow(self::PKWT_MAX_YEARS)->subDay())) {
            $errors['contract_end_date'] = 'A contract (PKWT) can last at most 4 years in total, including extensions (UU 27/2026 Pasal 82).';
        } elseif ($status === 'intern' && $contractEnd && $contractEnd->gt($join->addYearsNoOverflow(self::INTERNSHIP_MAX_YEARS)->subDay())) {
            $errors['contract_end_date'] = 'An internship can last at most 1 year (Permenaker 6/2020).';
        }

        if ($contractEnd && $lastDay && $lastDay->gt($contractEnd) && $contractEnd->gte(today()) && ! isset($errors['contract_end_date'])) {
            $errors['end_date'] = $status === 'intern'
                ? 'The last working day is after the internship end date. Extend the internship first.'
                : 'The last working day is after the contract end date. Extend the contract (new end date) first.';
        }

        return $errors;
    }
}
