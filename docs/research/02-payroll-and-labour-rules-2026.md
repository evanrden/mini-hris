# Indonesian Payroll & Employment Rules for a Mini HRIS (state as of 10 Nov 2026)

> Scope: what a Laravel payroll/HR engine needs to compute. Each section gives the numbers, the formula, the regulation, and sources ([n] → list at the end).
> Legend: ✅ checked against the primary text (regulation PDF or official site) · 🟡 secondary source only (press/consultant) · ⚠️ not verified for 2026 / changing.

---

## 0. BIG CHANGES IN 2025–2026 (read first)

| # | Change | Effective | Impact on engine |
|---|---|---|---|
| 1 | **UU 27/2026 tentang Pelindungan Ketenagakerjaan** **revokes UU 13/2003** and the labour cluster of UU 6/2023 (Cipta Kerja), Pasal 80a/81 ✅ [1][2] | **28 Oct 2026**, in force on promulgation (Pasal 313) ✅ | Basis for leave, overtime, PKWT and severance moves to the new UU. Old implementing rules (PP 35/2021, PP 36/2021 jo. PP 51/2023, Permenaker 6/2016…) **stay in force as far as they don't conflict** (Pasal 310). New PPs are due within 1 year (Pasal 312) ✅ |
| 2 | Under UU 27/2026, **cuti bersama no longer reduces annual leave** (Pasal 118(6)) ✅ [1] | 28 Oct 2026 | Stop deducting cuti bersama from the 12-day quota from 28 Oct 2026. (SKB 2026 still says it does, but the UU overrides it.) Remaining 2026 cuti bersama: 24 Dec |
| 3 | **PKWT max = 2 yrs + 2 extensions × 1 yr = 4 yrs** (Pasal 82(2)). Extension notice ≥7 days before expiry; contract must be registered within 3 working days; no probation (Pasal 82–87) ✅ [1][3] | 28 Oct 2026 | Contract validation rules, alerts |
| 4 | **Long leave (istirahat panjang) of 30 calendar days after every 5 continuous years** is now a statutory minimum. No annual leave in the year it's taken (Pasal 118(2)c, (4)) ✅ [1] | 28 Oct 2026 | New leave type + accrual job |
| 5 | **JP wage cap Rp 11,086,300** (was Rp 10,547,400) ✅ [6] | 1 Mar 2026 | Cap table keyed by effective date |
| 6 | **JKP contribution cut 0.46% → 0.36%**, now 0.22% from the government + 0.14% re-allocated from JKK. JKM is no longer re-allocated (PP 6/2025) ✅ [8][9] | Feb 2025 | No cost to employer/employee. Don't post it as a payroll deduction |
| 7 | **PPh 21 DTP 2026** (PMK 105/2025): the government bears the tax for employees in 5 sectors (footwear, textile/apparel, furniture, leather, tourism; 133 KLU codes) with regular gross ≤ Rp 10 jt/month (judged on Jan 2026 or the first month worked). Employee must have an NPWP or validated NIK. The tax amount is paid **in cash to the employee** (Jan–Dec 2026) ✅ [12] | Jan 2026 | Flag per company (KLU) + per employee eligibility; show "PPh 21 DTP" as a payslip allowance |
| 8 | **JKK 50% discount** for labour-intensive industries (PP 7/2025, extended by PP 36/2025) ran **Feb 2025 – Jan 2026 only** 🟡 [9][10] | expired | Optional historical rule. ⚠️ No 2026 extension found for wage-earner (PU) members. The 2026 discount (PP 50/2025) is for BPU (non-wage) members only |
| 9 | **PP 33/2026** (UU PDP implementing regulation), promulgated 16 Jul 2026 🟡 [22][23] | **16 Jan 2027** | DPO, DPIA, breach-notification procedures (see §7) |
| 10 | UMP 2027 will use the **new UU 27/2026 formula** (KHL or growth+inflation × index 0.5–1.0) 🟡 [19] | for 2027 | ⚠️ UMP 2027 not yet set as of 10 Nov 2026 |

---

## 1. PPh 21 (employee income tax): TER method

**Regulations:** UU PPh Pasal 17 as amended by **UU 7/2021 (HPP)**; **PP 58/2023** (rates/TER); **PMK 168/2023** (procedures); PTKP under **PMK 101/PMK.010/2016**; NIK as NPWP under PMK 112/2022 jo. **PMK 136/2023**. The withholding method itself has not changed for 2025–2026. The 2026 change is the DTP incentive (PMK 105/2025) ✅ [11][12][13][14][15].

### 1.1 PTKP (annual) ✅ [14][15]
| Component | Amount |
|---|---|
| Taxpayer | Rp 54,000,000 |
| Married (K) | + Rp 4,500,000 |
| Each dependent (max 3) | + Rp 4,500,000 |
| Wife's income combined (K/I) | + Rp 54,000,000 (rarely used by employers) |

TK/0 54.0 jt · TK/1 58.5 · TK/2 63.0 · TK/3 67.5 · K/0 58.5 · K/1 63.0 · K/2 67.5 · K/3 72.0 jt.
Use the status as of **1 January** of the tax year (PMK 168 practice).

### 1.2 TER category ↔ PTKP status (PP 58/2023 Pasal 3(4)) ✅ [13]
| TER | PTKP statuses |
|---|---|
| **A** | TK/0, TK/1, K/0 |
| **B** | TK/2, TK/3, K/1, K/2 |
| **C** | K/3 |

There is also a **daily TER** (Lampiran D) for non-permanent / daily workers, plus 0%/0.5% bands. It is not tabulated here.

### 1.3 Monthly TER tables (PP 58/2023 Lampiran A–C)
Read each row as gross monthly income **> previous bound and ≤ "up to"** → rate. These were transcribed from the official Lampiran PDF on pajak.go.id [13]. Its text layer is noisy OCR, so a few cells were reconciled by hand. ⚠️ **Spot-check against the PDF before seeding the DB.**

**TER A** (44 bands): up to 5.40 jt 0% · 5.65 jt 0.25% · 5.95 0.5% · 6.30 0.75% · 6.75 1% · 7.50 1.25% · 8.55 1.5% · 9.65 1.75% · 10.05 2% · 10.35 2.25% · 10.70 2.5% · 11.05 3% · 11.60 3.5% · 12.50 4% · 13.75 5% · 15.10 6% · 16.95 7% · 19.75 8% · 24.15 9% · 26.45 10% · 28.00 11% · 30.05 12% · 32.40 13% · 35.40 14% · 39.10 15% · 43.85 16% · 47.80 17% · 51.40 18% · 56.30 19% · 62.20 20% · 68.60 21% · 77.50 22% · 89.00 23% · 103 jt 24% · 125 25% · 157 26% · 206 27% · 337 28% · 454 29% · 550 30% · 695 31% · 910 32% · 1.4 M 33% · >1.4 M 34%.

**TER B** (40 bands): up to 6.20 jt 0% · 6.50 0.25% · 6.85 0.5% · 7.30 0.75% · 9.20 1% · 10.75 1.5% · 11.25 2% · 11.60 2.5% · 12.60 3% · 13.60 4% · 14.95 5% · 16.40 6% · 18.45 7% · 21.85 8% · 26.00 9% · 27.70 10% · 29.35 11% · 31.45 12% · 33.95 13% · 37.10 14% · 41.10 15% · 45.80 16% · 49.50 17% · 53.80 18% · 58.50 19% · 64.00 20% · 71.00 21% · 80.00 22% · 93.00 23% · 109 jt 24% · 129 25% · 163 26% · 211 27% · 374 28% · 459 29% · 555 30% · 704 31% · 957 32% · 1.405 M 33% · >1.405 M 34%.

**TER C** (41 bands): up to 6.60 jt 0% · 6.95 0.25% · 7.35 0.5% · 7.80 0.75% · 8.85 1% · 9.80 1.25% · 10.95 1.5% · 11.20 1.75% · 12.05 2% · 12.95 3% · 14.15 4% · 15.55 5% · 17.05 6% · 19.50 7% · 22.70 8% · 26.60 9% · 28.10 10% · 30.10 11% · 32.60 12% · 35.40 13% · 38.90 14% · 43.00 15% · 47.40 16% · 51.20 17% · 55.80 18% · 60.40 19% · 66.70 20% · 74.50 21% · 83.20 22% · 95.60 23% · 110 jt 24% · 134 25% · 169 26% · 221 27% · 390 28% · 463 29% · 561 30% · 709 31% · 965 32% · 1.419 M 33% · >1.419 M 34%.

### 1.4 Monthly withholding, Jan–Nov (permanent employee) ✅ [11][16]
`PPh21_month = TER(category, gross_month) × gross_month`

- No PTKP, biaya jabatan or pension deduction in these months.
- **gross_month** = everything paid in that month (PMK 168 Pasal 5(3)) ✅ [16]:
  - salary, all allowances, **overtime**
  - irregular pay: **bonus, THR**, tantiem
  - employer-paid **JKK + JKM** premiums
  - employer-paid **BPJS Kesehatan (4%)** contribution
  - employer-paid private health/life insurance premiums
- **Excluded from income** (PMK 168 Pasal 7): employer-paid **JHT (3.7%) and JP (2%)** contributions, because they go to BPJS TK / a pension fund ✅ [16]
- Employee-paid amounts are **not deducted monthly**. JHT 2% + JP 1% are deducted only in the annual calculation. The employee's BPJS Kes 1% is **not** deductible.

### 1.5 Final tax period (December, or the month employment ends) ✅ [11][16]
```
bruto_year      = Σ gross Jan–Dec
biaya_jabatan   = min(5% × bruto_year, 6,000,000)   // = 500,000/month max; pro-rata months for partial year
iuran_pensiun   = Σ employee JHT 2% + JP 1% (+ DPLK paid via employer)
zakat           = Σ zakat/compulsory religious donation paid via employer (if any)
neto            = bruto_year − biaya_jabatan − iuran_pensiun − zakat
PKP             = floor_to_1000(neto − PTKP)
PPh_year        = progressive(PKP)
PPh_December    = PPh_year − Σ PPh withheld Jan–Nov    // can be negative → refund/overpayment handling
```
**Progressive rates, UU HPP Pasal 17(1)a** ✅ [15]: ≤ 60 jt **5%** · 60–250 jt **15%** · 250–500 jt **25%** · 500 jt–5 M **30%** · > 5 M **35%**.

- Employee **leaves mid-year**: the exit month is the "masa pajak terakhir", calculated the same way using actual months.
- Employee **joins mid-year**: annualise only if they were not a resident taxpayer from the start of the year (PMK 168 Lampiran I.2) ✅ [16]

### 1.6 NPWP / NIK ✅🟡 [17][18]
- **NIK = NPWP** for resident individuals (PMK 112/2022 jo. 136/2023; fully live since 1 Jul 2024).
- If the employee has **no NPWP**, withholding is **20% higher** (UU PPh Pasal 21(5a)), i.e. `tax × 120%`.
- DJP: if the NIK is **validated in the DJP system**, the higher rate does **not** apply.
- Store NIK (16 digits), NPWP-16, a NIK-validated flag, the company **NITKU**, and the PTKP status.
- Bukti potong is filed via e-Bupot in **Coretax** (form BPA1 for permanent staff) ⚠️ exact 2026 filing specs not researched in depth.

### 1.7 Worked example (TK/0, Jakarta, office worker, 2026)
Assumptions:
- basic + fixed allowance = **Rp 12,000,000**/month, no bonus
- JKK 0.24% (very low risk)
- the JP cap changes in March

Monthly gross for TER:

| Item | Rp |
|---|---|
| Salary | 12,000,000 |
| JKK employer 0.24% | 28,800 |
| JKM employer 0.30% | 36,000 |
| BPJS Kes employer 4% (cap 12 jt) | 480,000 |
| **Gross (TER base)** | **12,544,800** |

TER A for > 12.5 jt and ≤ 13.75 jt is 5%, so **PPh 21/month = Rp 627,240**. Jan–Nov total = **6,899,640**.

December:
| Step | Rp |
|---|---|
| Bruto setahun 12 × 12,544,800 | 150,537,600 |
| − Biaya jabatan (5% = 7.53 jt → cap) | 6,000,000 |
| − JHT employee 2% × 12 jt × 12 | 2,880,000 |
| − JP employee 1%: Jan–Feb on 10,547,400 cap (105,474 × 2) + Mar–Dec on 11,086,300 cap (110,863 × 10) | 1,319,578 |
| Neto | 140,338,022 |
| − PTKP TK/0 | 54,000,000 |
| PKP (rounded down to 1,000) | 86,338,000 |
| PPh setahun: 5% × 60 jt + 15% × 26,338,000 | 3,000,000 + 3,950,700 = **6,950,700** |
| **PPh 21 December** = 6,950,700 − 6,899,640 | **51,060** |

Employee deductions per month (Mar–Dec):

| Deduction | Rp |
|---|---|
| BPJS Kes 1% | 120,000 |
| JHT 2% | 240,000 |
| JP 1% | 110,863 |
| PPh 21 | 627,240 |
| **Net pay** | **10,901,897** |

Engine numbers were computed in Python. The method matches the official PMK 168 example: Tuan A, K/0, Lampiran I.1 [16].

---

## 2. Social security (BPJS)

### 2.1 BPJS Kesehatan (JKN), wage earners (PPU) ✅ [20][21]
- **5% of monthly wage: employer 4%, employee 1%.** Regulation: Perpres 82/2018 jo. **Perpres 64/2020** jo. Perpres 59/2024.
- Base = basic salary + fixed allowances.
- **Cap Rp 12,000,000** (so contributions top out at 480,000 employer + 120,000 employee).
- Floor = applicable UMP/UMK.
- Extra family members beyond the core 5 (spouse + 3 children): +1%/person, paid by the employee.
- Still unchanged as of Oct 2026 🟡 [21]

### 2.2 BPJS Ketenagakerjaan (wage earners)
| Program | Employer | Employee | Base / cap | Regulation |
|---|---|---|---|---|
| **JHT** | **3.7%** | **2%** | monthly wage, **no cap** | PP 46/2015 jo. 60/2015 ✅ [7] |
| **JKK** | **0.24% / 0.54% / 0.89% / 1.27% / 1.74%** (very low → very high risk) | 0 | monthly wage, no cap | PP 44/2015 Pasal 16 (jo. PP 82/2019, PP 6/2025) ✅ [5][7] |
| **JKM** | **0.30%** | 0 | monthly wage | PP 44/2015 Pasal 18 ✅ [5] |
| **JP** | **2%** | **1%** | **cap Rp 11,086,300 from 1 Mar 2026** (Rp 10,547,400 until Feb 2026). Cap formula: previous cap × (1 + GDP growth); 2025 GDP 5.11% | PP 45/2015 Pasal 28–29 ✅ [6] |
| **JKP** | 0 | 0 | 0.36% funded by government 0.22% + 0.14% re-allocated from JKK | PP 37/2021 jo. **PP 6/2025**; Permenaker 3/2025 ✅ [8][9] |

- 2026 JP benefit range: min Rp 411,400, max Rp 4,932,300/month (from 1 Feb 2026) ✅ [6]
- JP membership stops at retirement age (57 in 2019, +1 year every 3 years → **59 from 2025**, will be 60 in 2028). ⚠️ Confirm the age mapping before using it to stop JP deductions.
- Tax treatment: JKK, JKM and BPJS Kes employer shares are added to PPh 21 gross. JHT and JP employer shares are not (see 1.4).

---

## 3. Overtime (upah kerja lembur)

**Regulations:** **UU 27/2026 Pasal 116 & 125** (from 28 Oct 2026) ✅ [1]; **PP 35/2021 Pasal 26–33** (still applies where consistent) ✅ [4].

- **Hourly wage = 1/173 × monthly wage.**
  - UU 27/2026 Pasal 116(3) and 125(5): wage = **basic + fixed allowances** ÷ 173.
  - PP 35/2021 Pasal 32(4): if basic + fixed < 75% of total wage, the base = 75% of total wage. ⚠️ The new UU doesn't repeat this rule. Implement it as a config flag until a new PP is issued.
- Daily-paid workers: monthly wage = daily × 25 (6-day week) or × 21 (5-day week) (PP 35 Pasal 33) ✅
- **Limits:** max **4 h/day and 18 h/week** on workdays (UU 27/2026 Pasal 116(1)c; PP 35 Pasal 26).
  - Requires the employee's consent **and** a written/digital order.
  - Keep an overtime register.
  - For ≥ 4 h of overtime, provide food and drink of ≥ 1,400 kcal, not replaceable by cash (PP 35 Pasal 29).
- **Multipliers (× hourly wage):**

| Situation | Hours → multiplier |
|---|---|
| Workday (any schedule) | 1st hour **1.5×**; each further hour **2×** |
| Rest day / public holiday, **6-day week** | hours 1–7 **2×**; 8th **3×**; 9th–11th **4×** |
| Public holiday on the **shortest workday** (6-day week) | hours 1–5 **2×**; 6th **3×**; 7th–9th **4×** |
| Rest day / public holiday, **5-day week** | hours 1–8 **2×**; 9th **3×**; 10th–12th **4×** |

- Example: 12 jt/month, 3 h overtime on a workday: (1.5 + 2 + 2) × 12,000,000/173 = 5.5 × 69,364.16 = **Rp 381,503**.
- Employees in certain positions (thinker/planner/controller roles with fixed working hours, PP 35 Pasal 27) may be excluded from overtime pay. This is a per-employee flag.

---

## 4. THR Keagamaan (religious holiday allowance)

**Regulation:** **Permenaker 6/2016** ✅ [24]. Annual Menaker circular; 2026: **SE M/3/HK.04.00/III/2026** ✅ [25]. Listed as a wage-policy element in UU 27/2026 Pasal 134(4)d ✅ [1].

- **Eligibility:** ≥ **1 month** continuous service, both **PKWT and PKWTT** (Pasal 2).
- **Amount** (Pasal 3):
  - ≥ 12 months: **1 × monthly wage**
  - 1 to < 12 months: **months of service ÷ 12 × monthly wage**
- **Monthly wage** = clean wage (no allowances) **or** basic + fixed allowances.
- Daily freelancers: average of the last 12 months, or the average monthly wage over their service if < 12 months.
- If the PK/PP/PKB or established practice gives more, pay the higher amount (Pasal 4).
- **Timing:** once a year per the employee's own religious holiday. Pay **at least 7 days before** the holiday (Pasal 5(4)), in rupiah.
  - 2026 circular: **pay in full, no instalments** ✅ [25]
  - Idulfitri 2026 = 21–22 Mar, so the deadline was ~14 Mar 2026.
- **Terminations:** a PKWTT employee dismissed within **30 days before** the holiday is still entitled. A PKWT that ended before the holiday is not (Pasal 7).
- **Late payment:** fine of **5% of total THR** owed, and the THR is still due (Pasal 10).
- **Tax:** THR is irregular income. Add it to gross in the month paid, so the TER bracket jumps that month (PMK 168) ✅ [16]
- Engine note: decide and document how "masa kerja in months" is counted (full calendar months vs. day-based). The regulation doesn't specify ⚠️

---

## 5. Leave and paid absence

**From 28 Oct 2026: UU 27/2026 Pasal 118–125 & 149** ✅ [1]. Before that: UU 13/2003 jo. UU 6/2023 + UU 4/2024 (KIA).

> `14-leave-rules-and-design.md` (16 Nov 2026) replaces the detail here. It was checked line by line against the statute. Two corrections: a wife's miscarriage is paid as 2 days + up to 3 more (Pasal 149(4)e), and 5 working days absent in a row without written proof can end the job as a resignation (Pasal 231(j), 243).

| Type | Entitlement | Pay | Article |
|---|---|---|---|
| Annual leave | **≥ 12 working days** after **12 months continuous** service | full | 118(5), 123(1) |
| Cuti bersama | set by the government (SKB) | – | 118(6): **does not reduce annual leave** (new) |
| Long leave (istirahat panjang) | **30 calendar days** after every **5 continuous years**; no annual leave that year | full | 118(2)c, (3), (4) — **new statutory minimum** |
| Weekly rest | 1 day (6-day week) / 2 days (5-day week); ≥ 30-min break after 4 h | full | 118(2) |
| Menstrual sick leave | up to **2 days** if in pain and the employer is notified | full | 120, 149(2)b |
| Maternity | **≥ 3 months**, plus up to **3 more months** for special conditions (mother's/child's health, doctor's letter) | months 1–3 & 4: **100%**; months 5–6: **75%** | 121, 123 (aligned with UU KIA 4/2024) |
| Miscarriage | **1.5 months** or per the doctor/midwife letter | full | 121(4), 123(2) |
| Paternity (wife gives birth) | **2 days + up to 3 more** (or by agreement); wife's miscarriage: 2 days | paid | 124, 149(4)e |
| Own marriage | **3 days** | paid | 149(4)a |
| Child's marriage / circumcision / baptism | **2 days** each | paid | 149(4)b–d |
| Death of spouse, parent/in-law, child or child-in-law | **2 days** | paid | 149(4)f |
| Death of another household member | **1 day** | paid | 149(4)g |
| Sick (doctor's letter) | as needed | **months 1–4: 100%; 5–8: 75%; 9–12: 50%; after that 25%** until the employer terminates | 149(3) |
| Others paid: state duty, religious duty, union duty, employer-assigned education, lawful strike, employer prevents work | – | paid | 149(2) |
| Lactation | opportunity + facilities during working hours | – | 122 |

**2026 public holidays (SKB 3 Menteri 1497/2/5 of 2025):** 17 days ✅ [26]
- 1 Jan; 16 Jan (Isra Mikraj); 17 Feb (Imlek); 19 Mar (Nyepi); **21–22 Mar (Idulfitri)**; 3 Apr (Good Friday); 5 Apr (Easter)
- 1 May; 14 May (Ascension); 27 May (Iduladha); 31 May (Waisak); 1 Jun (Pancasila); 16 Jun (1 Muharam)
- 17 Aug; 25 Aug (Maulid); 25 Dec

**Cuti bersama 2026 (8 days):** 16 Feb; 18 Mar; 20, 23, 24 Mar; 15 May; 28 May; **24 Dec** ✅ [26]
- The SKB says cuti bersama "reduces annual leave". That is superseded for private employers from 28 Oct 2026 by UU 27/2026 Pasal 118(6). Practically, only **24 Dec 2026** is affected.
- Model holidays and cuti bersama as yearly seeded tables. The 2027 SKB is already published [26b].

---

## 6. Working time, contracts, minimum wage

### 6.1 Working hours ✅ [1][4]
- **40 h/week:** 7 h × 6 days or 8 h × 5 days (UU 27/2026 Pasal 115(2); same as PP 35/2021 Pasal 21).
- Some sectors are exempt (rules to follow in a PP).
- Hours worked beyond these are overtime (§3).

### 6.2 Contract types
- **PKWTT** (permanent): probation up to 3 months allowed.
- **PKWT** (fixed-term), from 28 Oct 2026 (UU 27/2026 Pasal 82–90) ✅ [1]:
  - based on a time period **or** completion of specific work
  - **max 2 yrs + 2 extensions of ≤ 1 yr each (4 yrs total)**; extension notice ≥ 7 days before expiry
  - written, in Indonesian (Latin script); otherwise it becomes PKWTT by law
  - **no probation** — any probation clause is void and the period counts as service
  - registered with the government within **3 working days**
  - only for non-permanent kinds of work
  - before this change the limit was 5 years total (PP 35/2021 Pasal 8; MK 168/PUU-XXI/2023) 🟡 [3]
- **Early termination of a PKWT:** the party who ends it pays damages equal to the wages for the remaining contract term (Pasal 90) ✅
- Engine: keep contract history, extension count, start/end dates, a registration flag, and expiry alerts. Contracts signed under the old 5-year rule: ⚠️ no specific transitional article for PKWT was found. Treat as existing-until-expiry and flag them for legal review.

### 6.3 PKWT compensation money (uang kompensasi)
- Still mandatory at PKWT end (UU 27/2026 Pasal 88). Amount "according to length of service", details to follow in a PP ✅ [1]
- Until a new PP exists, use **PP 35/2021 Pasal 15–16** ✅ [4]:
  - Eligible after ≥ 1 month continuous service. Not for foreign workers.
  - If extended, paid at the end of each term.
  - **12 months: 1 × monthly wage.** Any other length: **months ÷ 12 × monthly wage** (also for > 12 months).
  - Base = basic + fixed allowances; or clean wage; or basic only if pay is basic + variable allowances.
  - Example: an 18-month PKWT → 18/12 = **1.5 × wage**.
  - Micro/small businesses: by agreement.

### 6.4 Severance under UU 27/2026 Pasal 232–234 (for reference) ✅ [1]
- **Uang pesangon (minimum):** < 1 yr service 1 month; then +1 month per year of service, up to **9 months at ≥ 8 yrs**.
- **UPMK (long-service pay):**

| Years of service | Months |
|---|---|
| 3–<6 | 2 |
| 6–<9 | 3 |
| 9–<12 | 4 |
| 12–<15 | 5 |
| 15–<18 | 6 |
| 18–<21 | 7 |
| 21–<24 | 8 |
| ≥ 24 | 10 |

- **UPH (compensation of rights):** untaken annual leave not yet expired, travel home, other items per PK/PP/PKB.
- Base = basic + fixed allowances.
- Multipliers depend on the dismissal reason, ranging **1× to 2×**. Press reports that the 0.5× multiplier was removed 🟡 [27]. A severance reserve fund is required (Bab "Dana Cadangan Pesangon") ✅ [1]
- Uang pisah: at least 1 month if the company hasn't set an amount (Pasal 233).

### 6.5 Minimum wage
- **UMP DKI Jakarta 2026 = Rp 5,729,876**/month, up 6.17% from Rp 5,396,761. Set by Kepgub DKI 1142/2025 under PP 49/2025; effective 1 Jan 2026 ✅ [28][29]
- Under UU 27/2026 Pasal 140:
  - The minimum wage applies to workers with **< 1 year** of service. Above that, use the wage structure/scale.
  - It covers the clean wage or basic + fixed allowances. If pay is basic + variable allowances, **basic ≥ UM**.
- **Basic ≥ 75% of (basic + fixed allowances)** (Pasal 150).
- Micro/small businesses: agreed wage **≥ 50% of the minimum wage** (Pasal 144) ✅ [1]
- Engine: validate wage ≥ regional minimum (UMP/UMK/UMSK, by effective date and region). Jakarta also has 2026 sectoral minimums 🟡 [29]

---

## 7. Data protection: UU PDP 27/2022 (+ PP 33/2026)

**Status:**
- UU PDP has been **fully binding since 17 Oct 2024** (end of the 2-year transition).
- **PP 33/2026** (225 articles, LN 2026/88) **takes effect 16 Jan 2027** 🟡 [22][23]
- Administrative sanctions are imposed by the "Lembaga" (PDP authority) ✅ [30]

Obligations relevant to HR data (UU PDP articles ✅ [30]):

| Area | Rule | HRIS implementation |
|---|---|---|
| **Specific (sensitive) data** | Pasal 4(2): **health data, biometrics, genetics, criminal records, children's data, personal financial data** | Medical certificates, BPJS/health info, fingerprint/face attendance, SKCK, dependants' data and bank/salary data are *specific* data: encrypt, use least-privilege roles, audit-log access |
| Lawful basis | Pasal 20: consent, contract, legal obligation, vital interest, public task, legitimate interest | Payroll/BPJS/tax processing = legal obligation/contract. Biometrics and optional data need explicit consent records |
| Purpose limitation & transparency | Pasal 16, 27–28 | Privacy notice for employees and job applicants |
| Data-subject rights | access/correction/deletion/withdrawal; controller must act within **3 × 24 hours** (e.g. Pasal 30, 32, 40, 41) | Self-service profile view/export, correction-request workflow with an SLA timer |
| DPIA | Pasal 34: required for high-risk processing (incl. specific data, large scale, automated decisions, monitoring) | DPIA for biometric attendance, employee monitoring and any automated scoring |
| Security & retention | Pasal 35–39, 43–44: protect, and delete/destroy once the retention period ends | Configurable retention per document type (tax records: 10 yrs under KUP practice ⚠️), purge job |
| **Breach notification** | Pasal 46: written notice to **data subjects and the Lembaga within 3 × 24 hours** (also PP 33/2026 Pasal 114) | Incident log + notification template |
| DPO | Pasal 53: appoint a DPO for large-scale/systematic monitoring or specific data. MK 151/PUU-XXII/2024 reads the conditions as "and/or" 🟡 [22] | Settings field + contact on the privacy notice |
| Processors / cross-border | Pasal 51–52, 56 | DPA with payroll/SaaS vendors; cross-border transfer only with adequate protection (cloud region) |
| Sanctions | Pasal 57: warning, suspension, deletion, **fine up to 2% of annual revenue**; criminal penalties Pasal 67–68 | – |

---

## 8. What the payroll engine must compute (checklist)

**Master data**
- [ ] Employee identity:
  - NIK (16 digits), NPWP-16 / NIK-validated flag
  - PTKP status (TK/K + dependents 0–3) as of 1 Jan → TER category A/B/C
  - religion (THR date), gender (menstrual/maternity leave)
- [ ] Employment:
  - PKWT/PKWTT, contract start/end, extension count (≤ 2, total ≤ 4 yrs from 28 Oct 2026), registration date
  - join date, service months
- [ ] Wage components tagged as **basic / fixed allowance / variable allowance / irregular**. These drive the overtime base, THR base, PKWT compensation and severance base.
- [ ] Company settings:
  - work pattern (5- or 6-day week), JKK risk class
  - region → UMP/UMK
  - KLU code (PPh 21 DTP eligibility), NITKU

**Monthly payroll run**
- [ ] Validate pay vs. regional minimum wage (DKI 2026: 5,729,876) and basic ≥ 75% of basic + fixed.
- [ ] Overtime: hours per day type × multiplier table × (basic + fixed)/173. Enforce 4 h/day and 18 h/week; 75%-of-total floor as a flag.
- [ ] Unpaid leave / absence deductions, and the sick-pay ladder (100/75/50/25%).
- [ ] BPJS Kesehatan: 4% employer / 1% employee on min(wage, 12,000,000), max(UMP) floor.
- [ ] BPJS TK:
  - JHT 3.7%/2% (no cap)
  - JKK by risk class (0.24–1.74%)
  - JKM 0.30%
  - JP 2%/1% on min(wage, cap by effective date: 10,547,400 → **11,086,300 from Mar 2026**)
  - JKP: no charge
- [ ] PPh 21 gross = all cash pay + overtime + irregular (THR/bonus) + JKK + JKM + BPJS Kes employer 4% (+ employer-paid insurance premiums).
- [ ] Jan–Nov: `TER(category, gross) × gross`; × 120% if no valid NPWP/NIK.
- [ ] PPh 21 DTP (2026, eligible sector, regular gross ≤ 10 jt): compute the tax, then pay it back in cash as a "PPh 21 DTP" line.
- [ ] December / exit month: annual recalculation (biaya jabatan 5% max 6 jt, pro-rated; minus employee JHT + JP + zakat; minus PTKP; round PKP down to 1,000; HPP brackets), then subtract YTD withholding. Handle overpayments.
- [ ] Net pay = gross cash − employee BPJS (1% + 2% + 1%) − PPh 21 (+ DTP refund) − other deductions.
- [ ] Outputs: payslip, BPJS reports, e-Bupot/Coretax BPA1 data (annual 1721-A1), audit trail.

**Event-based**
- [ ] THR: ≥ 1 month service; ≥ 12 months → 1× wage, else months/12 × wage; due H-7, no instalments; 5% late fine; PKWTT dismissed within 30 days before the holiday still entitled.
- [ ] PKWT end: compensation = months/12 × (basic + fixed), each term.
- [ ] Termination: pesangon/UPMK/UPH per UU 27/2026 Pasal 232 × reason multiplier; payout of untaken leave.

**Leave & calendar**
- [ ] Annual leave 12 days after 12 months; **from 28 Oct 2026 do not deduct cuti bersama**.
- [ ] 30-day long leave every 5 years.
- [ ] Maternity 3 + 3 months (100/100/100/100/75/75); paternity 2 + 3 days; special paid leave days per Pasal 149(4); menstrual leave ≤ 2 days.
- [ ] Seed holidays and cuti bersama per year from the SKB.

**PDP**
- [ ] Classify fields as specific data; encrypt them; role-based access + access log.
- [ ] Consent records (biometrics); retention schedule + purge.
- [ ] Data-subject request workflow (3 × 24 h); breach-notification log (3 × 24 h); DPO setting.

---

## 9. Not verified / open items for 2026
1. ⚠️ **Implementing PPs for UU 27/2026** aren't issued yet (due by 28 Oct 2027). Until then it's unclear whether the PP 35/2021 "75% of total wage" overtime floor, the PKWT transitional treatment, and the compensation formula carry over unchanged.
2. ⚠️ TER table cells came from noisy OCR of the official PDF and were reconciled by hand. Verify every band against the Lampiran PP 58/2023 PDF [13] before production.
3. ⚠️ No extension found for the **JKK 50% discount** for wage-earner members after **Jan 2026**.
4. ⚠️ **UMP 2027** isn't set yet; it will use the UU 27/2026 formula. The PPh 21 DTP expansion to all sectors for 2027 is announced but **no PMK has been issued yet** 🟡 [19].
5. ⚠️ JP retirement-age mapping (59 in 2025–2027) wasn't checked against a primary source.
6. ⚠️ Coretax e-Bupot technical formats / PER-DJP for 2026 weren't researched in depth.
7. 🟡 The PP 33/2026 details (DPO, DPIA procedures) come from law-firm summaries; the full PP text wasn't read.

---

## Sources
1. UU 27/2026 Pelindungan Ketenagakerjaan, full text (BPK JDIH): https://peraturan.bpk.go.id/Download/425330/UU%20Nomor%2027%20Tahun%202026.pdf · JDIH Setneg: https://jdih.setneg.go.id/detailperaturan?jns=UU&no=27&thn=2026
2. CNBC Indonesia, UU 27/2026 summary (in force 28 Oct 2026): https://www.cnbcindonesia.com/entrepreneur/20261107145202-25-783186/uu-pelindungan-ketenagakerjaan-terbit-ada-aturan-baru-cuti-pesangon
3. Kompas, PKWT max 4 years: https://nasional.kompas.com/read/2026/11/07/00060571/uu-pelindungan-ketenagakerjaan-pkwt-paling-lama-4-tahun
4. PP 35/2021 (JDIH Kemnaker): https://jdih.kemnaker.go.id/asset/data_puu/PP352021.pdf · BPK: https://peraturan.bpk.go.id/Details/161904/pp-no-35-tahun-2021
5. PP 44/2015 JKK/JKM (BPJS TK, English): https://www.bpjsketenagakerjaan.go.id/assets/uploads/peraturan/PP_44_2015_English.pdf · DDTC text: https://perpajakan.ddtc.co.id/id/sumber-hukum/peraturan-pusat/peraturan-pemerintah-44-tahun-2015
6. BPJS Ketenagakerjaan letter B/1226/022026, 2026 JP cap & benefit limits: https://494075.fs1.hubspotusercontent-na1.net/hubfs/494075/compliance-portal/notification-number-b1226022026.pdf · Kumparan: https://kumparan.com/berita-bisnis/aturan-baru-bpjs-ketenagakerjaan-2026-cek-batas-maksimal-upah-28IQNPoLgbR
7. BPJS TK, contribution rates JHT/JKK/JKM/JP/JKP (17 Dec 2025): https://www.bpjsketenagakerjaan.go.id/artikel/18913/artikel-berapa-besaran-iuran-jht,-jkk,-jkm,-jp-dan-jkp
8. PP 6/2025 (JKP): https://www.bpjsketenagakerjaan.go.id/assets/uploads/peraturan/PP_Nomor_6_Tahun_2025.pdf · JDIH Kemnaker: https://jdih.kemnaker.go.id/peraturan/detail/2640/peraturan-pemerintah-nomor-6-tahun-2025
9. BPJS TK news on PP JKP & JKK 2025: https://www.bpjsketenagakerjaan.go.id/berita/29366/Optimalkan-Perlindungan-Pekerja,-Pemerintah-Terbitkan-PP-JKP-dan-JKK-BPJS-Ketenagakerjaan
10. CNN Indonesia, JKK 50% discount extended to Jan 2026 (PP 36/2025): https://www.cnnindonesia.com/ekonomi/20250916132951-532-1274247/prabowo-perpanjang-diskon-50-persen-iuran-jkk-bpjs-hingga-2026
11. DJP article on TER (PMK 168/2023): https://www.pajak.go.id/index.php/id/artikel/ter-tarif-pph-tidak-berubah-tapi · DDTC on December using Pasal 17 rates: https://news.ddtc.co.id/berita/nasional/1816071/bukan-ter-pph-21-masa-pajak-desember-dipotong-pakai-tarif-pasal-17
12. DJP, PPh 21 DTP 2026 / PMK 105/2025: https://www.pajak.go.id/index.php/id/artikel/resmi-pph-21-dtp-2026-melalui-pmk-1052025-strategi-pemerintah-jaga-daya-beli-dan · PMK 105/2025 PDF: https://ptpsi.com/wp-content/uploads/2026/01/PMK-No.-105-tahun-2025-PPh-21-DTP-tahun-2026.pdf
13. PP 58/2023 + Lampiran (TER tables): https://peraturan.go.id/files/pp-no-58-tahun-2023.pdf · https://pajak.go.id/sites/default/files/lampiran/Lampiran%20PP58TAHUN2023.pdf
14. DJP search/articles on PTKP (PMK 101/PMK.010/2016): https://pajak.go.id/en/search/node?keys=PTKP
15. DJP "Cermat Pemotongan PPh 21/26" handbook (PTKP + HPP brackets): https://static.pajak.go.id/download/kalkulator/Buku_PPh2126_Release_20240108.pdf · UU HPP page: https://pajak.go.id/id/uu-hpp
16. PMK 168/2023 full text incl. Lampiran examples: https://www.peraturan.go.id/files/permenkeu-no-168-tahun-2023.pdf · DJP slides (JHT, biaya jabatan Rp 6 jt/500 rb): https://www.pajak.go.id/sites/default/files/2026-07/Aspek%20Perpajakan%20Uang%20Manfaat%20JHT.pdf
17. DDTC, 20% surcharge without NPWP still applies: https://news.ddtc.co.id/berita/nasional/1800499/kring-pajak-tegaskan-tarif-pph-21-lebih-tinggi-20-persen-masih-berlaku
18. Ortax, validated NIK → no surcharge: https://ortax.org/nik-valid-tarif-lebih-tinggi-tidak-berlaku
19. Bisnis.com, UMP 2027 under the new UU / 2027 stimulus: https://ekonomi.bisnis.com/read/20261110/12/2019889/menaker-sebut-ump-2027-mengacu-uu-terbaru-ini-formula-kenaikannya · https://ekonomi.bisnis.com/read/20261109/259/2019787/pajak-penghasilan-754-juta-kelas-menengah-bakal-ditanggung-pemerintah-pada-2027
20. Perpres 64/2020 (BPK): https://peraturan.bpk.go.id/Details/136650/perpres-no-64-tahun-2020
21. Warta Ekonomi, BPJS Kes contributions unchanged as of Oct 2026: https://wartaekonomi.co.id/read640051/iuran-bpjs-kesehatan-per-oktober-2026-belum-berubah
22. SIP Law Firm on PP 33/2026: https://siplawfirm.id/id/publikasi/pp-33-2026-pelindungan-data-pribadi · RSM client alert: https://www.rsm.global/indonesia/sites/default/files/media/publications/Client%20Alert/2026/RSM%20Indonesia%20Client%20Alert%20-%20PP%20332026%20Six%20Implementation%20Priorities%20before%2016%20January%202027.pdf
23. Mitraberdaya, PP 33/2026 overview: https://www.mitraberdaya.id/id/news-information/pp-33-2026-panduan-uu-pdp-perusahaan
24. Permenaker 6/2016 THR (JDIH Kemnaker): https://jdih.kemnaker.go.id/asset/data_puu/permenaker_6_2016.pdf
25. Kemnaker, THR 2026 circular M/3/HK.04.00/III/2026: https://kemnaker.go.id/news/detail/menaker-thr-tak-bisa-dicicil-wajib-dibayar-penuh · Setneg: https://www.setneg.go.id/baca/index/terbitkan_edaran_thr_keagamaan_2026_menaker_harus_dibayar_penuh_tak_boleh_dicicil
26. Setneg, SKB 3 Menteri on 2026 holidays & cuti bersama: https://www.setneg.go.id/baca/index/inilah_skb_3_menteri_libur_nasional_dan_cuti_bersama_2026 · (26b) 2027: https://setneg.go.id/baca/index/inilah_skb_3_menteri_libur_nasional_dan_cuti_bersama_2027
27. Kumparan, UU 27/2026 key points (0.5× multiplier removed): https://kumparan.com/syarif-yunus/apa-poin-penting-uu-pelindungan-ketenagakerjaan-28KsOyakl6I
28. Pemprov DKI press release, UMP 2026: https://www.jakarta.go.id/siaran-pers/6328-SP-HMS-12-2025
29. Hukumonline, UMP & UMSP DKI 2026 (Kepgub 1142/2025): https://www.hukumonline.com/berita/a/ump-dan-umsp%E2%80%93dki-2026-lt697324d20263d/
30. UU 27/2022 PDP, full text: https://www.postel.go.id/downloads/12/20250208104615-UU_2022-27_PDP.pdf · JDIH Komdigi: https://jdih.komdigi.go.id/produk_hukum/view/id/832/t/undangundang+nomor+27+tahun+2022
