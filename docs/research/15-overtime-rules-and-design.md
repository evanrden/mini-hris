# Overtime (kerja lembur): the rules, how products do it, and what Mini HRIS will build

Research date: 17 Nov 2026. This is the summary. The detail and every source are in:
- `15b-overtime-in-hris-products.md`: how Talenta, CATAPA, Gadjian, GajiHub and LinovHR do overtime (47 sources, mostly vendor help centres).
- `15c-overtime-law-edge-cases.md`: what UU 27/2026 doesn't settle by itself: the 75% rule, exempt staff, partial hours, the weekly cap, cuti bersama, interns, tax and BPJS (29 sources).

How sure each point is:
- **(law)** quoted from the statute;
- **(guidance)** Kemnaker statements;
- **(practice)** what products, courts or Hukumonline do;
- **(our choice)** a judgement for Mini HRIS.

Primary texts read in full:
- UU 27/2026: https://peraturan.bpk.go.id/Download/425330/UU%20Nomor%2027%20Tahun%202026.pdf
- PP 35/2021: https://peraturan.bpk.go.id/Download/154582/PP%20Nomor%2035%20Tahun%202021.pdf
- Kepmenakertrans 102/2004 (older overtime rules, checked for differences)

---

## 1. Which law applies

- **UU 27/2026** (in force 28 Oct 2026) sets overtime directly: Pasal 115 (normal hours), 116 (conditions, limits, weekday pay), 117 (sanctions), 125 (rest-day and holiday pay). **(law)**
- **PP 35/2021** stays valid where it doesn't conflict (UU 27 **Pasal 310**). It adds the meal duty, daily workers, piece-rate workers and the overtime register. **(law)**
- No PP or Permenaker under UU 27 on working time has been issued yet; the deadline is about 28 Oct 2027 (Pasal 312). Rules are kept as settings so they can change. **(law)**
- Not paying overtime is now a **crime**: up to 1 year in prison and/or a fine (Pasal 281 weekday, 285 rest days and holidays). **(law)**

## 2. The rules

| Rule | Value | Source |
|---|---|---|
| Normal hours | 7 h/day + 40 h/week (6-day week) or 8 h/day + 40 h/week (5-day week) | UU 27 Ps 115(2) **(law)** |
| What is overtime | Work beyond those hours, **and** any work on a weekly rest day or public holiday | Penjelasan Ps 116(1)c **(law)** |
| Conditions | The worker's **consent** and an **order** from the employer, written and/or digital | Ps 116(1)a–b **(law)** |
| Limits | 4 h/day and 18 h/week | Ps 116(1)c **(law)** |
| Rest days and holidays inside the limit? | No: PP 35 Ps 26(2) excludes them; the Ps 125 tables pay up to the 11th/12th hour, which a 4-hour cap would make pointless | PP 35 Ps 26(2) **(law)**, contested **(practice)** |
| A week | 7 calendar days | UU 27 Ps 1 angka 35 **(law)** |
| Hourly wage | (basic salary + fixed allowances) ÷ 173 | Ps 116(3), 125(5) **(law)** |
| Fixed allowance | Fixed in amount and timing, not tied to attendance or performance | Penjelasan Ps 116(3) **(law)** |
| Weekday pay | 1st hour 1.5×, each next hour 2× | Ps 116(2) **(law)** |
| Rest day / holiday, 5-day week | hours 1–8 2×, 9th 3×, 10th–12th 4× | Ps 125(4) **(law)** |
| Rest day / holiday, 6-day week | hours 1–7 2×, 8th 3×, 9th–11th 4× | Ps 125(3)a **(law)** |
| Holiday on the shortest working day (6-day week) | hours 1–5 2×, 6th 3×, 7th–9th 4× | Ps 125(3)b **(law)** |
| Meal | Overtime of 4 h or more: food and drink of ≥ 1,400 kcal, **not** replaceable by cash | PP 35 Ps 29 **(law)** |
| Breaks | Not working time; at least 30 min after 4 h of continuous work | UU 27 Ps 118(2)a **(law)** |
| Register | The employer keeps a list of who worked overtime and for how long | PP 35 Ps 28(3) **(law)** |
| Daily-paid workers | Monthly base = daily wage × 25 (6-day week) or × 21 (5-day week) | PP 35 Ps 33(1) **(law)** |
| Interns | An internship is not employment; max 8 h/day and 40 h/week | UU 27 Ps 36(4), 38 **(law)** |
| Tax | Overtime is regular income in the monthly PPh 21 (TER) | PMK 168/2023 Ps 5(3)a **(law)** |
| BPJS | Overtime is **not** in any BPJS wage base | Perpres 82/2018 Ps 33; PP 44/2015 Ps 19; PP 45/2015 Ps 29 **(law)** |

Worked example (basic 12,000,000 + fixed allowance 1,000,000; hourly = 13,000,000 ÷ 173 = 75,144.51):
- weekday, 2.5 h: 1 × 1.5 + 1.5 × 2 = 4.5 × 75,144.51 = **Rp 338,150**;
- rest day of a 5-day week, 10 h: 8 × 2 + 1 × 3 + 1 × 4 = 23 × 75,144.51 = **Rp 1,728,324**;
- holiday on the shortest day of a 6-day week, 8 h: 5 × 2 + 1 × 3 + 2 × 4 = 21 × 75,144.51 = **Rp 1,578,035**.

Checked twice, by the researcher (Python `Decimal`) and again here.

## 3. Not settled by the law

| Question | Finding | Mini HRIS |
|---|---|---|
| PP 35's 75% rule (if basic + fixed < 75% of total wage incl. variable allowances, the base is 75% of the total) | UU 27 doesn't have it; it only ever raises pay, so it arguably survives Ps 310. No guidance yet. **(practice)** | Mini HRIS has no variable allowances yet. Added with the payslip: compute both, pay the higher, show which. **(our choice)** |
| Exempt staff ("golongan jabatan tertentu", PP 35 Ps 27) | UU 27 Ps 116(2) says overtime **must** be paid, with no exemption; ABNR reads the exemption as dropped. **(practice)** | Everyone is paid. No exemption setting. **(our choice)** |
| Part of an hour | Not regulated. Rounding down underpays; PP 35 Ps 34 only protects schemes that are better. **(practice)** | Pay by the minute inside each band. Optional rounding **up** only. **(our choice)** |
| Cuti bersama worked | Kemnaker director, 16 Nov 2026 (oral, via detik): overtime pay applies if the company applies cuti bersama. Contradicts the 2024 circular. **(guidance)** | If cuti bersama is a day off (`HRIS_CUTI_BERSAMA_OFF`), it's priced like a holiday and marked. **(our choice)** |
| Day off in lieu instead of pay | Kemnaker, May 2026: doesn't replace holiday overtime pay. **(guidance)** | No "time off instead of pay" option. **(our choice)** |
| Lateness against overtime | No rule allows it. **(practice)** | Never netted; separate lines. **(our choice)** |
| Overtime crossing midnight | No rule. Products keep it on the shift's day; the law researcher suggests splitting at 00:00. | Not supported yet, like night shifts: overtime ends by 23:59. **(our choice)** |
| Half-day leave + overtime | No rule. Leave hours aren't worked hours. | Allowed, marked for HR to check. **(our choice)** |
| Minimum-wage floor for the base | Law for piece-rate (PP 35 Ps 33(3)); sensible for everyone. | Optional setting `HRIS_MIN_WAGE`: the base is never below it. **(our choice)** |
| Records | Order per event + the worker's consent; keep 10 years (UU 8/1997 Ps 11). | One request per person per day, with who ordered and when consent was recorded. **(our choice)** |

## 4. Edge cases worked out

- **Paid time.** Products decide paid time three ways: everything outside the shift; the smaller of approved and actual (Talenta's default, a CATAPA option); or the overlap of the approved window and actual attendance (CATAPA). **(practice)** Mini HRIS: **the smaller of approved and actual overtime**, minus breaks. Actual overtime = time clocked before the day's start or after its end on a working day, or all clocked time on a day off. Unapproved time is never paid. **(our choice)**
- **No attendance, no pay.** Approved overtime without a matching clock-in/out pays 0 and shows "no attendance". **(practice: CATAPA)**
- **Overtime on leave days.** Overtime on a day of approved full-day leave is refused (cancel the leave first, like clock-in). **(our choice)**
- **Over the table.** More hours than the Ps 125 table covers (12 on a 5-day week's rest day) can't be approved. **(our choice: 15c rule 9)**
- **Caps.** Weekday overtime over 4 h/day or 18 h in a Monday–Sunday week is refused when approving. Rest-day and holiday overtime doesn't count toward the cap, but a total over 18 h shows a warning (the penjelasan risk). **(our choice)**
- **Interns** can't be given overtime. **(law + our choice)**
- **Viewers** see hours, never amounts or the hourly wage (salary data, UU PDP). **(our choice)**

## 5. How overtime reaches payroll

- Overtime is a variable earning: in the PPh 21 gross, out of the BPJS base. **(law)**
- The payslip shows hours per band, the multiplier, the hourly base and the amount (PP 36 Ps 53(2) requires itemised pay). **(law + practice)**
- Amounts are calculated live until payroll is run; the payslip step will freeze them, and overtime approved after a payroll is closed goes into the next one. **(our choice)**

## 6. What products do (must-haves)

From `15b` §8:
1. One request per person per day: planned start and end, break, reason, status.
2. Requested by the employee or ordered by HR/supervisor; both need the other side's agreement.
3. Paid = the smaller of approved and actual, minus breaks.
4. Day type from the calendar: workday, rest day, holiday, cuti bersama, shortest day.
5. The statutory calculator by default.
6. Hard checks for 4 h/day and 18 h/week when the request is made.
7. A meal flag at 4 h or more.
8. A report per employee and period, with an Excel export.

Not built (later, or not needed): auto-overtime drafts from clock-outs, flat rates, compensatory leave (Kemnaker: it doesn't replace pay), multi-level approval (needs employee logins).

## 7. Mini HRIS build plan

**Part 1: rules engine and data**
- Employees get a **fixed allowance** (monthly, whole rupiah); the payslip step reuses it.
- Table `overtime_requests`: employee, date, planned start and end, break minutes, reason, status (pending / approved / rejected / cancelled), ordered by, consent recorded at, decided by/at/note, cancelled by/at.
- `OvertimeRules`: day type (workday / rest day / holiday / cuti bersama / shortest day), the multiplier tables, hourly base, units for a number of minutes, the checks (caps, table end, interns, employment dates, leave, overlapping requests).
- `OvertimeCalculator`: actual overtime from attendance, paid minutes, units per band, amount; for one request or a whole month in a few queries.
- Settings: `HRIS_SHORT_DAY` (6-day weeks only), `HRIS_MIN_WAGE`, `HRIS_OVERTIME_ROUND_UP` (0 = by the minute).
- Tests with the three worked examples above, every table edge, and the caps.

**Part 2: pages**
- Overtime page: requests (filters, search), "New request" with a live preview (day type, bands, estimated pay for HR), approve / reject / cancel, the consent tick.
- Attendance page and monthly recap: overtime hours per person; the recap export gets an Overtime (h) column.
- Overtime report for a month: per employee, hours per band, units, amount (HR only), Excel export.
- Dashboard: requests waiting.

## 8. Questions for the company setup

1. Paid time: the smaller of approved and actual **(default)**, or only the overlap of the approved window and attendance.
2. Partial hours: by the minute **(default)**, or rounded up to 15/30 minutes.
3. Fixed allowance per employee: added now **(default)**, or basic salary only until the payslip step.
4. The week for the 18 h cap: Monday to Sunday **(default)**, or a rolling 7 days.
5. Minimum wage floor: off **(default)**, or the UMK of the work location.
