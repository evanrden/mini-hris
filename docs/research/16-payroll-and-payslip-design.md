# 16. Payroll and payslips: rules and design

Researched 23 Nov 2026. Detail: `16b-payroll-in-hris-products.md` (5 products, 68 sources) and
`16c-payroll-law-edge-cases.md` (law, tax and Coretax, 20 sources). The basic tax and BPJS
numbers were verified earlier in docs 02 and 12. Tags: **law** = the text says so; **official** =
DJP / BPJS / Kemnaker guidance; **practice** = what products and payroll staff do; **ours** = a
choice made for this app.

The law texts (PMK, PP and UU) were read from local copies. These points were checked against them,
not taken from the reports: PP 36/2021 Ps 17, 53, 54, 55, 61, 63-65; UU 27/2026 Ps 135, 149(3),
150, 123(3); PMK 168/2023 Ps 9, 10, 15 and the Tuan B example; PP 68/2009 Ps 1(4) and 4;
Permenaker 5/2021 Ps 45; BPJS Kesehatan Perdir 67/2021 (rounding).

## 1. What the law requires of a payslip and a pay run

- A payslip at every payment, itemising the wage (PP 36 Ps 53(2)). No fixed list of fields. (law)
- Rupiah, in full, on the agreed date, pay period at most 1 month (PP 36 Ps 54, 55). (law)
- Late wages: 5% a day for days 4-8, then +1% a day up to 50% a month, then interest; the wage is
  still owed (PP 36 Ps 61). Still valid under UU 27 Ps 135(6) and Ps 310. (law)
- Wage claims have no time limit (UU 27 Ps 152), so payslips are never deleted. (law)
- Basic pay must be at least 75% of basic + fixed allowances (UU 27 Ps 150). (law)
- The right to a wage starts and ends with the employment (UU 27 Ps 135(1)); no work, no pay,
  except the paid absences of Ps 149(2) (sick, wedding, bereavement, duties...). (law)

## 2. Earnings

| Line | Rule | Source |
|---|---|---|
| Basic + fixed allowance | Full month, or pro-rated for a joiner or leaver | Ps 135(1) (law); method (practice) |
| Pro-rating | Working days employed ÷ working days in the month (Talenta/CATAPA option) | practice; no rule fixes the divisor |
| Unpaid absence and unpaid leave | (basic + fixed) ÷ 21 per day for a 5-day week, ÷ 25 for a 6-day week | PP 36 Ps 17, used by analogy (practice) |
| Long sickness | 100% months 1-4, 75% months 5-8, 50% months 9-12, 25% after, counted from the start of a continuous sick spell | UU 27 Ps 149(3) (law) |
| Maternity extension | 100% to month 4, 75% for months 5 and 6 | UU 27 Ps 123(3) (law) |
| Overtime | From `OvertimeReport`, approved and clocked, by the minute | doc 15 |
| THR, bonus | One-off lines; irregular income | PMK 168 Ps 5(3)b (law) |
| Leave payout on exit | Unused annual days × (basic + fixed) ÷ 21 | UU 27 Ps 232(4) (law); day rate (practice) |

## 3. Deductions

- Employee BPJS: JHT 2%, JP 1% (capped base), Kesehatan 1%. (law, docs 02/12)
- PPh 21 (section 5).
- Other deductions only of the PP 36 Ps 63 kinds: fines, damages, wage advances, rent, debts,
  overpaid wages. Rent and debts need a written agreement; third-party deductions a revocable
  surat kuasa (Ps 63(3), 64). (law)
- The Ps 63 deductions together: at most 50% of each payment (Ps 65). Not stated whether tax and
  BPJS count; we apply the cap to the Ps 63 items only and refuse anything above it. (law + ours)
- No fine plus another sanction for the same breach (UU 27 Ps 135(8)). Out of scope until there
  are warning letters. (law)

## 4. BPJS

- Base for every programme: basic + allowances paid regardless of attendance (PP 44/2015 Ps 19,
  Perpres 82/2018 Ps 33). Never overtime, THR, bonuses or per-day allowances. (law)
- Not pro-rated for joiners and leavers: no rule found, and BPJS bills the full month. (practice)
- Kesehatan: 5% of min(max(wage, UMK/UMP), 12M), rounded half-up **once**, then split employee 1%
  (half-up), employer the rest (Perdir 67/2021). The reference calculator rounded 4% and 1%
  separately and came out 1 rupiah short (286,493 vs BPJS's 286,494 at the Jakarta floor). (official)
- BPJS Ketenagakerjaan rounding rule: not found; round each line to the rupiah. (practice)
- Long sickness and unpaid leave: no rule on whether the base drops. We keep the contractual
  wage, as most employers do, so cover stays intact. (practice + ours)
- Interns: JKK + JKM only (UU 27 Ps 37), on the **lowest wage of an employee doing the same job**,
  not the uang saku (Permenaker 5/2021 Ps 45(3)). (law)

## 5. PPh 21

- **January to November:** TER on the month's gross, which includes employer JKK, JKM and
  Kesehatan and any irregular income paid that month (PMK 168 Ps 5(3), PP 58/2023). (law)
- **December, and the month a person leaves** (masa pajak terakhir): no TER. Annual gross of the
  months worked here − biaya jabatan (5%, at most 500,000 × months worked) − employee JHT + JP =
  neto; − full PTKP; PKP rounded down to thousands; Pasal 17 rates; minus tax withheld so far.
  The result can be negative: a refund on that payslip. (PMK 168 Ps 10, 15(3); Tuan B example:
  joined 1 Sep 2024, 4 months, biaya jabatan cap 4 × 500,000, refund 2,975,000.) (law)
- Joiners and leavers are **not** annualised; only expats arriving or leaving Indonesia are. (law)
- PTKP is fixed on 1 January (PMK 168 Ps 9(4)). A married **female** employee gets only her own
  PTKP (TK/0) unless she shows a kecamatan letter that her husband has no income; an unmarried
  woman keeps her dependants (Ps 9(2)-(3)). (law)
- Income from a previous employer this year is added only if the employee brings that employer's
  last bukti potong. (law)
- Leave payout on exit = uang penggantian hak = part of **uang pesangon** (PP 68/2009 Ps 1(4)):
  final tax 0% to 50M, 5% to 100M, 15% to 500M, 25% above, outside the annual calculation,
  reported on a BP21 with code 21-401-01. (law)
- Interns (peserta magang): Pasal 17 rates on each payment's full gross, no PTKP, code 21-100-16
  (PMK 168 Ps 3(3)d, 12(6), 16(4)). (law)
- Who bears the tax is set in the contract (PP 36 Ps 68(2)). Gross-up works in TER months
  (DJP example: 10,000,000 K/0 → 230,179), but nothing gives a December formula. (law/official)
- DTP 2026 (PMK 105/2025) covers five sectors only (footwear, textiles, furniture, leather,
  tourism) and wages up to 10M. Not built: a plantation or office company isn't covered. (law + ours)

## 6. How the products run payroll (16b)

- A **run per period** that can be recalculated while it is a draft, then locked; payslips are
  final once locked or paid. (Talenta, CATAPA, GajiHub)
- Corrections after payment go into the next run (Talenta backpay, CATAPA retro). (practice)
- THR and bonuses: a separate run in Talenta and CATAPA, a one-off line elsewhere. (practice)
- Exports: bank transfer file (CATAPA has 22 formats; no column layout is public), payroll summary,
  BPJS report, Coretax e-Bupot (BPMP monthly, BPA1 yearly). (practice)
- No product documents a proper who-changed-what log. (practice)

## 7. Coretax

- **BPMP**, January to November, one row per permanent employee: NPWP of the company, month, year,
  resident/foreign, NIK, PTKP status, position, facility (N/A or DTP), code 21-100-01, gross, TER
  rate, ID TKU (NPWP + "000000" for a head office), withholding date. Official converter:
  pajak.go.id, "BPMP Excel to XML v.3". (official)
- **BPA1**, the last period: income in 8 buckets (salary, tax allowance, other allowances incl.
  overtime, honorarium, employer insurance, natura, THR/bonus), JHT + JP, months worked, full or
  part year. So every payslip line must carry its BPA1 bucket. (official)

## 8. Design for this app

**Data**
- `payroll_runs`: month, status (draft, locked, paid), pay date, who calculated, locked, unlocked
  (with a reason) and marked paid, and when.
- `payslips`: run, employee, and a **copy** of what was true then: name, position, department,
  employment status, PTKP status used, TER category, bank account; the totals.
- `payslip_lines`: kind (earning, deduction, employer contribution, info), code, label, amount,
  the basis shown to the reader ("4 days × Rp 428,571"), taxable, BPA1 bucket, legal reference.
- `payroll_items`: one-off lines HR adds for a person and month: THR, bonus, other income, or a
  Ps 63 deduction with its kind and agreement reference.
- `employees.husband_no_income`: the PMK 168 Ps 9(3) letter has been seen.

**Calculation, per person per month** (`PayrollCalculator`, rules in `PayrollRules`)
1. Days employed and working days (holiday calendar); pro-rate basic + fixed.
2. Unpaid days: absent (A) and unpaid leave from the recap and `LeaveCalendar`; long-sickness and
   maternity-extension cuts.
3. Overtime from `OvertimeReport`; one-off items.
4. BPJS on the contractual monthly wage, with the caps, the floor and the rounding above.
5. PPh 21: TER, or the annual calculation in December and the exit month using this year's locked
   payslips; interns at Pasal 17.
6. Leave payout and its final tax, when the person leaves this month.
7. Net pay; checks: Ps 63 deductions ≤ 50%, basic ≥ 75% of basic + fixed, net not negative.

**Run**: Draft (recalculate any time; attendance, leave and overtime changes flow in) → Locked
(nothing changes; payslips can be viewed and printed) → Paid. An admin can unlock a locked run
with a reason, never a paid one; mistakes after payment are fixed by a line in the next month.

**Who sees what**: HR and admin only. Viewers see no payroll pages (salary is personal data, UU PDP).

**Outputs**: payslip page and PDF; payroll summary Excel; bank transfer CSV (generic: account,
name, amount, note); BPJS contribution report; Coretax BPMP Excel in the official column order.

**Not in this version**: severance (uang pesangon and penghargaan masa kerja, UU 27 Ps 232(2)-(3):
the amounts depend on the reason for leaving), gross-up, previous-employer income, expat
annualisation, DTP, a separate
THR run, loans with instalments, a separate payroll cut-off (e.g. 21st-20th), the BPA1 file, email
delivery and employee logins.

## 10. Decisions approved (23 Nov 2026)

1. Pay period = the calendar month, with that month's attendance.
2. Joiners and leavers: paid for the working days employed; BPJS for the whole month.
3. Absent days and unpaid leave: (basic + fixed) ÷ 21 a day (÷ 25 for a 6-day week); HR can
   waive the absent days for a person in a month ("Don't deduct absent days", with a reason).
4. The employee bears the tax (gross method).
5. Draft → Locked → Paid. Locking recalculates first. Months lock in order and unlock in reverse
   (a later month's yearly tax uses the earlier ones). Only an admin unlocks, with a reason;
   never after Paid.
6. THR and bonuses are one-off items in a normal month.
7. Files: payslip PDF, payroll summary, bank transfer CSV, BPJS report, Coretax BPMP.

Smaller choices made while building:
- Money is rounded to the rupiah (half-up); tax is rounded down, as in the PMK 168 examples.
- PP 36 Pasal 63 deductions come off after tax and are capped at 50% of the pay after day cuts;
  the part over the cap is not deducted and the payslip says so.
- Long sickness counts from the start of an unbroken run of sick-leave requests (only days off
  between them); a working day back at work starts the count again.
- Interns' tax is on the cash they receive (allowance after day cuts); their BPJS is on
  HRIS_MIN_WAGE when it is set, otherwise on the allowance with a warning.
- Only annual leave is paid out on exit (Pasal 232(4) says "cuti tahunan"), not long rest.

## 9. Worked examples for the tests

| Case | Expected |
|---|---|
| TK/0, basic 8,000,000 + fixed 1,000,000, November 2026, JKK 0.24% | tax gross 9,408,600; TER A 1.75%; PPh 21 164,650; employee BPJS 360,000; net 8,475,350 |
| Same person, joined 1 Jul 2026, December | annual tax 0; refund 823,250; net 9,463,250 |
| K/1, 15,000,000, leaves 30 Sep 2026 | PKP 68,862,000; tax 4,329,300; September refund 3,139,980 |
| Same, 5 unused leave days | payout 3,571,429 (÷ 21, rounded to the rupiah like overtime pay); final tax 0 |
| PMK 168 Tuan B, joined 1 Sep 2024, TK/0, 15,500,000, pension 100,000 | December refund 2,975,000 |
| BPJS Kesehatan at the Jakarta 2026 floor 5,729,876 | 286,494 |

The first three were worked by the researcher with the reference calculator and checked again by
hand on 23 Nov 2026.
