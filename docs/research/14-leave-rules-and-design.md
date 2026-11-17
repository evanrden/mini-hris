# Leave (cuti, izin, sakit): the rules, how products do it, and what Mini HRIS will build

Research date: 16 Nov 2026. This is the summary. The detail and every source are in:
- `14b-leave-in-hris-products.md`: how Talenta, Gadjian, CATAPA, LinovHR, GajiHub, KantorKu and GreatDay implement leave (97 sources, mostly vendor help centres).
- `14c-leave-law-edge-cases.md`: what UU 27/2026 doesn't settle by itself: UU KIA, PP 35/36/2021, leave expiry, daily workers, UU PDP.

How sure each point is:
- **(law)** quoted from the statute;
- **(practice)** what products, courts or Hukumonline do;
- **(our choice)** a judgement for Mini HRIS.

Primary texts read in full:
- UU 27/2026: https://peraturan.bpk.go.id/Download/425330/UU%20Nomor%2027%20Tahun%202026.pdf
- UU 4/2024 (KIA): https://peraturan.bpk.go.id/Download/349268/UU%20Nomor%204%20Tahun%202024.pdf
- PP 35/2021: https://peraturan.bpk.go.id/Download/154582/PP%20Nomor%2035%20Tahun%202021.pdf
- PP 36/2021: https://peraturan.go.id/files/pp36-2021bt.pdf
- PP 68/2009: https://jdih.kemenkeu.go.id/api/download/fulltext/2009/68TAHUN2009PP.htm
- UU PDP 27/2022: https://peraturan.bpk.go.id/Download/224884/UU%20Nomor%2027%20Tahun%202022.pdf

---

## 1. Which law applies

- **UU 27/2026 Pelindungan Ketenagakerjaan, in force 28 Oct 2026 (Pasal 313) (law).**
  - It revokes UU 13/2003 and the labour part of Cipta Kerja (Pasal 311).
  - Its leave rules have **no transition period** (the transition articles, 300–309, don't mention leave).
- **Older implementing rules still apply where they don't conflict (Pasal 310) (law).** These are PP 35/2021 (working time, PKWT, daily workers) and PP 36/2021 (wages). New PPs are due by 28 Oct 2027 (Pasal 312). None on leave had been issued by 16 Nov 2026 (JDIH Kemnaker).
- **UU 4/2024 (KIA) is still in force (law).** It isn't revoked, and its maternity and paternity numbers match UU 27. It adds the paternity right to "waktu yang cukup" (enough time) when the wife or baby has complications or dies, with no number of days given (KIA Pasal 6(3)).
- **The 2027 SKB cuti bersama (signed 15 Sep 2026) still says cuti bersama "mengurangi hak cuti tahunan" (reduces annual leave) (law).** UU 27 Pasal 118(6) is higher and later and says the opposite, so **cuti bersama never reduces annual leave**. ABNR reads it the same way.

## 2. Every leave type, with the rule

"Hari kerja" = working days on the employee's schedule. Calendar days are marked.

| Type (code) | Who | How long | Pay | Source |
|---|---|---|---|---|
| **Annual leave (CT)** | everyone, incl. PKWT and probation, after **12 continuous months** | **≥ 12 working days** a year | 100% | UU 27 Ps 118(5), 123(1) (law) |
| **Long rest / istirahat panjang (CP)** | after **every 5 continuous years** | **30 calendar days** | 100% | Ps 118(2)c, (3) (law) |
| ↳ in the year it's taken | | **no annual leave that year** | | Ps 118(4) (law) |
| **Sick (S)** | everyone | as long as a doctor says | **100% for months 1–4, 75% for 5–8, 50% for 9–12, then 25%** until the employer ends employment | Ps 149(2)a, (3); "sakit menurut keterangan dokter" (elucidation) (law) |
| **Menstrual (H)** | women in pain who tell the employer | **max 2 days** per period | 100% | Ps 120, 149(2)b (law) |
| **Maternity (M)** | women | **3 months**, + **up to 3 more** with a doctor's letter for complications of mother or baby | months **1–4: 100%**, **5–6: 75%** | Ps 121(2)–(3), 123(2)–(3); KIA Ps 4–5 (law) |
| **Miscarriage (KG)** | women | **1.5 months**, or as the doctor/midwife letter says | 100% | Ps 121(4), 123(2) (law) |
| **Paternity (P)** | husbands | wife gives birth: **2 days + up to 3 more**, or as agreed. Wife miscarries: **2 days** (Ps 124), but the pay article allows **2 + up to 3** for both | 100% | Ps 124, 149(4)e; KIA Ps 6 (law) |
| **Special paid leave (CK)** | everyone | own wedding **3** · child's wedding **2** · child's circumcision **2** · child's baptism **2** · death of spouse, parent, parent-in-law, child or child-in-law **2** · death of another household member **1** | 100% | Ps 149(4) (law) |
| **Other paid absence (D)** | everyone | state duty (employer tops up if the state pays less), religious duty, registered union duty, education the employer assigns, lawful strike, employer stops the worker working | 100% | Ps 149(2)d–j (law) |
| ↳ religious duty | | paid "**hanya sekali**" (only once per employment) | | PP 36 Ps 43 (law); whether this still applies under UU 27 is unclear |
| **Unpaid leave (I / CLT)** | by agreement | — | 0% | the elucidation of Ps 118(1)b defines leave as paid "**atau tanpa menerima Upah**" (law) |
| **Absent without reason (A, alpa)** | — | — | 0% (no work, no pay, Ps 149(1)) | (law) |
| ↳ **5 working days in a row** without written proof + 2 written summons | | treated as **resignation** | | Ps 231(j), 243 (law) |
| ↳ proof deadline | | the **first day back at work** | | Ps 243(2) (law) |
| **Cuti bersama (CB)** | if the company observes it | the SKB dates | not deducted from leave; the company may still require work | Ps 118(6) (law); "dalam hal Perusahaan menerapkan" (our reading) |
| **Compensatory leave (cuti pengganti)** | only if the company offers it | from overtime hours (e.g. 2 h / 8 h = 0.25 day) | 100% | CATAPA, Talenta (practice) |

**Penalties:**
- Not giving annual leave, rest or long rest: up to **1 year prison** (Ps 282).
- Denying maternity or miscarriage leave, or religious duty: up to **4 years** (Ps 283, 284).
- No dismissal during maternity or miscarriage leave (KIA Ps 5(1)), or because of pregnancy, birth or breastfeeding (UU 27 Ps 230(1)e).

## 3. What the law leaves to company policy (PK/PP/PKB)

UU 27 Ps 118(7) and 149(5) hand these to the company. Company rules may be more generous, never less.

| Question | What the law says | What products and courts do | Mini HRIS default (our choice) |
|---|---|---|---|
| Granted at once or monthly? | "after 12 months" | all of: lump sum on the anniversary, monthly 1/month, prorated first year (Talenta, CATAPA, LinovHR). Hukumonline: monthly from day 1 is OK if it's no worse | **12 days on each work anniversary**, the strict legal minimum. Monthly accrual as a setting |
| Leave year | not set | anniversary or calendar year | **work anniversary** |
| Expiry (hangus/gugur) | Ps 232(4) assumes expiry exists ("belum gugur") | the old PP 21/1954 model: **6 months**; products: months / date / none; courts upheld company expiry rules (PHI Palu 2/2023) | **expires 12 months after granting**; carry-over cap **0 days** (setting). If HR or a manager postponed someone's leave, extend that person's expiry instead |
| Half day | — | Talenta, CATAPA, GajiHub, KantorKu: 0.5 day | **allowed for annual leave** |
| Minimum notice | — | no vendor default; examples H-7/H-14 | **none by default** (setting) |
| Doctor's letter for sick days | needed for paid sickness | an "attachment required" switch per type; no "after N days" default | **required for every sick day to be paid**, and can be uploaded up to the first day back. Without it, the day is unpaid |
| Negative balance | — | Talenta, CATAPA, GajiHub allow it | **off** |
| Cancel approved leave | — | admin or a cancellation request | the employee cancels before the start; after that, HR. The balance is refunded |
| Blackout periods (e.g. Lebaran) | allowed as scheduling, but must not make leave impossible to use | Kemnaker caps its own staff at 30% | later |
| Cutting leave as punishment for absence | **not allowed** (Hukumonline) | — | never |

## 4. Edge cases worked out

- **Probation counts as service.**
  - Ps 92(6): "Masa percobaan ... diperhitungkan sebagai masa kerja" (law).
  - Kemnaker repeated it on 13 Nov 2026 (practice).
  - → The 12-month and 5-year clocks start on the **join date**.
- **PKWT staff get annual leave too.** No exclusion in Ps 118(5); PP 35's elucidation lists "istirahat, cuti" as their rights.
  - A PKWT now runs up to 2 + 1 + 1 years (Ps 82(2)), so many staff pass 12 months (our reading, strong).
  - Unsettled: whether a gap between two contracts breaks "terus-menerus" (continuous).
- **The first long rest.**
  - The law counts "bekerja secara berturut-turut selama 5 tahun" (5 years of continuous work) and has no transition rule.
  - Our default: count all service from the join date; the right arises at each 5-year anniversary **on or after 28 Oct 2026**.
  - Example: joined 1 Dec 2021 → due 1 Dec 2026.
  - Joined 1 Mar 2021: the strict reading says the next one is due 2031; the pro-worker reading grants one now. This becomes a setting. Nobody (Kemnaker or law firms) had commented on it by 16 Nov 2026.
- **Long rest and annual leave in the same year:** that leave year gets no annual leave (Ps 118(4)).
- **Maternity counts in calendar months, date to date** (our reading). It may start before the birth (PP 36 Ps 40(5)d still says "sebelum dan sesudah melahirkan", before and after birth), as long as the total isn't shortened.
- **Daily casual workers (BHL), important for plantations:**
  - PP 35 Ps 10(4) (law): if they work **21+ days a month for 3 months in a row**, they become **permanent (PKWTT) automatically**.
  - Their rights include "istirahat, cuti" and social security (elucidation of PP 35 Ps 11(3)) (law).
  - ABNR thinks UU 27 removed separate daily agreements; that only raises the risk.
  - → **HRIS: count days worked per month and warn at the 21-day / 3-month mark.**
- **Health data is sensitive.**
  - Doctor's letters, diagnoses, pregnancy and menstrual records are "data dan informasi kesehatan", a specific category of personal data (UU PDP Ps 4(2)a) (law).
  - → Approvers see "sick, letter received, dates" only. **Don't ask for a diagnosis.**
  - → The file is stored privately, only HR can open it, and every view is logged.
  - → Retention: a retention policy is required (PP 33/2026 Ps 75, in force 16 Jan 2027). Keep the dates and pay records (wage claims have **no time limit**, UU 27 Ps 152); delete the attachment after a configurable period.

## 5. How leave reaches payroll

| Item | Rule | Source |
|---|---|---|
| **Daily wage** (unpaid days, leave payout) | monthly wage **÷ 25** (6-day week) or **÷ 21** (5-day week) | PP 36 Ps 17 (law); Gadjian uses the same (practice) |
| ↳ alternatives products offer | ÷ working days in that month, or ÷ calendar days | Talenta, Gadjian, CATAPA (practice) → setting, default ÷21/÷25 |
| Daily → monthly for severance | daily × **30** | UU 27 Ps 234(2) (law), severance only |
| Hourly wage, part-time | monthly ÷ **126** | PP 36 Ps 16 (law) |
| Hourly wage, overtime | (basic + fixed allowances) ÷ **173** | UU 27 Ps 125(5) (law) |
| **"Upah" for sick and maternity pay** | the legal definition includes allowances ("termasuk tunjangan", Ps 1 angka 36) → basic + fixed allowances at least | law + our reading |
| **Sick-pay ladder counting** | counts from the start of a **long, continuous illness**. Falling sick again with the same illness **within 4 weeks** of returning continues the count; after **4+ weeks** back at work it **restarts at 100%** | Kemnaker legal bureau (Info Hukum Vol XI No 6, Dec 2009, following the Juklak of PP 8/1981): https://jdih.kemnaker.go.id/asset/data_artikel/6_2009_3.pdf (practice, official guidance) |
| **Unused leave when someone leaves** | remaining **granted, unexpired** days × daily wage; paid for **every** kind of exit, even mangkir | UU 27 Ps 232(4), 243(3) (law); courts: "16 hari × Rp3.869.000 : 25" (PHI Palu 6/2024) |
| **Tax on that payout** | it's part of "**Uang Pesangon**" ("termasuk ... uang penggantian hak") → **final PPh 21 at the severance rates**, not the monthly TER | PP 68/2009 Ps 1 angka 4 (law) |
| Tax on a yearly leave buy-back while still employed | ordinary irregular income → added to that month's gross under TER | our reading (PMK 168/2023) |
| **THR** | unpaid leave does **not** reduce the THR of someone with ≥ 12 months' service (pro-rata applies only below 12 months) | Permenaker 6/2016 Ps 3; Hukumonline (practice) |
| **BPJS during unpaid leave** | no rule found. Hukumonline: the worker's share can't be deducted from zero pay, so membership may lapse; the employer stays liable for health care if contributions are unpaid | Hukumonline (practice) → setting: "keep paying contributions" (default on) |
| BPJS and maternity | BPJS Ketenagakerjaan has no maternity cash benefit; the employer pays the wage; BPJS Kesehatan covers the delivery | general knowledge, not checked against a source |

## 6. What every product does (the must-haves)

From `14b`: all seven products share these:
1. HR-configurable leave types: annual (with balance), sick, izin, special paid leave, unpaid.
2. A balance per employee per type, shown before applying.
3. The balance is deducted on approval.
4. A request form: type, dates, reason, attachment.
5. Approval by the **direct manager (atasan langsung)**, with HR able to act. Multi-level is common (Gadjian: up to 4 levels + HR).
6. Statuses: pending → approved / rejected / cancelled.
7. Notifications.
8. HR can file leave for someone and adjust balances, with a note.
9. **Approved leave shows in attendance** (not "A") and **unpaid leave reaches payroll**.
10. Expiry and carry-over settings.
11. Leave paid out on exit.
12. Exports of requests and balances.

## 7. Mini HRIS build plan

**Step 5a: leave (this step)**
- **Tables:**
  - `leave_types`: code, name, paid %, needs a balance?, unit (working or calendar days), max days, attachment needed?, gender limit, half-day allowed?;
  - `leave_requests`: employee, type, start, end, half day, **days counted** (stored), reason, attachment path, status, decided by, decided at, note;
  - `leave_balance_entries`: a **ledger**, not one number: grant, use, refund, adjust, expire, each with a date and a note.
- **Types:** seeded from the table in §2 with the legal numbers.
- **Who approves:** add `manager_id` to employees. The **manager or HR** approves; viewers only look. One level now, more levels later.
- **Day counting:** working days skip weekends **and holidays/cuti bersama** (reusing `WorkTime`). Long rest, maternity and miscarriage use calendar days.
- **Checks:**
  - no overlap with another request;
  - no more than the balance;
  - annual leave only after 12 months (shown as "available from 3 Mar 2027");
  - maternity and miscarriage limited by gender;
  - sick days need a letter to be paid, and it can be added up to the first day back.
- **Balances:**
  - granted on each work anniversary by a daily command (the 12 days, and long rest every 5 years);
  - they expire after 12 months;
  - "balance on day X" is always the sum of the ledger, which is exactly what a final payout needs.
- **Into attendance and the recap:** new codes **C** (leave), **S** (sick), **I** (permitted/unpaid), **CB** (cuti bersama). A day with approved leave is never "A".
- **Warnings for HR:**
  - **3 working days absent in a row** (warning);
  - **5 in a row** (the Ps 243 resignation trigger);
  - each one: "send the written summons".
- **Privacy:**
  - attachments in private storage, only the requester and HR can open them;
  - viewers never see the reason or attachment for sick, menstrual or maternity leave;
  - no diagnosis field.

**Later (payroll step):** the daily-wage setting (÷21/÷25), the sick-pay ladder, maternity at 75%, the leave payout with final tax, and the BPJS setting.

**Later (other steps):** multi-level approval, an employee self-service login, cuti pengganti from overtime, blackout periods, the BHL 21-day counter, monthly accrual, carry-over caps.

## 8. Questions for the company setup (stored as settings)

1. The first long rest: strict (anniversaries from 28 Oct 2026) or pro-worker (also grant one for an anniversary that fell before the law).
2. Expiry: 6 or 12 months, or none. Carry-over cap.
3. Whether to observe cuti bersama.
4. Doctor's letter: needed from day 1 or day 2.
5. Daily-wage divisor: ÷21/÷25, working days in the month, or calendar days.
6. Religious-duty leave: once per employment, or each time.
7. Extra paternity days "sesuai kesepakatan" (as agreed), and KIA's "waktu yang cukup".

## 9. Decisions after code review 5 (Nov 2026)

How the build settles cases the law doesn't spell out. Each one has a test in `LeaveReview5BalanceFixesTest`.

- **"That year" in Ps 118(4) is the long rest's leave year.** Taking long rest forfeits what is left of the annual grant from the same anniversary. Older years' unexpired days and days HR added by hand are kept.
- **Days given back in a long-rest year stay forfeited.** Cancelling annual leave taken earlier that year, or a new holiday inside it, can't make annual leave bookable again. The forfeit belongs to the long rest, so cancelling the long rest frees everything.
- **Leave follows the employment dates.** Correcting the join date moves each grant to its new anniversary (year 3 stays year 3, with what was taken from it). A change that would remove a grant already used is refused until that leave is cancelled. The join date and last working day must also cover leave that is approved or waiting, so no days after leaving stay charged (the Ps 232(4) payout).
- **Holidays added or removed later recount the leave over that day.** Waiting requests get the new number, approved ones take or give back the difference, and a request left with no working days is cancelled. If a removed holiday needs more days than are left, the leave is kept as it was and HR is told. Approval always charges the days as counted on that moment.
- **Leave that never expires (`HRIS_LEAVE_EXPIRY_MONTHS=0`) is not back-filled.** Someone's first grant is the latest year only; older days come in as an opening balance through Correct. After that, no year is skipped.
- **Grants don't depend on a scheduler.** `hris:grant-leave` runs at 00:30 when the scheduler runs (on a server: cron `* * * * * php artisan schedule:run`). Without it, the first visit to the leave page each day does the same, and filing or approving checks that employee first.
- **A correction can't take away days that waiting requests need.** HR is told how many days they can take away at most.
