# Overtime in Indonesian HRIS products (detail for doc 15)

Researched 17 Nov 2026 from vendor help centres and the law texts. Summary and design: `15-overtime-rules-and-design.md`.


Research for a small Laravel HR app. Checked 17 Nov 2026. Status: complete (first full draft).

**How to read this.** §0 is the law. §1–§5 cover one product each, in five parts: request flow, hours, calculation, payroll, reports. §7 is the feature matrix. §8 is the must-have list (opinion). Numbers in [brackets] point to the source list at the end. "**Not found**" means the public docs we read do not say. It does not mean the product lacks the feature.

**Coverage.** Talenta and CATAPA have deep public help centres and are well covered. Gadjian, GajiHub and LinovHR publish only feature pages and FAQs, so their entries are shallow.

**Note on the PP 35/2021 text.** We read it from the kbli.co.id full-text mirror (source list) because the official peraturan.go.id PDF would not extract. Official PDF: https://peraturan.go.id/files/pp35-2021bt.pdf

## 0. Legal baseline (what every product is trying to follow)

**Big caveat.** UU 27/2026 (Pelindungan Ketenagakerjaan) is in force from 28 Oct 2026. It revokes UU 13/2003 and the Cipta Kerja labour articles. PP 35/2021 still applies where it does not conflict. Most product docs below were written for PP 35/2021, or even the older Kepmen 102/2004.[1]

| Rule | UU 27/2026 | PP 35/2021 |
|---|---|---|
| Needs an employer order **and** the worker's consent, written and/or digital (the "SPL") | Pasal 116(1) a–b[1] | Pasal 28(1). It can be a signed list of willing workers. The employer must keep a list of names and overtime hours (28(2)–(3)).[2] |
| Max overtime | 4 h/day and 18 h/week (116(1)c)[1] | Same. Overtime on weekly rest days and public holidays does **not** count toward the cap (26(2)).[2] |
| Workday rate | 1st hour ×1.5, then ×2 (116(2))[1] | Same (31(1))[2] |
| Rest day / holiday, 6-day week | hours 1–7 ×2, 8th ×3, 9th–11th ×4 (125(3)a)[1] | Same (31(2)a)[2] |
| Holiday on the shortest working day (6-day week) | hours 1–5 ×2, 6th ×3, 7th–9th ×4 (125(3)b)[1] | Same (31(2)b)[2] |
| Rest day / holiday, 5-day week | hours 1–8 ×2, 9th ×3, 10th–12th ×4[1] | Same (31(3))[2] |
| Hourly wage | (basic + fixed allowances) ÷ 173 (116(3))[1] | 1/173 × monthly wage. If basic + fixed allowances < 75% of total wage, use 75% of total wage (32(2)–(4)).[2] |
| Daily workers | not in the overtime articles read | monthly wage = daily wage ×25 (6-day week) or ×21 (5-day week) (33(1)). Piece-rate: 12-month average, never below minimum wage (33(2)–(3)).[2] |
| Exempt staff | not found in the articles read | "Golongan jabatan tertentu" (thinkers, planners, controllers with unlimited hours and higher pay) are exempt **only if** the PK/PP/PKB defines them; otherwise overtime must be paid (27(2)–(5)).[2] |
| Meal | not found in the articles read | Food and drink of at least 1,400 kcal if overtime is 4 h or more. It **cannot** be replaced by cash (29(1)c, 29(2)).[2] |

- Older tables differ by one hour. CATAPA's help page still shows the Kepmen 102/2004 table (6-day holiday: 9th–10th ×4; shortest day: 7th–8th ×4).[3] PP 35/2021 and UU 27/2026 say 9th–11th and 7th–9th.[2][1] A new app should use the newer table.
- Cuti bersama: a news explainer says work on public holidays and cuti bersama earns overtime pay (citing PP 35 and UU 13).[4] This is a secondary source. The PP text itself only says "hari libur resmi". Treat cuti bersama as a configurable day type, not a hard-coded rule.
- Tax: Gadjian's PPh 21 explainer says regular income for permanent staff includes "uang lembur".[5] So overtime goes into the monthly PPh 21 gross.
- BPJS: BPJS wage base = basic + fixed allowances. Overtime is a variable item, so it is **not** in the BPJS base. (This comes from the local `indonesian-payroll` skill notes, not from a product doc read here.)
- Gadjian's 2023 blog still describes the 75% rule as current practice.[6] Under UU 27/2026 the hourly base is basic + fixed allowances ÷ 173. Whether PP 35's 75% floor survives is **unclear**. Make it a setting.

## 1. Mekari Talenta (help-center.talenta.co)

### 1.1 Request flow
- Employees request overtime in Talenta Mobile or the web. They enter overtime *before shift* and *after shift* durations, break duration, compensation type, reason and up to 5 attachments.[7]
- On a day off / holiday shift the employee enters an overtime clock-in and clock-out time instead of a duration.[7]
- Admin/Super Admin can request on behalf of an employee; that request is saved as **Approved**.[8] Admins can also type overtime straight into the attendance record or bulk-import it, with no approval step.[9]
- Bulk import of overtime requests via an Excel template (minutes per day; clock-in/out for holidays).[10]
- **Overtime planning (assignment, the closest thing to a digital SPL):** an admin assigns overtime in advance to chosen employees, with an approval flow; the employee then "claims" or rejects the assignment in mobile and may edit duration/break before claiming; the claim goes to the superior for approval.[11][12]
- Settings: "Allow employees to request overtime without overtime planning", and "Limit overtime claims based on overtime planning" (employee cannot change the planned duration).[13]
- Optional rule: only one pending overtime request per employee at a time.[13]
- Approval: configurable approval lines (new UI) with criteria such as total overtime per month (e.g. >= 45 h), day type and job position, plus "auto ascend".[14]
- Back-dated requests: the request form takes a past date and is checked against real clock-in/out at payroll time[7]; an explicit "max days back" rule was **not found**.
- **Auto overtime from attendance:** per shift, "Enable auto overtime" with an *Overtime Before* and *Overtime After* window. Clock-in inside the before-window or clock-out inside the after-window is counted as overtime automatically, without request and approval.[15]
- The term "Surat Perintah Lembur" itself: **not found** in the help centre.

### 1.2 How hours are decided
- Overtime is paid only if there is check-in and check-out data as validation.[13] "During payroll calculations, the system will automatically refer to actual check-ins and check-outs to confirm the overtime duration."[7] The exact rule (min of request vs actual) is not spelled out — **not found** as a formula.
- Break during overtime is entered on the request and reduces the duration (e.g. 90 min before-shift − 30 min break = 60 min).[10]
- Optional overtime during the normal break, with an option to require the whole break to be covered.[13]
- **Automatic deduction:** e.g. every 240 min of overtime → deduct 30 min; either once or per multiple (500 min → 440 min).[16]
- **Minimum paid duration** before shift and after shift (e.g. 60 min: counting starts at the 61st minute, but the first 60 minutes are still paid).[16]
- **Rounding bands**, e.g. 20–39 min → 30 min, 40–59 min → 60 min, or "No rounding".[16]
- **Maximum overtime rules:** daily (separate for working day vs day off & holiday), weekly, monthly, each "unlimited" or a number of hours; weekly/monthly can include days off. The cap is checked on the *request*, not the paid hours. There is also a money cap per payroll period (total uncapped vs capped payment).[17]
- Rest days / public holidays: separate policies for Working Day, Day Off and National Holiday (plus "Rest Day" for Singapore).[18] Company special holidays can be set and get their own holiday-shift multiplier.[19]
- Cuti bersama: **not found**. Crossing midnight: night shifts exist (example shift "21:00 - 05:00")[8]; a specific overtime-after-midnight rule is **not found**.

### 1.3 Calculation
- Overtime policies (many per company; a Default policy for everyone not mapped). Compensation type: Paid overtime, Overtime leave, or Combined.[16]
- Rate options: **Fixed amount** (hourly or daily), **Default formula** = base salary (+ chosen allowances) ÷ a coefficient you set (e.g. 173), or **Custom formula** by job position.[16]
- Multiplier: "Per day" fixed amount, or "Custom multiplier" by hour bands (e.g. 0–2 h × daily rate, then hourly multipliers). Custom multiplier must be enabled by Mekari support. Shift-specific rates are possible.[16]
- **Backpay overtime:** if salary is raised retroactively, past overtime is recalculated and the difference paid next payroll.[16]
- Policy assignment ("default overtime") by organisation, job position, job level, branch — employees outside it are not entitled.[18]
- A built-in statutory PP 35/2021 table (1.5×/2×, 5-day vs 6-day weeks) is **not found** in these docs; it seems configured via the multiplier bands. Daily workers, uang makan lembur, 1,400 kcal: **not found**.

### 1.4 Payroll link
- Overtime has its own **payment schedule** that can differ from the payroll cycle.[13]
- Attendance cut-off (e.g. 21st–20th) is set separately from payroll cut-off (e.g. 1st–31st); overtime is an attendance-based component. "Attendance Pay Last Month" pays last month's overtime in this month's payroll.[20]
- **Overtime settlement:** overtime approved *after* payroll is closed is collected and paid later (auto-scheduled, manual, or excluded).[21][22]
- **Overtime leave (cuti pengganti):** convert by total duration (e.g. 2 h → 1 day, so 4 h → 2 days) or by minimum hours; optional clock-in/out validation; expiry options (none, fixed date, N days, N months, immediately).[23]
- Payslip line name, PPh 21 and BPJS treatment of overtime: **not found** in the help centre.

### 1.5 Reports
- Overtime report: filters for payment schedule, currency, branch; shows overtime hours; download PDF/Excel.[24]
- Overtime payment report: filter by date, organisation, branch, currency; Excel via inbox.[24]
- Employee overtime tab: list by status (pending, approved, rejected, cancelled), approval details, export.[25]

## 2. CATAPA (help.catapa.com)

### 2.1 Request flow
- Employees enter overtime in ESS ("Tambah Entri Lembur"). The superior approves it in ESS (Persetujuan Absensi → Persetujuan Lembur).[26] Admin/HR can also input the overtime for the employee.[27]
- Overtime is paid (as allowance or compensatory leave) only when (1) the entry is approved and (2) there is attendance that overlaps the requested hours.[26]
- Approval workflow: sequential or non-sequential. A step can auto-advance after x days. Automatic approve/reject after x days from entry date or proposed date.[28]
- Back-dating: optional rule "validate input attendance and overtime data based on default period". Choose: only this month's cut-off, back to the previous month's cut-off, or no limit.[28] Attendance can be locked once payroll for that month is processed.[28]
- Bulk upload of overtime exists for each of the three hours rules (see 2.2).[29]
- SPL / overtime order document: **not found**. Auto-overtime with no entry at all: **not found**. Even the "attendance outside shift" rule needs an overtime entry on that date.[30]

### 2.2 How hours are decided (three policy options)
- **"Data kehadiran di luar shift"**: all attendance outside the shift counts. Shift 08:00–17:00, attendance 08:00–22:50 → 17:00–22:50 paid.[31]
- **"Nilai minimum antara data kehadiran dan pengajuan lembur"**: paid = MIN(requested, actual). Request 2 h, out at 18:00 → 1 h. Out at 22:00 → 2 h.[31]
- **"Data kehadiran yang beririsan dengan pengajuan lembur"**: paid = overlap of the requested window and attendance. Request 21:00–22:00, out at 18:00 → 0.[31]
- Overtime is only counted outside the work schedule. Overtime requested inside working hours is ignored.[30]
- **Overtime slot**: before shift, after shift, or both. Attendance on the other side is ignored.[27]
- **Lateness reduces overtime** (optional): 30 min late → 30 min less overtime.[28][30]
- Rounding: done through the "Tarif Lembur" bands. Each row maps a duration range (e.g. 1:00–1:29) to a multiplier.[3] The default table covers 1–12 hours. Longer overtime pays 0 unless rows are added.[30]
- Day types in the overtime template: Workday, Holiday, Non-workday, National, Religious, **Collective leave (cuti bersama)**.[30]
- Templates can differ per employment type (e.g. contract staff may only do overtime on workdays).[30]
- Midnight: night shifts (22:00–06:00) and a "previous / next shift priority" rule for punches near midnight exist.[28] An overtime-specific midnight rule: **not found**.
- Max 4 h/day and 18 h/week enforcement: **not found**.
- Break deduction during overtime: the "outside shift" example subtracts scheduled break hours; a separate overtime-break rule is **not found**.[30]

### 2.3 Calculation
- Hourly wage = 1/173 × monthly wage (cites Kepmenakertrans 102/2004 Art. 8(2)).[32]
- The overtime formula is built from salary components (basic, allowances; individual / by job level / by title) plus variables HOLIDAYS / NON_HOLIDAYS / WORKDAYS.[32]
- Statutory multiplier tables are documented:[3]
  - 5-day week. Workday: 1st hour ×1.5, then ×2. Holiday: hours 1–8 ×2, 9th ×3, 10th–11th ×4.
  - 6-day week. Holiday: hours 1–7 ×2, 8th ×3, 9th–10th ×4.
  - 6-day week, shortest working day: hours 1–5 ×2, 6th ×3, 7th–8th ×4.
- **Overtime meal / transport allowance**: separate setup per day type with minimum hours and a time range (e.g. at least 4 h on a weekday).[33] The 1,400 kcal rule: **not found**.
- Who may claim overtime is set in overtime templates (organisation, job level, job title, employment type).[30] A "golongan jabatan tertentu" exemption by name: **not found**.
- Daily workers (×25 / ×21): **not found**. The 75% rule: **not found**.

### 2.4 Payroll link
- Overtime pay goes into a salary item of type "overtime" inside the salary template.[32]
- **Compensatory leave (cuti pengganti):** policy = allowance only, leave only, or both (choose per workday / holiday). Leave-only overtime has no payroll effect. Managers can change the compensation type at approval.[34]
- Leave balance = overtime hours ÷ shift hours. Example: 2 h ÷ 8 h = 0.25 day.[26] It is capped by "maximum compensatory leave per request" (caption: max 2 days).[34]
- Cut-off: data period ends at month-end or a chosen date (e.g. 25th → 26 Apr–25 May).[28]
- PPh 21 / BPJS treatment of overtime: **not found** in the articles read.

### 2.5 Reports
- Overtime report columns: Employee ID, name, organisation, entry date, overtime date, payment type (allowance / compensatory leave), approval status, view details.[29]
- Excel export has 4 sheets: the list, plus one sheet per hours rule (outside shift, min of attendance vs request, overlap).[29]
- "Laporan Catatan Lembur" (Attendance → Overtime) covers all approved entries from the app and ESS.[29]

## 3. Gadjian (gadjian.com) — public help docs are thin

Gadjian has no public step-by-step help centre that we could find. These facts come from feature pages, the FAQ and Gadjian's own blog.

- **Request / SPL:** there is a "surat perintah lembur digital" feature. Managers create, approve and distribute SPLs online.[35] Approval-chain details: **not found**.
- **Auto overtime:** the system compares actual hours with standard hours. The difference counts as overtime and is paid by company rules and the law.[35] Overtime is calculated from attendance with no manual recap.[36]
- Attendance and overtime approval can also come from Hadirr, Gadjian's sister attendance app. Hadirr records overtime hours, then the recap is exported or imported into Gadjian payroll.[37]
- **Rate setting** (menu "Pengaturan > Gaji & LTHR", as written in the source): choose basic ÷ 173, (basic + fixed allowances) ÷ 173, or a flat rupiah amount per hour.[37]
- Statutory multipliers: the FAQ says it supports "jam lembur konversi" (converted overtime hours) under UU 13/2003.[38] Worked example: 4 h on a workday = (1.5 + 2 + 2 + 2) = 7.5 × hourly rate.[37]
- **Payslip:** overtime appears as an earnings line on the online payslip.[37]
- Rounding, minimum minutes, break deduction, max-hours checks, cuti bersama, midnight, meal allowance, comp leave, cut-off, reports: **not found**.

## 4. GajiHub (gajihub.com) — FAQ level only

- **Switch on overtime pay:** Pengaturan → Payroll → Lembur → "Aktifkan uang lembur untuk karyawan?" = Ya.[39] The settings inside that screen: **not found**.
- **Employee request:** employees record overtime hours in the ESS mobile app. It syncs to payroll automatically.[40]
- **From attendance:** "late time and overtime hours are calculated automatically from attendance data, by the rules you set". The result goes to the payroll report and the payslip.[41]
- **Admin entry:** admins can edit attendance and overtime times by hand, **including back-dated entries**.[42] Admins can add more than one overtime block per day (date, start, end), and bulk-import overtime from a template.[43]
- **Approval:** "Approval Bertingkat" (multi-level approval) is listed on the Elite plan. "Hitung Lembur & THR Otomatis" is on the PRO plan.[40]
- **Payslip:** an option "Tampilkan Perhitungan Lembur" shows or hides the overtime breakdown on the payslip.[44]
- **Reports:** the attendance summary (incl. the overtime column) exports to CSV/XLSX.[42]
- **SOP template:** GajiHub publishes a free overtime SOP. The flow: the employee fills an overtime form **before** the work (reason, duration, task) → the direct superior approves and signs → HR records and verifies → finance pays.[45] This is a template, not product behaviour.
- Rounding, minimum minutes, caps, holiday tables, comp leave, cuti bersama, meal allowance: **not found**.

## 5. LinovHR (linovhr.com) — marketing page only

- **Three ways to create overtime: automatic, request, and by order** (by order = an SPL-style assignment).[46]
- **Four overtime types:** regular, day off, holiday, specific day.[46]
- Minimum overtime duration rules, rounding, and an overtime calculator for the pay amount.[46][47]
- The timesheet shows overtime and feeds the Payroll module.[46]
- No public help centre was found, so the exact rules are **not found**.

## 6. Not covered
- Mekari Jurnal, Sleekr, Deskera: skipped. Sleekr was folded into Talenta, and Jurnal/Deskera are accounting tools, so they add nothing on overtime. (This is our judgement, not a sourced fact.)

## 7. Feature matrix

Legend: **Y** = documented, **–** = not found in public docs (may still exist), **P** = partly / marketing-level only. Section numbers point to the sourced detail.

| Feature | Talenta (§1) | CATAPA (§2) | Gadjian (§3) | GajiHub (§4) | LinovHR (§5) |
|---|---|---|---|---|---|
| Employee requests in ESS / mobile | Y | Y | P | Y | P |
| Admin / HR enters on behalf (auto-approved) | Y | Y | – | Y | – |
| Planned overtime order (SPL / assignment → claim) | Y (overtime planning) | – | Y (digital SPL) | – | Y ("by order") |
| Multi-level / rule-based approval | Y | Y (sequential, auto-advance) | – | Y (Elite plan) | – |
| Back-date limit tied to cut-off | – | Y | – | Back-date allowed | – |
| Auto overtime from clock-in/out, no request | Y (per-shift before/after window) | – | Y | Y | Y ("automatic") |
| Must match real attendance | Y | Y (3 modes incl. MIN(request, actual)) | P | Y | – |
| Break deduction during overtime | Y (+ auto-deduct per N min) | – | – | – | – |
| Minimum minutes before counting | Y | Y (via rate bands) | – | – | Y |
| Rounding bands (e.g. 20–39 → 30) | Y | Y (via rate bands) | – | – | Y |
| Lateness reduces overtime | – | Y | – | – | – |
| Max hours per day / week / month | Y (on requests) + money cap | – | – | – | – |
| Separate rates: workday / day off / holiday | Y | Y | P | – | Y |
| Cuti bersama as its own day type | – | Y | – | – | – (has a "specific day" type) |
| Statutory 1.5×/2× and holiday tables | via custom multiplier | Y (documented table) | Y | – | P (calculator) |
| Configurable base (÷173, chosen allowances) | Y | Y | Y | – | – |
| Flat rate per hour / per day | Y | – | Y (per hour) | – | – |
| Eligibility by group / job level | Y | Y (+ employment type) | – | – | – |
| Overtime meal / transport allowance | – | Y | – | – | – |
| Compensatory leave instead of pay | Y (with expiry) | Y (hours ÷ shift hours, capped) | – | – | – |
| Own cut-off / payment schedule | Y | Y (cut-off) | – | – | – |
| Late approvals paid in a later payroll | Y (settlement) | – | – | – | – |
| Retro salary change → overtime backpay | Y | – | – | – | – |
| Payslip line / show-hide breakdown | – | P (salary item) | Y | Y | – |
| Overtime report + Excel export | Y | Y (4-sheet export) | – | Y (attendance summary) | P (timesheet) |

## 8. Must-have for a portfolio HRIS (opinion)

*This section is our opinion. It is based on the patterns above and the law in §0.*

1. **One `overtime_requests` table** with: date, slot (before / after shift / full day off), planned start–end, break minutes, reason, attachment, compensation type (pay / leave), and status (draft → pending → approved / rejected / cancelled).
2. **Two ways in:** the employee requests (ESS), or the supervisor/HR issues an order (SPL). Both need the other side's consent: approval or "claim". Keep the audit trail. The law requires an order **and** consent, written or digital.
3. **Approval chain:** direct supervisor → HR. A request filed by HR on someone's behalf is auto-approved, but it is logged.
4. **Paid hours = MIN(approved hours, actual attendance outside the shift)**, minus the overtime break. This is CATAPA's middle mode and Talenta's default behaviour. Keep "overlap" and "all time outside shift" as optional modes.
5. **Auto-overtime toggle per shift** (Talenta style): clock-out within X minutes after shift end becomes a *draft* request that still needs approval. Never pay unapproved time.
6. **Per-policy settings:** minimum minutes, rounding bands (e.g. <20 → 0, 20–39 → 30, 40–59 → 60), and auto break-deduct (e.g. −30 min per 4 h).
7. **Hard checks:** 4 h/day and 18 h/week on workdays. Rest days and public holidays are excluded from these caps. Block or warn at request time, not at payroll time.
8. **Day type from the calendar:** workday / weekly rest day / public holiday / cuti bersama / shortest working day. Use the 5-day or 6-day week from the employee's schedule.
9. **Statutory calculator as the default:**
   - workday 1.5 then 2;
   - holiday tables per UU 27/2026 Pasal 125 (same as PP 35);
   - hourly = (basic + fixed allowances) ÷ 173;
   - daily workers: daily wage ×25 or ×21.
   Add a policy override for a flat rate per hour or per day. Add a flag for exempt staff (golongan jabatan tertentu); it applies only if company rules define it.
10. **Overtime that crosses midnight** belongs to the shift's start date (the attendance date), not the calendar date. No product documents this rule; it is a common convention.
11. **Meal:** if overtime ≥ 4 h, flag "meal owed (≥1,400 kcal)". Keep any cash "uang makan lembur" as a separate allowance. By law, cash cannot replace the meal.
12. **Payroll link:**
    - an attendance cut-off (e.g. 21st–20th) separate from the payroll month;
    - overtime approved after payroll is locked rolls into the next run;
    - overtime is a variable earning: in the PPh 21 gross, out of the BPJS base;
    - the payslip shows hours × multiplier per day type.
13. **Compensatory leave option:** hours → leave days (e.g. overtime hours ÷ shift hours), with an expiry date, posted to the leave balance.
14. **Reports:**
    - a per-employee recap per period (date, day type, planned, actual, paid hours, multiplier hours, amount, approval status, approver);
    - an Excel/CSV export;
    - a "cap breaches" list.

## Sources
1. https://peraturan.bpk.go.id/Download/425330/UU%20Nomor%2027%20Tahun%202026.pdf
2. https://kbli.co.id/regulations/pp-35-2021
3. https://help.catapa.com/articles/setup-tarif-lembur-221aa41d-a910-4f22-a7a1-f6f8d673c018
4. https://finance.detik.com/berita-ekonomi-bisnis/d-8508442/masuk-kerja-di-hari-libur-nasional-cuti-bersama-ini-aturan-upah-lemburnya
5. https://www.gadjian.com/blog/2022/05/30/contoh-perhitungan-pph-21-bpjs-kesehatan-ketenagakerjaan/
6. https://www.gadjian.com/blog/2023/10/19/hitung-upah-lembur-karyawan/
7. https://help-center.talenta.co/hc/en-us/articles/11158406381209-How-to-Request-Overtime
8. https://help-center.talenta.co/hc/en-us/articles/11186500350617-How-to-Request-Overtime-by-Superadmin-Admin
9. https://help-center.talenta.co/hc/en-us/articles/11183531689497-How-to-Input-Overtime-by-Superadmin-Admin
10. https://help-center.talenta.co/hc/en-us/articles/11183000253721-How-to-Import-Overtime-Request
11. https://help-center.talenta.co/hc/en-us/articles/22965754800153-How-to-Create-a-New-Overtime-Plan
12. https://help-center.talenta.co/hc/en-us/articles/22965825632665-How-to-Claim-Overtime
13. https://help-center.talenta.co/hc/en-us/articles/11446032209305-How-to-Adjust-Overtime-Settings-in-the-General-Settings-Tab
14. https://help-center.talenta.co/hc/en-us/articles/42016410500505-How-to-Set-Approval-for-the-Overtime-Request-Feature-New-Interface
15. https://help-center.talenta.co/hc/en-us/articles/11230365548441-How-to-Add-and-Make-Shifts-on-the-Settings-Menu
16. https://help-center.talenta.co/hc/en-us/articles/11450190285465-How-to-Manage-Overtime-Policy-Settings
17. https://help-center.talenta.co/hc/en-us/articles/62384624885145-How-to-Manage-Maximum-Overtime-Settings
18. https://help-center.talenta.co/hc/en-us/articles/11457063370393-How-to-Manage-Default-Overtime-in-the-Settings-Menu
19. https://help-center.talenta.co/hc/en-us/articles/13322744722713-How-to-Add-a-Special-Holiday-to-the-Settings-Menu
20. https://help-center.talenta.co/hc/en-us/articles/11346410764825-How-to-Manage-Cut-Off-Tax-Settings
21. https://help-center.talenta.co/hc/en-us/articles/63702944279705-How-to-Create-Overtime-Settlement-Settings
22. https://help-center.talenta.co/hc/en-us/articles/63702595616025-How-to-Manage-the-Compensation-Settlement-Page
23. https://help-center.talenta.co/hc/en-us/articles/10919882813081-How-to-Create-an-Overtime-Leave-Policy-through-Settings-Menu
24. https://help-center.talenta.co/hc/en-us/articles/12521794573337-How-to-Access-the-Overtime-Report
25. https://help-center.talenta.co/hc/en-us/articles/9322923516697-Overtime-Info-Overview
26. https://help.catapa.com/articles/langkah-membayarkan-lembur-dengan-cuti-pengganti-55890b63-25f5-4220-a915-a4cc90175d4c
27. https://help.catapa.com/articles/slot-waktu-pengajuan-lembur-catapa-37ce2a40-e811-416a-a967-9d284f788113
28. https://help.catapa.com/articles/pengaturan-policy-manajemen-waktu-3a101ecc-3df1-43af-8933-fa814f0b058b
29. https://help.catapa.com/articles/laporan-lembur-overtime-report-b3f285db-1efe-428a-a377-ee1202d79b4d
30. https://help.catapa.com/articles/mengatasi-perhitungan-lembur-karyawan-yang-nilainya-nol-0-7bf4d08e-080b-4d71-b1b5-d0e9579a00c5
31. https://help.catapa.com/articles/dasar-perhitungan-durasi-lembur-tunjangan-lembur-23e02528-4e00-4c5d-8c7c-b7d6cc0e12e3
32. https://help.catapa.com/articles/setup-overtime-formula-279942df-4822-444c-b5bd-1d78977108a2
33. https://help.catapa.com/articles/setup-overtime-allowance-60b39010-3386-4194-941a-c1e0f66a7986
34. https://help.catapa.com/articles/pengaturan-aturan-pembayaran-lembur-overtime-payment-policy-019f16b9-e0c4-7290-bfc2-aabf59585bff
35. https://www.gadjian.com/features/aplikasi-shift-kerja
36. https://www.gadjian.com/features/aplikasi-penggajian-karyawan
37. https://www.gadjian.com/blog/2022/09/19/aplikasi-kalkulator-perhitungan-lembur-gadjian/
38. https://www.gadjian.com/faq
39. https://gajihub.com/detail-faq/cara-mengatur-lembur/
40. https://gajihub.com/ess/
41. https://gajihub.com/absensi/
42. https://gajihub.com/faq/kategori/kehadiran/
43. https://gajihub.com/faq/kategori/kehadiran/2/
44. https://gajihub.com/detail-faq/apakah-detail-lembur-bisa-tidak-ditampilkan-pada-slip-gaji-karyawan/
45. https://sop.gajihub.com/hr/sop-perhitungan-lembur-dan-upah-lembur
46. https://www.linovhr.com/en/time-module/
47. https://www.linovhr.com/time-modul/
