# Payroll in Indonesian HRIS products (detail for doc 16)

Researched 23 Nov 2026 from vendor help centres. Summary and design: `16-payroll-and-payslip-design.md`.


Research date: 23 Nov 2026. Sources: official help centres first. Numbers in [brackets] point to the source list at the end.
"Not found" means the docs I read did not say. It does not mean the feature is missing.

---

## 1. Mekari Talenta

### 1.1 Payroll run lifecycle
- **Period and cut-off.** Settings > Payroll > Cut Off & Tax Settings. There are two separate cut-offs. The *Attendance* cut-off feeds daily items (overtime, late deductions, meal money). The *Payroll* cut-off drives pro-rating of salary and monthly items. [T1]
  - The docs' example: attendance 21st-20th, payroll 1st-31st. [T1]
  - "Attendance Pay Last Month" option: daily items are paid from the previous month's attendance. This exists because salary may be transferred on the 28th, before the month ends. [T1]
  - Custom cut-off for one month (e.g. 21-15 because of holidays). The next month then covers 16-20 of the previous month plus 21-20. Max span 62 days. [T1]
  - Multiple "Payment Schedules" let one company run more than one payroll period per month. [T1][T2]
- **Steps.** [T2][T3][T4]
  1. Run Payroll: pick the period and payment schedule. An optional "custom date" sets which month's BPJS Kesehatan rate to use. Pick employees or all. A pre-run "Payroll Checklist" pop-up reminds you to prepare data. [T2]
  2. Review stage: a summary per employee, the cut-off, and the number of employees. You can edit components here. After any component change you must run payroll again. [T2]
  3. Run payroll. Reports are now available (salary details, etc.). [T5]
  4. Payroll History: Request approval (if approval is on) > Approved / Rejected. [T3][T4]
  5. Lock payroll and Publish payslip. You can do this in two steps (lock first, publish later) or in one step ("Lock & publish": publishing auto-locks). Both work per employee or in bulk. [T3]
  6. Unlock payroll and Unpublish payslip are available. Unpublish only works on a Published period. [T3]
- **Statuses** in the docs: Ready to publish, Need approval, Rejected, Approved, Locked, Published. [T3]
- **Who approves.** Approval is optional (Settings > ESS > Approval > Payroll). It can have several layers; all layers must approve. Approvers act from the Inbox > Payroll tab and can open "View Report" first. If approval is on, non-Super Admins must request it before they can lock or publish. [T4]
  - Payroll History is Super Admin only. [T6]
  - e-Banking download is hidden for periods that are not approved. [T7]
- **Changes after locking.** A locked period cannot be changed. You unlock, fix, re-run, then lock again. [T3][T6] Docs found do not describe an automatic "adjust next month" correction flow.
- **Backpay / retro.** "Update Payroll Component" has a Backpay tick with an effective date and a rappel (start) date. Docs example: a raise decided in September, backdated to July. In September the employee gets the new amount plus backpay for July and August. [T8]
  - Component changes can need approval (statuses Need approval / Active / Rejected). Edit and delete go through approval again. Deleting an approved update restores the old amount. [T8]
  - Components can have an end date; after it the value becomes 0. [T8]
- **THR.** Separate "Run THR". It can run more than once a year. Options: include in THP (pay with salary) or not; tax "with THR" (temporary PPh 21, replaced at the monthly run), "with salary", or non-taxable. THR amounts can be edited or imported. There is a separate THR slip. [T9][T5]
- **Bonus.** No separate run found. Bonuses are "One Time" components with a "Bonus" flag (affects 1721-A1 line 8 vs line 3). [T10]
- **Leavers.**
  - "Ex-Employee Allowance" (post-employment pay) pays an allowance to someone who has already left, for a chosen year/month, with a taxable tick. [T11]
  - "Resign Compensation" settings decide which components go into severance, merit and compensation pay. PKWT compensation can be taxed as Irregular (like bonus) or Final (like severance). Default is Final. [T12]
  - A "Tax resignation compare" report shows tax for leavers. [T5]
  - Loans are **not** auto-settled when someone resigns. HR must add the remaining balance to the last month's repayment by hand, then "Terminate loan". [T13]

### 1.2 Components
- Three categories: **Allowance**, **Deduction**, **Benefit** (company-paid, does not change take-home, e.g. BPJS). BPJS benefits cannot be deleted, only edited. [T10]
- Per component: name, amount, currency, payment schedule. [T10]
  - **Type:** Monthly (with Default and Prorate flags), Daily (paid only on attendance code H; optional max as % of basic salary or a fixed amount), One Time (entered each run, resets to 0 every month; optional Bonus flag). [T10]
  - **Default:** auto-assign to new joiners, or only to a filtered group (org, job position, level, branch, schedule). [T10]
  - **Tax:** Taxable or Non Taxable. Taxable items can have limit rules for *natura* (benefit-in-kind) by amount per year, or by average gross income. [T10]
  - **Tax type per component:** Same as salary, Gross, Gross Up, Netto. [T10]
  - Formula support (set up by Mekari support), "custom rates" with effective dates for formulas, and foreign-currency rates with effective dates. [T10]
- **Special deductions:** DPLK (pension fund; paid by employee or company), Zakat. Both can be Monthly or One time, with Pro Rate and (DPLK) Backpay flags. [T10]
- **BPJS base.** BPJS components have "Normal Calculation" or a custom formula, plus "Payroll Component Included" (which components are added to the BPJS base), an "Include Backpay" setting, and Full Salary vs Prorate Salary. [T10]
- **One-off adjustments per run.** One Time components are typed in during Run Payroll, one by one or by bulk import. [T14][T15]
- **Loans (kasbon).** Finance > Loan. Fields: effective date, employee, loan policy, amount, installment months, interest type (Non-interest, Flat, Declining), annual rate. The system builds an installment table you can export or import. [T16] There is a Loan report and a yearly loan report. [T5]
- Change history: HR should use "Update Payroll Component" and "PTKP Adjustment" rather than editing fields directly, so history is kept. [T17]

### 1.3 Pro-rating and unpaid absence
- Four methods (company setting, also set per employee): [T18][T17]
  - Based on Calendar Day (all days incl. weekends and holidays).
  - Based on Working Day (working days only).
  - Custom on Calendar Day (fixed divisor).
  - Custom on Working Day (fixed divisor).
  - Options: "Count national holiday as a working day"; "Enable shift based calculation".
- Prorate also applies to THR. [T18]
- Default method: **not found.**
- Unpaid absence: "Absence Deduction" turns no-show days into time off (deducted from a leave balance). [T19] A money deduction for unpaid days is done with Daily components (paid only on code H) or deduction components. A dedicated "unpaid leave" money formula: **not found.**

### 1.4 Tax and BPJS
- Tax method per employee: Gross, Gross-Up, Netto. Company default on the Cut Off & Tax page. [T1][T17]
  - Netto = tax borne by company, recorded as a benefit, does not add to take-home. [T17]
- TER: the payslip help page says Talenta follows PP 58/2023 TER since 1 Jan 2024. [T20]
- December recalculation: there is a "Tax Recalculate Report" and yearly reports in December. [T21] The detailed December method: not described in docs read.
- Mid-year joiners: "Beginning Netto" and "PPh 21 Paid" fields hold previous-employer data. "Taxable Date" overrides join date. [T17]
- Employee transfers between branches/companies: three PPh 21 treatments (by NPWP, all branch transfer [default], all company transfer). [T1]
- BPJS: per-employee JHT / JP / Kesehatan cost choice: By Company, By Employee, Not Paid (JHT, JP), Default. Start dates for BPJS TK, Kesehatan and JP (default = join date). Extra family members for Kesehatan. JKK rate comes from the NPP per office location. [T17][T22]
  - JP cap text in docs is old (8,754,600 / 8,939,700). A current cap value is not stated. [T17][T1]
  - "Apply JKK incentives" article exists (the 2025 JKK discount). [T23]
- **DTP:** supported. Shows as "PPh 21 DTP" and "Total PPh 21 DTP Received" on salary details and payslip. Adds to take-home only for the Gross method. Net / Gross-up record it but it does not raise take-home. Enabled per branch by KLU + "Incentive Income Tax" tick. Zero if tax that month is negative. The FAQ text cites 2025 rules (January gross ≤ 10M). 2026 (PMK 105/2025) specifics: **not found** in docs read. [T24]

### 1.5 Outputs
- **Payslip sections:** logo, company name, payroll information, Earning, Deduction, Take Home Pay (transfer info), Benefit (with total), Attendance Summary, Note. Dual-currency layout exists. [T20]
- **Payslip settings** (Payroll > Settings > Payslip): [T25]
  - Show period as month name or as cut-off start-end dates.
  - Employee ID and name always shown. Job position, organization, grade, PTKP status, NPWP can be hidden or shown. One extra field: branch, full basic salary, bank account, BPJS TK no., BPJS Kesehatan no., employment status, tax status, or a custom field.
  - Attendance summary, overtime multiplier, and an optional 2-page attendance and overtime breakdown.
  - Benefit display options; hide basic salary only when it is 0.
- **Delivery:** publish to ESS (web and mobile "My Payslip"), email one or bulk, PDF download one, bulk merged PDF, or ZIP of PDFs. [T20][T26]
- **PDF password:** emailed payslip PDFs are protected. **Default password = employee's date of birth.** The employee can change it in Settings > Account > Payslip Password, or clear it back to the default. [T27]
- **Bank file:** "Download e-Banking" CSV. Inputs: payroll type, period, bank, export type, branch code, company initials, company account no., payment date, filters. [T7] Supported bank list and column layouts: **not found**. Also "Mekari Payroll Disbursement" through virtual accounts (BNI, Mandiri). Status: Success / Processing / Canceled. [T28][T29]
- **BPJS reports:** BPJS Health (employee share, company share, family), BPJS Employment (JKK, JKM, JHT, JP), and SIPP upload templates (add worker, add advanced, change, deactivate, view wages). [T5]
- **Tax / e-Bupot:** monthly "PPh 21 e-Bupot Form" (permanent, non-final, final) and "e-Bupot 1721-A1" (leavers / transfers); 1721-I/II/III/VI/VII/VIII forms; CSVs; 1721-A1 in December (publish to ESS). An "Import e-Bupot" button exists. Exact column layout: **not found**. [T5][T21]
  - Paid add-on: issue e-Bupot straight to DJP Coretax via Mekari Klikpajak, per locked payslip, one or bulk; status column shows Published. [T30]
  - Component mapping settings for the 1721-A1 lines. [T31]
- **Journal / GL:** Jurnal integration. You build Journal Entry templates: account rows, payroll components, debit or credit; filter by branch/org. Sync only after "Lock this Period". Debits and credits must balance. Partial sync failures show in the activity log. SAP integration also mentioned. [T32]
- **Summary reports:** Salary details, Salary details (yearly), Summary report (by department: basic, allowances, deductions, THP), Salary recapitulation, Salary detail compare (vs last period), Daily allowance and deduction. [T5]

### 1.6 Audit and access
- Payroll detail page shows "Date and Last run by". Approval history shows requester, approver and time of each action. [T3]
- Component updates keep request history; employee history tab. [T8]
- An "activity log" is mentioned for Jurnal sync. [T32] A general who-changed-what audit log for payroll: **not found**.
- Employees see their own payslips in ESS once published (web: download PDF; mobile: "My Payslip" menu). They can download 1721-A1, 1721-VI etc. in ESS after HR clicks "Publish 1721-A1". [T26][T33][T21]

---

## 2. CATAPA

### 2.1 Payroll run lifecycle
- **Period and cut-off.** Employees sit in a **Paygroup**. A paygroup can be monthly or weekly. For weekly paygroups you also pick a cut-off period at run time. [C1] Reports date the regular run by the "end date of the payroll period (cut-off date)". [C6] Where the monthly cut-off dates are configured: **not found** in docs read.
- **Before a run**, each employee needs tax membership, BPJS memberships (if any), a tax migration file for mid-year joiners, and a **Salary Decree** (SK Gaji). No decree = salary cannot be processed. [C1]
- **Seven steps** (Regular Salary Process): [C1]
  1. (Optional) Upload "editable" salary items (irregular amounts).
  2. (Optional) Correct BPJS premiums.
  3. (Optional) Enter Additional Income (bonus/THR, compensation, other income).
  4. Run the Regular Salary Process: pick paygroup, month, employees. It calculates payroll, BPJS, tax and additional income together. Rows move from *Unprocessed* to *Processed*. Failures go to an *Unprocessable* tab with the reason.
  5. Check Salary Process Result (tabs: Payroll, BPJS TK, BPJS Kesehatan, Tax).
  6. Salary Payment: pick month, payment date, employees, and the company bank account.
  7. Salary Export: generate the bank file.
- The detail screen shows "Employee Effective Days" vs "Normal Effective Days" (the pro-rate inputs). [C1]
- **Lock / unlock.** Payroll Policy has a switch "Allow cancelling processed salary payments". Yes = a Cancel button (cancel > edit > re-process). No = payment is locked and cannot be cancelled. [C2]
  - Per salary item, "Rewriteable Amount" decides if the amount can still be changed after the payroll process. [C12]
- **Who approves.** Salary changes (Salary Decrees) can need approval, or be auto-approved (policy switch). Decree numbers can be manual or automatic with a format and yearly reset. [C2] Loans follow an approval policy. [C8] A sign-off step for the whole payroll run: **not found**.
- **Retro / backpay.** A separate **Retroactive** process recalculates past months. Example: a raise effective 1 January, approved in May, so January-April are recalculated. [C11]
  - Only items flagged Retroactive = Yes are included.
  - Retro can be paid on a different date from the regular run.
  - To also correct BPJS, run Retroactive **before** that month's regular run. After the regular run, the BPJS premium can no longer be adjusted for the retro income.
  - Blocked while any Salary Decree is "Waiting for Approval".
- **THR / bonus.** Separate "Additional Income Entry" with groups: Bonus/THR, Compensation money (PKWT end), Other income. [C3]
  - THR/Bonus date = the cut-off for the calculation. Payment date = same as salary (paid together) or a different date.
  - Optional pro-rating by service under 1 year: by month (e.g. 2/12) or by day (e.g. 74/365).
  - "Calculate tax immediately": Yes = tax now; No = tax deferred to the next regular run.
  - Tax for separately paid income uses the last processed payroll as reference. It is recalculated in the next regular run, and any difference is settled in that month, not at year end.
  - Irregular-tax treatment only applies to items mapped to tax item 07 (tantiem, bonus, gratification, THR).
- **Leavers.** Pro-rating applies to people who resign mid cut-off. [C10] Severance is a separate process (UP, UPMK, UPH under PP 35/2021) with final-tax rates per PMK 16/2010 (0% to 50M, 5%, 15%, 25%). Tax method and payment date are chosen per batch. [C7] Since July 2025, final-tax items (e.g. severance) can also be paid inside the regular run. [C12]

### 2.2 Components
- **Salary Design** = item groups, item master, templates, items by job level, items by job title, custom items. [C12]
- Per salary item: Type; Category (Income / Deduction); Rewriteable Amount; **THP** (Yes = affects cash paid; No = non-cash, e.g. employer BPJS); **Taxable**; **Final Tax** (only for Individual, Editable or Custom types); **Tax Item** (1721-A1 line mapping); Natura type (only for tax item 06); Tax Method override (Gross / Gross Up / Netto) for employees on a mixed method. [C12]
- Templates hold the item list per division. Items in a used template cannot be edited or deleted, only added. New Individual/Job/Formula items take effect only after a new Salary Decree. [C12]
- **One-off amounts:** "Editable" items uploaded per run, and Additional Income entries with Massive Update (Excel). [C1][C3]
- **BPJS base flag:** a per-item "BPJS base" flag is **not found** in docs read. Custom BPJS rules need CATAPA customisation. [C12]
- **Loans:** Loan Management. Disbursement = an add-on income item. Installment = an add-on deduction item. Loan types have limits, max installment months, first-installment period, interest settings, and eligibility. Requests can come from ESS and go through approval. Disbursement can be combined with salary or paid separately. Restructuring is supported. [C8]

### 2.3 Pro-rating and unpaid absence
- Triggers: joiner mid cut-off, leaver mid cut-off, salary change mid cut-off. [C10]
- Salary change mid-period: "Use new salary" or "Proportional" (old and new rates split by days). [C2][C10]
  - Docs example (calendar days): 15/31 × 5,000,000 + 16/31 × 6,000,000 = 5,516,129.03. [C10]
- Divisor per paygroup: [C10]
  - Based on calendar day (e.g. 31 in March, 30 in June).
  - Based on working day (working days set on the paygroup; **default Mon-Fri**). With the Time Management module, holidays can be included or excluded.
  - Calendar day per fixed number.
  - Working day per fixed number.
  - Docs example: Aug 2022, Mon-Fri, one holiday. Joiner on 15 Aug, 10M salary: 12/22 × 10M = 5,454,545.45 (holiday excluded) or 13/23 × 10M = 5,652,173.91 (holiday included).
- Which divisor is the default: **not found** (only the working-day default Mon-Fri is stated).
- Unpaid absence deduction method: **not found** in docs read.

### 2.4 Tax and BPJS
- Tax methods: Gross, Gross Up, Netto, and mixes (Gross-Gross Up, Gross Up-Gross, Gross & Netto). [C12][C5][C13]
- TER: the BPMP export fills "Tarif" from the TER rate of the gross income. [C5]
- Mid-year joiners: tax migration file for prior income. [C1]
- Non-NPWP penalty is a separate column in the full payroll report. [C6]
- **DTP 2026:** supported. The docs cite PMK 10/2025, 72/2025 and **PMK 105/2025 (Jan-Dec 2026)**, with worked examples for Gross, Gross Up, Netto and Gross-Gross Up. Key rules shown: fixed regular gross ≤ 10M; bonuses and a later raise do not remove eligibility; a mid-year joiner's December over-withholding is not refunded. Coretax exports get "DTP" in the "Fasilitas" column (BPMP, BPA1, BP21). [C13]
- BPJS: a "correct BPJS premium" step before the run. Process results have BPJS TK and BPJS Kesehatan tabs. [C1] JKK risk class setup, JP cap value, Kesehatan cap value: **not found** in docs read.

### 2.5 Outputs
- **Payslip:** items flagged THP show as cash income/deductions; non-THP items (e.g. employer BPJS) are separate. Admin can choose whether non-THP items and zero-value items show on the payslip. [C12][C2] A company info and logo setting exists. [C2] Full line-by-line layout: **not found**.
- **Delivery and password:** ESS "Payslip & Tax Slip" menu. [C9] Admin can turn on "Payslip using password protection" and set a **password format** (the format codes are only in a screenshot; I could not read them). [C16] The employee can change the password in ESS Settings, or reset it to the CATAPA default. The default is shown in the ESS Salary tab. [C17]
- **Bank files** (Salary Export, one company account at a time or bulk ZIP, one format per bulk export): BCA Auto Credit, BCA eFES, BJB, BNI, BRI, BRI iBBIZ, BSI, CIMB Niaga, Citibank, HSBC (old/new), **KlikBCA Bisnis Payroll (old) and Multi Payroll (new)**, KBB Integrated Solution, **Bank Mandiri (txt and csv)**, Maybank, MNC, myBCA Bisnis, OCBC, Permata (txt/csv), BCA Syariah, Sinarmas. [C4] Column layouts: **not found** in docs read.
- **Payment detail report:** per company bank, with employee bank, account name, account number, THP, and IDR and foreign-currency amounts. [C15]
- **e-Bupot / Coretax:** Report > Tax > "e-Bupot & XML". Download XML (direct Coretax upload) or the Excel converter. Formats: **BPMP** (monthly, permanent employees; tax object codes 21-100-01 and 21-100-32), BPA1, BP21, BP26. Filter by KPP; "all KPP" gives a ZIP with one file per KPP. [C5]
  - **BPMP Excel columns (14):** NPWP Pemotong; Masa Pajak; Tahun Pajak; Status Pegawai (Resident/Foreign); NPWP/NIK/TIN (employee NIK); Nomor Passport (foreigners); Status (PTKP); Posisi (job title, max 50 chars); Sertifikat/Fasilitas (default "N/A"; "DTP" when DTP applies); Kode Objek Pajak; Penghasilan Kotor (for gross-up methods = gross + tax allowance); Tarif (TER); ID TKU (16-digit NPWP + "000000" for head office, or the 22-digit NITKU for a branch); Tgl Pemotongan. [C5][C13]
- **BPJS reports:** BPJS Kesehatan export in SIPP format exists. [C18] Other BPJS report list: **not found** in docs read.
- **Journal / GL export:** **not found.** Reports can be split by cost center. [C6]
- **Summary reports:** Full Payroll Report (1-12 months; per employee: income THP, deduction THP, income non-THP, deduction non-THP for each process: regular, transition, additional income, retro, loan, severance; tax allowance; tax paid by company; final tax; non-NPWP penalty; THP; **THP after rounding**; totals and grand total). Also monthly salary recap, salary-change recap, wage variance recap, retro recap and detail, regular-run detail, additional income detail, payment detail. [C6][C14]

### 2.6 Audit and access
- Salary Decrees are numbered and can need approval. There are reports for individual salary changes and wage variance. [C2][C14] A who-changed-what log for payroll: **not found**.
- Employees download payslips, tax slips, 1721-A1, 1721-VI and 1721-VIII in ESS. [C9][C19]

---

## 3. Gadjian
Gadjian has no public help centre that I could find. Facts below are from Gadjian's own product pages and blog (vendor marketing, lower confidence).

- **Lifecycle:** "process payroll in one click", linked to attendance. Run steps, approval, lock/unlock, retro: **not found**. [G1][G2]
- **Components:** default income items Gaji Pokok, THR, Uang Lembur. Income types: Fixed amount, Attendance-based, Output-based, Manual (typed in at each payroll). Each taxable item gets a 1721-A1 type. Deduction types: Manual, Fixed amount, Output-based (e.g. late fines). Each deduction has a "reduces PPh" flag. PPh 21, BPJS and unpaid leave are built-in deductions. [G3]
- **Loans:** "Deduction Hub" for kasbon, installments and other deductions. [G2][G1]
- **Pro-rating:** calendar days, actual working days, or a fixed assumed number of working days (e.g. 23 or 25). Default: **not found**. [G4] Absence deductions are calculated from attendance. [G2]
- **Tax/BPJS:** PPh 21/26 with Gross, Gross Up and Nett methods; BPJS TK and Kesehatan calculated automatically; THR by service length. TER, December, DTP 2026, JKK class, JP cap: **not found**. [G1][G2][G3]
- **Outputs:** payslip has two main columns, income and deductions; the difference is take-home pay. [G3] Payslips and payroll recaps download as PDF. [G2] "Instant Payment" transfers salary from the platform. [G2] Employees see payslips in the GadjianKu app, protected by username and password. [G3][G5] Bank file formats, BPJS reports, e-Bupot, GL: **not found**.
- **Audit:** **not found.**

---

## 4. GajiHub (by Kledo)
Sources: GajiHub FAQ pages (short how-to answers) and product pages.

- **Lifecycle:** three steps. (1) Create a payslip template in Settings > Payroll. (2) Set each employee's amounts ("Penyesuaian Gaji"). (3) Payroll > choose month and payslip > mark employees **"Siap Bayar"** (ready to pay) > "Bayar Gaji" > choose company account > download the bank CSV > confirm. [H1][H2]
  - Statuses seen: Siap Bayar, Sudah Bayar. A payslip in either status cannot be deleted. [H2]
  - **After payment, a payslip cannot be changed or cancelled.** Users must contact GajiHub support. [H3]
  - Approval step for the run: **not found**. Cut-off settings: **not found**.
- **Separate runs:** "Slip tetap" (monthly, must include Gaji Pokok, can be 0) and "Slip tidak tetap" (irregular, with its own start and end dates). THR uses a "slip tidak tetap" with the THR item. [H1][H4]
  - A slip can be split ("pecahkan slip gaji") so part is paid by transfer and part in cash. [H3]
- **Components:** income and deduction items; "dynamic" deductions with formulas (e.g. lateness); manual items imported per run from an Excel template; a per-employee BPJS contribution multiplier; JHT can be turned on or off. [H2][H3][H4]
- **Loans:** kasbon module exists; kasbon history blocks deleting a payslip. [H2][H5]
- **Pro-rating:** Settings > Payroll > Pro Rata, choose a rule. The rule options: **not found**. [H6]
- **Tax/BPJS:** Gross, Gross up, Nett (product page also says "mixed"). Withholder NPWP set in tax settings. Monthly withholding slip reports and 1721 e-SPT reports. BPJS TK and Kesehatan with JKK and JKM; employer/employee split adjustable. TER, December, DTP 2026, JP cap: **not found**. [H4][H7][H8]
- **Outputs:**
  - Payslip layout settings: company logo, attendance summary on/off, overtime calculation on/off, notes on/off (notes typed in during the run). [H1]
  - PDF download one by one or bulk. In the employee app, if a password is asked, it is **the same as the app login password**. [H1][H3]
  - Bank CSV via "Bayar Gaji". Supported company banks: BCA, Mandiri, CIMB, BRI, BNI, Permata, Nobu, DBS, BTPN. Columns: **not found**. [H4]
  - Export payroll to CSV/XLSX. [H2]
  - **Journal:** each paid payslip has "Lihat entri jurnal". COA mapping settings. Integration with Kledo accounting (salary expense, employee loans and installments). [H2][H4][H9]
- **Audit:** **not found.** Ex-employees' payroll can be viewed with a status filter. [H3]

---

## 5. LinovHR
Only product pages found; no public help centre. Lower confidence.

- **Lifecycle:** payroll periods monthly, weekly or daily, via "Payroll Group". Run "individually, by group, or others". Approval, lock, retro: **not found**. [L1]
- **Components:** eight sub-features: Payroll Component, Payroll Group, Component Calculation, Bonus Allowance (bonus and THR, bonus by performance score), Tax, BPJS, Payroll Process, Payroll Report. Allowances can be monthly or for a specific period. Linked to Time Management, Reimbursement and Loan modules. [L1]
- **Pro-rating / unpaid absence:** **not found.**
- **Tax/BPJS:** TER under PP 58/2023; recalculation in December or when an employee resigns; Gross, Gross-up, Net; **PPh 21 DTP**; withholding reports "ready for Coretax". BPJS Kesehatan and TK (JHT, JP, JKK, JKM, JKP), with wage caps and JKK risk levels. [L1]
- **Outputs:** payslips generated and sent automatically; component order on the payslip is configurable; bank CSV "according to the chosen bank"; e-payroll reports. [L1] Employees see payslip history and download PDFs in the ESS app. [L2]
- **Audit:** **not found.**

---

## 6. Features x products

Legend: Y = documented. P = partly / marketing claim only. - = not found in docs read (may still exist).

| Feature | Talenta | CATAPA | Gadjian | GajiHub | LinovHR |
|---|---|---|---|---|---|
| Separate attendance vs payroll cut-off | Y [T1] | P (paygroup cut-off) [C1] | - | - | - |
| Custom one-off cut-off for a month | Y [T1] | - | - | - | - |
| Several payroll schedules per company | Y [T1] | Y (paygroups) [C1] | - | Y (slip tetap/tidak tetap) [H1] | Y [L1] |
| Review screen before final run | Y [T2] | Y [C1] | - | - | - |
| Run approval (multi-layer) | Y [T4] | - (decree approval only) [C2] | - | - | - |
| Lock / unlock period | Y [T3] | Y (policy switch) [C2] | - | No: paid = final [H3] | - |
| Publish / unpublish payslips | Y [T3] | - | - | - | - |
| Backpay / retro | Y (backpay flag) [T8] | Y (Retroactive process) [C11] | - | - | - |
| Separate THR / bonus run | Y (Run THR) [T9] | Y (Additional Income) [C3] | P [G2] | Y (slip tidak tetap) [H4] | P [L1] |
| Leaver final pay / severance | Y [T11][T12] | Y [C7] | - | - | P (resign tax recalc) [L1] |
| Component taxable flag | Y [T10] | Y [C12] | Y [G3] | - | - |
| Per-component tax method | Y [T10] | Y (mixed methods) [C12] | - | - | - |
| BPJS base: choose components | Y [T10] | - | - | - | - |
| One-time items per run + import | Y [T15] | Y [C1][C3] | Y (manual) [G3] | Y [H2] | - |
| Effective-dated changes | Y [T8] | Y (Salary Decree) [C2] | - | - | - |
| Loans / kasbon in payroll | Y [T16] | Y [C8] | Y [G2] | Y [H5] | Y [L1] |
| Pro-rate: calendar / working / fixed divisor | Y (4 methods) [T18] | Y (4 methods) [C10] | Y (3 methods) [G4] | P [H6] | - |
| Gross / Gross-up / Net | Y [T17] | Y [C12] | Y [G3] | Y [H4] | Y [L1] |
| TER | Y [T20] | Y [C5] | - | - | Y [L1] |
| DTP 2026 (PMK 105/2025) | P (2025 rules shown) [T24] | Y [C13] | - | - | P [L1] |
| Payslip layout settings | Y [T25] | P [C2] | - | Y [H1] | P [L1] |
| Payslip PDF password | Y (birth date) [T27] | Y (configurable format) [C16] | P (login) [G3] | P (login pw) [H1] | - |
| Email payslips | Y [T20] | - | P [G5] | - | P [L1] |
| Employee self-service payslips | Y [T26] | Y [C9] | Y [G5] | Y [H1] | Y [L2] |
| Bank transfer file | Y (CSV) [T7] | Y (22 formats) [C4] | P (instant pay) [G2] | Y (CSV, 9 banks) [H4] | P [L1] |
| BPJS reports / SIPP | Y [T5] | P [C18] | - | P [H7] | - |
| e-Bupot / Coretax export | Y [T5][T30] | Y (XML + Excel, columns documented) [C5] | - | P (1721) [H8] | P [L1] |
| Journal / GL | Y (Jurnal, SAP) [T32] | - | - | Y (Kledo, COA) [H9] | - |
| Payroll summary / compare reports | Y [T5] | Y [C6][C14] | P [G2] | P [H2] | P [L1] |
| Who-changed-what audit log | P (approval history) [T3] | P (decree history) [C14] | - | - | - |

---

## 7. Must-have list for a portfolio HRIS payroll module (OPINION)

This is my recommendation for a small Laravel app, based on what the bigger products share. It is not taken from any one source.

1. **A payroll run record per period** with statuses: Draft > Calculated > (Approved) > Locked > Paid. Both Talenta and CATAPA keep runs as first-class records with a review step.
2. **Period with a start and end date** (default calendar month, allow 21st-20th). Store the dates on the run. Keep attendance cut-off separate if you have attendance.
3. **Recalculate freely while Draft. Lock blocks edits.** Unlock should need a reason and be logged. GajiHub's "paid = final" is simpler; Talenta's lock/unlock is friendlier. Pick one and be consistent.
4. **Corrections after lock go into the next run** as a "Koreksi / Rapel" line. Do not silently change a locked payslip. This mimics Talenta backpay and CATAPA retro in a simple way.
5. **Component master** with: type (earning / deduction / benefit), fixed vs one-time, taxable yes/no, part of BPJS base yes/no, pro-rate yes/no, shown on payslip yes/no, 1721-A1 mapping.
6. **Effective-dated salary and allowance history** per employee (like CATAPA's Salary Decree). Never edit the current amount in place.
7. **One-off adjustments per employee per run** (bonus, fines, corrections), with bulk Excel import.
8. **Pro-rating for joiners and leavers** with a company setting: calendar days, working days, or a fixed divisor. Use one formula for salary changes mid-period too.
9. **Unpaid leave deduction** using the same divisor choice, linked to leave records.
10. **Tax:** TER Jan-Nov, full annual calculation in December and in the leaving month; Gross as default, Gross-up and Net as options; PTKP locked at 1 January; DTP as a separate visible line.
11. **BPJS** with effective-dated rates and caps (JP cap changes in March), JKK risk class per company or location, and employee/company split.
12. **THR as its own run** (or a run type) that can be paid with or apart from salary.
13. **Payslip PDF** with: company header, period (with cut-off dates), employee ID, name, position, PTKP, NPWP/NIK; Earnings; Deductions; Take-home pay and bank account; Benefits (employer BPJS) as info only; attendance summary; note.
14. **Employee self-service** to view and download their own payslips only after publish. Optional PDF password (birth date default, like Talenta; let the employee change it).
15. **Exports:** a bank transfer CSV (start with one generic format and one bank, e.g. KlikBCA or Mandiri), a payroll summary (by department), a BPJS contribution report, and the **Coretax BPMP Excel** with the 14 columns listed in 2.5.
16. **Audit log:** who calculated, approved, locked, unlocked and published, and every component change with old and new values. None of the products documents this well, so it is a cheap way to stand out.
17. **Loans / kasbon** as installment schedules that create a deduction line each run, with payoff on resignation. Talenta makes HR do this by hand, so automating it is a small win.

---

## 8. Sources

Talenta (help-center.talenta.co)
1. [T1] Cut Off & Tax Settings — https://help-center.talenta.co/hc/en-us/articles/11346410764825
2. [T2] Run Payroll (New Interface) — https://help-center.talenta.co/hc/en-us/articles/11235650939673
3. [T3] Payroll History (New) — https://help-center.talenta.co/hc/en-us/articles/18882960963225
4. [T4] Payroll Approval — https://help-center.talenta.co/hc/en-us/articles/12525595790233
5. [T5] View Reports Overview (New) — https://help-center.talenta.co/hc/en-us/articles/40669391137561
6. [T6] Payroll History Overview — https://help-center.talenta.co/hc/en-us/articles/11200803328921
7. [T7] Pay Payroll with E-Banking — https://help-center.talenta.co/hc/en-us/articles/17536709451417
8. [T8] Update Payroll Component (New) — https://help-center.talenta.co/hc/en-us/articles/9133584187161
9. [T9] Run THR — https://help-center.talenta.co/hc/en-us/articles/11352408014105
10. [T10] Payroll Component Settings — https://help-center.talenta.co/hc/en-us/articles/11577189674009
11. [T11] Ex-Employee Allowance — https://help-center.talenta.co/hc/en-us/articles/11354961634329
12. [T12] Resign Compensation — https://help-center.talenta.co/hc/en-us/articles/9661725413017
13. [T13] Loan payments for resigning employees — https://help-center.talenta.co/hc/en-us/articles/11152389954713
14. [T14] One-Time component amounts (New) — https://help-center.talenta.co/hc/en-us/articles/11198950239897
15. [T15] FAQs - Payrolls — https://help-center.talenta.co/hc/en-us/articles/9352155855001
16. [T16] Record Loans — https://help-center.talenta.co/hc/en-us/articles/11151314622105
17. [T17] Employee Payroll Info — https://help-center.talenta.co/hc/en-us/articles/11159908928793
18. [T18] Pro-Rate Settings — https://help-center.talenta.co/hc/en-us/articles/11604310788633
19. [T19] Absence Deduction — https://help-center.talenta.co/hc/en-us/articles/42908973074329
20. [T20] Access Payslips on Talenta Web — https://help-center.talenta.co/hc/en-us/articles/12142571011097
21. [T21] Tax Report — https://help-center.talenta.co/hc/en-us/articles/12141989504665
22. [T22] BPJS TK NPP settings — https://help-center.talenta.co/hc/en-us/articles/11163310856857
23. [T23] Apply JKK Incentives — https://help-center.talenta.co/hc/en-us/articles/44994556038425
24. [T24] FAQs - PPh 21 DTP — https://help-center.talenta.co/hc/en-us/articles/52200578424729
25. [T25] Employee Payslip Settings — https://help-center.talenta.co/hc/en-us/articles/11616231818777
26. [T26] How to View a Payslip — https://help-center.talenta.co/hc/en-us/articles/9133828829593
27. [T27] Change Salary Slip Password — https://help-center.talenta.co/hc/en-us/articles/11421893203737
28. [T28] Mekari Payroll Disbursement / FAQs — https://help-center.talenta.co/hc/en-us/articles/17504524765721 and https://help-center.talenta.co/hc/en-us/articles/11810011936793
29. [T29] Disbursement via KlikBCA Bisnis — https://help-center.talenta.co/hc/en-us/articles/9289331968665
30. [T30] Issue e-Bupot — https://help-center.talenta.co/hc/en-us/articles/52138544631193
31. [T31] Component mapping for 1721-A1 — https://help-center.talenta.co/hc/en-us/articles/19409463126681
32. [T32] Integrate Talenta with Jurnal — https://help-center.talenta.co/hc/en-us/articles/12032460971033
33. [T33] View Payslip on Talenta Mobile — https://help-center.talenta.co/hc/en-us/articles/11231612095129

CATAPA (help.catapa.com/articles/...)
34. [C1] Regular Salary Process — https://help.catapa.com/articles/regular-salary-process-proses-gaji-reguler-93b5fc36-019b-435d-8028-dac8ee41b429
35. [C2] Payroll Policy — https://help.catapa.com/articles/aturan-penggajian-payroll-policy-bfc7cea3-02e1-4afa-9b49-5fdeb8a5ee49
36. [C3] Additional Income process — https://help.catapa.com/articles/cara-memproses-additional-income-penghasilan-tambahan-2312ca5b-cdc7-4bc9-856b-39323d7fa5c4
37. [C4] Salary Export bank formats — https://help.catapa.com/articles/format-file-berkas-transfer-bank-yang-didukung-oleh-catapa-12abba5f-f943-4134-9e45-b1c921502326
38. [C5] BPMP XML / Excel converter — https://help.catapa.com/articles/panduan-format-impor-xml-dan-converter-excel-bpmp-bukti-potong-bulanan-pegawai-d0fa8f0d-8a4e-4aba-ab6e-6e357bb5cfd3
39. [C6] Full Payroll Report — https://help.catapa.com/articles/full-payroll-report-laporan-penggajian-lengkap-f499fcde-cec4-4da0-a3c8-a4746077492e
40. [C7] Severance process — https://help.catapa.com/articles/cara-memproses-severance-pesangon-841c0211-dbcc-4cc8-b5c9-d2b61ca3de4c
41. [C8] Loan Management flow — https://help.catapa.com/articles/flow-penggunaan-catapa-loan-management-70322be4-d88f-4139-9164-4d2a1d3c0735
42. [C9] ESS overview — https://help.catapa.com/articles/ess-employee-self-service-catapa-d612912d-73fb-49ca-a6c1-33c683de9f49
43. [C10] Proportional Calculation — https://help.catapa.com/articles/apa-itu-proportional-calculation-perhitungan-prorata-4e6396fb-9aaa-4e1d-aa49-26cb2b1add42
44. [C11] Retroactive — https://help.catapa.com/articles/apa-kegunaan-menu-retroactive-retroaktif-ce8d47a5-e971-405c-956c-3243e335adc1
45. [C12] Salary Design — https://help.catapa.com/articles/setup-salary-design-pengaturan-desain-gaji-6afe9dfd-97a2-4e3f-93a1-cc4935c6bdc4
46. [C13] PPh 21 DTP 2025-2026 (padat karya) — https://help.catapa.com/articles/insentif-pph-21-dtp-tahun-2025-dan-2026-industri-padat-karya-019a6956-01ba-7670-8ba8-7936f923c48c
47. [C14] Payroll report types — https://help.catapa.com/articles/jenis-jenis-laporan-penggajian-di-catapa-b43bfeb8-074f-4b02-b886-789ebfc06db9
48. [C15] Payroll Payment Detail — https://help.catapa.com/articles/payroll-payment-detail-detail-pembayaran-penggajian-3354d2cf-84f3-4742-93fd-c4ff5d6e37d6
49. [C16] ESS Configuration for payslip password — https://help.catapa.com/articles/ess-configuration-konfigurasi-ess-untuk-payslip-tax-slip-slip-gaji-slip-pajak-b942efbb-5673-482a-86fb-c8a340939a75
50. [C17] Change / reset payslip password — https://help.catapa.com/articles/bagaimana-cara-mengubah-atau-mereset-password-payslip-pada-ess-53d51136-e07c-437e-8487-91d14bca9b72
51. [C18] BPJS Kesehatan export in SIPP format (title only, not read) — https://help.catapa.com/articles/ekspor-data-bpjs-kesehatan-ke-dalam-format-sipp-21beb2c8-2211-4e2b-a211-19e034a6a314
52. [C19] Download 1721-A1/VI/VIII from ESS (search snippet) — https://help.catapa.com/articles/download-1721-a1-1721-vi-dan-1721-viii-dari-ess-5e4a55bf-4a2e-4922-85ab-e7bd248df1cc

Gadjian (vendor pages and blog)
53. [G1] Payroll system (EN) — https://www.gadjian.com/en/features/payroll-system
54. [G2] Aplikasi Penggajian Karyawan (ID) — https://gadjian.com/features/aplikasi-penggajian-karyawan
55. [G3] Cara membuat slip gaji di Gadjian (blog, 2021) — https://www.gadjian.com/blog/2021/08/27/cara-membuat-slip-gaji-di-gadjian/
56. [G4] Cara menghitung gaji prorate 2026 (blog) — https://www.gadjian.com/blog/2026/05/18/cara-menghitung-gaji-karyawan-prorate/
57. [G5] GadjianKu employee app — https://www.gadjian.com/features/aplikasi-mobile-karyawan

GajiHub (FAQ and product pages)
58. [H1] FAQ tag: Slip Gaji — https://gajihub.com/faq/tag/slip-gaji/
59. [H2] FAQ category: Payroll — https://gajihub.com/faq/kategori/payroll/
60. [H3] FAQ category: Payroll, page 2 — https://gajihub.com/faq/kategori/payroll/2/
61. [H4] FAQ category: Pengaturan Payroll — https://gajihub.com/faq/kategori/pengaturan-payroll/
62. [H5] Kasbon page (linked from site menu; not read) — https://gajihub.com/kasbon/
63. [H6] FAQ: Pro rata — https://gajihub.com/detail-faq/apakah-gajihub-memiliki-perhitungan-pro-rata-untuk-payroll-karyawan/
64. [H7] BPJS page — https://gajihub.com/bpjs/
65. [H8] Kelola PPh 21 page — https://gajihub.com/kelola-pph-21/
66. [H9] Akuntansi (Kledo integration) — https://gajihub.com/akuntansi/

LinovHR (vendor pages)
67. [L1] Payroll module — https://www.linovhr.com/en/payroll-modul/
68. [L2] ESS module — https://www.linovhr.com/en/ess-modul/

Notes on method: Talenta article bodies were read in full through the public Zendesk article API (same text as the web pages). CATAPA, Gadjian, GajiHub and LinovHR pages were read with a page extractor. Screenshots were not read, so anything shown only in images (e.g. CATAPA password format codes, Talenta bank list) is marked not found. Mekari Jurnal/Sleekr docs were not used beyond the Talenta-Jurnal integration article.

