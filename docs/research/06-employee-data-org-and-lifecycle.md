# Review: what a Mini HRIS employee module needs for Indonesia (Nov 2026)

Scope: what an Indonesian HRIS keeps as employee master data, how it models the organisation and the employee lifecycle, and what UU PDP requires, compared against the current Laravel `employees` and `departments` tables. Today is 10 Nov 2026. UU 27/2026 Pelindungan Ketenagakerjaan has applied since 28 Oct 2026. UU PDP 27/2022 applies now, and PP 33/2026 takes effect 16 Jan 2027.

Confidence legend: a claim with a numbered citation was checked against a fetched page. Where the primary source was the BPK PDF, the article numbers were read from the PDF text. Claims marked `[unverified]` come from general knowledge or from design judgement. They were not checked against a source.

---

## 1. Employee master-data fields and why each is needed

| Field | Why it is needed | Validation rule |
|---|---|---|
| **Legal name (as on KTP)** | Used on payslips, tax and BPJS reports, so it must match the official ID.[11] | Keep the legal name separate from any nickname or display name. |
| **NIK (KTP)** | The single identity number. Payroll vendors require it for PPh 21 when the employee is an Indonesian citizen.[11] KantorKu's migration guide checks that no person has two different NIKs.[17] | 16 digits: province (2) + kab/kota (2) + kecamatan (2) + birth date DDMMYY + sequence (4). For women the DD part is the day **+40**.[8] Cross-check digits 7–12 against `birth_date` and `gender`. The region code does not change when the person moves.[8] Make it unique across the employees table. |
| **Citizenship / nationality** | KTP is required only for Indonesian citizens. Foreign staff need a passport or KITAS instead.[11] | Enum `WNI`/`WNA`. If WNA, make NIK nullable and require a passport number. |
| **NPWP** | NIK has been usable as NPWP for resident individuals since 14 Jul 2022 (PMK 112/2022). Coretax only handles 16-digit NPWPs.[6] NIK only becomes an NPWP once DJP activates it, either on registration or ex officio.[6] | 16 digits. Old 15-digit NPWPs: store them, but convert or flag them. Non-resident individuals and companies get a leading 0 to make 16 digits.[6] Keep `npwp` as a separate nullable column plus a flag such as `npwp_is_nik`. StaffAny marks NPWP as optional.[11] |
| **KK number** | Family card number. It backs up dependant claims for PTKP and BPJS family membership.[11] | 16 digits: region (6) + issue date DDMMYY (6) + sequence (4).[9] The whole family shares one KK number, so it is **not unique** per employee.[9] |
| **BPJS Kesehatan number** | Health insurance (JKN) membership. Shown as an optional field next to the KTP in payroll setup.[11] | 13 digits, assigned for life.[10] The source is secondary news, so treat this as medium confidence. |
| **BPJS Ketenagakerjaan (KPJ) number** | Social security programmes (JHT, JKK, JKM, JP).[11] | 11 digits.[10] Medium confidence. Validate as numeric, and warn rather than block if the length is wrong `[unverified]`. |
| **PTKP status + dependants** | Sets the non-taxable income threshold for PPh 21. Statuses are TK/x, K/x and K/I/x, with at most 3 dependants. Dependants must be blood or in-law relatives in the direct line, or adopted children; siblings do not count.[7] Status is set **at the start of the tax year**.[7] | Enum of 12 values (TK/0–3, K/0–3, K/I/0–3). Derive it from marital status and the dependants table, and store it per tax year. Talenta provides a "PTKP Status Adjustment" import.[12] |
| **Religion** | THR Keagamaan is paid once a year, at **each worker's own religious holiday**.[25] It must be paid no later than 7 days before that holiday.[31] Without religion, the system cannot schedule THR. | Enum of the 6 official religions plus "Kepercayaan" `[unverified]`. Under UU PDP Pasal 4(3) religion is *general* personal data.[2][22] GreatDay HR lists it as specific data.[23] The two readings conflict, and the law's text takes precedence. Restricting access is still sensible. |
| **Gender, birth place and date** | Gender can be cross-checked against the NIK.[8] Birth date drives retirement and contract-age reports[27] and birthday widgets. | Gender is general data under UU PDP.[2] |
| **Marital status** | Needed for PTKP (K vs TK).[7] It is collected at onboarding together with dependants "for accurate PPh 21".[19] | General data.[2] Keep a history, because it changes and PTKP is fixed per tax year.[7] |
| **Address: KTP vs domicile** | Onboarding forms ask for the domicile address separately from the KTP data.[19] The KTP address is the legal one. The domicile address is where the employee is reachable or is placed, for example a plantation estate `[unverified]`. | Two address blocks, each with province, city, district, postal code and street. Talenta validates postal codes as numeric on add, import and update.[30] |
| **Emergency contact** | Standard in onboarding and in Talenta's Personal Data tab.[14][19] | Child table with name, relationship and phone. This is a third person's personal data, so keep it minimal `[unverified]`. |
| **Family members** | Talenta has a separate Family tab that can be imported.[14] It backs PTKP dependants and BPJS family coverage. | Child table with name, relationship, NIK, birth date, `is_tax_dependant` and `is_bpjs_covered`. Children's data is *specific* data under UU PDP ("data anak").[2] |
| **Bank name, account number, holder name** | Payroll transfer. The holder name should match the passbook.[19] KantorKu's cleansing step checks that every account number is correct.[17] Payment columns in vendor templates are Bank, Bank Account Name and Bank Account Number.[11] | Numeric, about 8–20 digits, with length varying by bank `[unverified]`. Personal financial data is specific data. The elucidation covers bank balances and card data,[2] so whether a bare account number counts is a matter of interpretation. Treat it as sensitive regardless `[unverified]`. |
| **Education** | Talenta has an Education & Experience tab, and education, informal education and working-experience records can be bulk-imported.[30] Dashboards break headcount down by education.[27] | Child table with level (SD…S3), institution, major, graduation year and an ijazah file. |
| **Employment history inside the company** | Promotion, mutation, rotation, demotion and status changes are recorded as dated "transfers" so there is a history of employment data.[13] Once a transfer is submitted, the employment data cannot be edited directly.[13] | `employee_movements` table (see §7). |
| **Contract history (PKWT)** | PKWT max 2 years, extended at most twice, ≤1 year each.[1][3] Written notice of extension is due ≥7 days before the end date.[1] The PKWT must be registered within 3 working days of signing.[3] Compensation is payable when it ends.[3][4] | `employment_contracts` table: number, type, start, end, sequence, registration date, signed PDF. |
| **Job grade / level / class** | Talenta transfer fields include Job Position, Job Level, Grade and Class.[13] | Lookup tables. |
| **Cost center** | Transfer fields include Cost center and Cost center category.[13] | Lookup table. |
| **Work location / branch** | Each employee has a Branch. Several transfers in one payroll period are allowed only while the branches share one NPWP (parent branch).[13] Branch tax IDs are now NITKUs.[6] | `branches` table with `nitku`. |
| **Legal entity (PT)** | Payroll requires a Business Entity, which decides which legal entity runs the employee's payroll.[11] Talenta supports multi-company groups.[12] | `companies` table with NPWP and BPJS registration numbers. |

---

## 2. Org structure modelling

- **Hierarchy.** Talenta models the organisation as a tree of units. Each unit has a code, a name and a *parent organization*. Units can be imported and set inactive.[15] Branch is a **separate** dimension from the organisation tree.[13] Multi-company groups share one employee directory.[12]
- **Position vs person.** The movement record carries the full assignment: Branch, Organization, Job Position, Job Level, Grade, Class, Cost center, Approval line, **Manager**, SBU and custom fields, each with an effective date.[13] In practice the *assignment* (person × position × unit × manager × period) is a dated row. It is not just a set of columns on the person. Recommended model for the Mini HRIS `[unverified]` (design):
  - `companies` (PT) → `branches` (estate, mill, regional office, HQ; with `nitku`) and `org_units` (self-referencing `parent_id`: division → department → section) → `positions` (a slot inside an org_unit with `job_grade_id` and `reports_to_position_id`, optional headcount budget).
  - `employee_assignments` holds employee, position, unit, branch, cost center, grade, `manager_employee_id`, `effective_from`, `effective_to`. The current row is the one with `effective_to IS NULL`.
  - Reporting line: store `manager_employee_id` on the assignment, as in Talenta's "Manager" field.[13] Optionally also store `reports_to_position_id` so the structure survives a vacancy.
- **Approval line** is a separate concept from the manager.[13] One table such as `approval_chains` is enough for a demo.
- For a palm-oil group with several PTs, estates and mills, **company + branch + org_unit + cost center** is the minimum. Using Department alone will not support plantation reporting `[unverified]`.

---

## 3. Employee lifecycle

**Onboarding.** Talenta has separate pages for "New joiner submission", "Onboarding" and "Offboarding".[12] Gadjian's checklist:
- At least H-7 before the start date, collect: name as on KTP, NIK, birth place and date, domicile address, phone and email, marital status and dependants, emergency contact, bank details, NPWP and PTKP, and a signed data-accuracy statement with **PDP processing consent**.[19]
- Documents: KTP scan (mandatory), KK, latest ijazah, photo, previous-employer letter, and the contract signed by both parties.[19]
- Collecting late is a known failure: account numbers or NPWP arrive after payroll has run, and BPJS registration slips.[19]

**Probation (UU 27/2026).**
- **PKWT may not require probation.** If a probation clause is included it is void, and the period still counts as service (Pasal 86).[1][3][4]
- **PKWTT may have probation of at most 3 months** (Pasal 92). During probation the employer must pay at least 75% of the position's wage, and never less than the minimum wage. It must also provide social security.[1]
- The probation terms must be in the PKWTT or the written appointment letter. If they are not, there is no probation. Probation counts as service.[1]
- The employer must appoint workers who pass probation as PKWTT.[1]
- System rule: block `probation_end_date` for PKWT. For PKWTT, require `probation_end_date ≤ join_date + 3 months` and a wage of at least 75%.

**PKWT expiry and extensions.**
- Initial term ≤2 years, at most 2 extensions of ≤1 year each, so ≤4 years in total (Pasal 82(2)).[1][3][4]
- Written extension notice ≥7 days before the end (Pasal 82(3)).[1]
- PKWT must be written in Indonesian and Latin script (Pasal 83).[1] An unwritten PKWT becomes PKWTT by law (Pasal 85).[1]
- PKWT is limited to work that ends within a set time. Using it for permanent work converts it to PKWTT (Pasal 87).[3][4]
- Registration with the government within 3 working days of signing (Pasal 87(3)).[3]
- Compensation (uang kompensasi) when the PKWT ends (Pasal 88).[3]
- Talenta still has a ">5 years PKWT" alert based on MK 168/PUU-XXI/2023.[13] That is outdated against the new 4-year limit.[3] A Mini HRIS that implements the 4-year rule would show current knowledge.
- KantorKu advertises contract-expiry notifications and a compensation calculator.[18]
- Detailed PKWT rules go to a PP (Pasal 91).[1] Implementing regulations are due within 1 year of 28 Oct 2026.[5]
- The transitional chapter (Pasal 300–306) has no explicit rule for PKWT signed *before* 28 Oct 2026. It covers disputes, apprenticeships, labour inspection and outsourcing. How the 4-year cap applies to running contracts is therefore `[unverified]`, pending the PP.

**Resignation / termination.**
- Resignation requires a written request **≥30 days before** the resignation date, no binding service bond (ikatan dinas), and continued duties until that date. This appears under the termination-reasons article of UU 27/2026 (Pasal 230; ayat number `[unverified]`).[1] The same rule existed before (one-month notice).[21]
- Store: `resignation_submitted_at`, `resign_date` / `effective_date`, `last_working_day`, `exit_type` (resign / PKWT ended / PHK by reason / retirement / death), `exit_reason`, `eligible_for_rehire`, and `notice_days` (computed, with a warning if < 30).
- Talenta supports **Mass Resign (Import)**.[12]
- Offboarding checklist: approved resignation letter; final prorated pay, THR prorata and severance where applicable; revoke email and app access; back up data; exit interview; return assets (laptop, phone, access card, vehicle) and settle loans; paklaring (work certificate).[20]

**Rehire and history.**
- Never hard-delete. KantorKu's migration advice is to remove resigned staff from the *new* system's licence count.[17] That is a licensing choice, not a record-keeping one. Keep them as inactive.
- UU PDP Pasal 43 requires deletion when data is no longer needed, subject to other laws.[2] Tax and bookkeeping documents must be kept 10 years (UU KUP 28(11)).[26] So: soft-delete or deactivate, keep employment, payroll and tax records 10 years, then anonymise; purge optional data earlier (see §5) `[unverified]` (policy design).
- Rehire: a new `employment` record (new join date and contract) on the same `person`/NIK. Reuse the employee number or issue a new one, as policy decides `[unverified]`.

**Documents.** KTP scan, KK, ijazah, photo, signed contract, transfer SK/attachments (Talenta accepts pdf, jpg, png, docx and similar, up to 10 MB per transfer).[13][19] Put them on a private disk and serve them through signed or authorised routes.

**Interns.** UU 27/2026 treats Pemagangan as part of the training system, under an *apprenticeship agreement* (perjanjian pemagangan).[1] `intern` should therefore be a separate engagement type with its own agreement. It should not be an employment-status value parallel to PKWT and PKWTT `[unverified]` (interpretation).

---

## 4. Bulk import templates and validation

- **Flow used by vendors:**
  1. Download a template, generated for the selected employees.
  2. Fill it in, leaving blanks for columns that are not being updated.
  3. Upload it and confirm ("I understand").
  4. Read an **import summary that lists failed rows with the reason**, fix them and re-upload.
  5. The import runs in the background, with progress shown in notifications.[11]
- **Columns StaffAny requires for Indonesian payroll:** Legal Name, Entity, Effective Pay Period, Basic Rate, Prorate basis, Working Days Setting, Tax Year, Tax Calculation Method (Gross / Gross-up / Netto / No Tax), PTKP Status, Employment Status, Citizenship, KTP Number, Nationality. If paid by transfer: Bank, Bank Account Name, Bank Account Number.[11] NPWP, KK, BPJS Kesehatan and BPJS TK are optional.[11] KTP is required only when Citizenship = Indonesia Citizen.[11]
- **Talenta** splits imports by topic: new employees; bulk update of general info, emergency contact, family, education, informal education, experience and custom fields; mass resign; prorate; PTKP status adjustment; employee transfer bulk import; organisation import.[12][13][15] It validates field formats, for example numeric postal codes on add, import and update.[30] Employee IDs can be auto-generated from a format that includes a join-date component, with periodic sequence resets.[16]
- **Pre-import cleansing (KantorKu go-live):**
  - Remove ex-employees.
  - Check for duplicate NIKs.
  - Verify that NIK, NPWP and bank account are present and correct.
  - Standardise formats such as dates.
  - Back up the cleaned master file to encrypted storage.
  - Restrict access to the migration file.
  - After import, reconcile counts (100 rows in Excel = 100 in the dashboard).[17]
- **Suggested Laravel implementation** `[unverified]` (design): `import_batches` (file, user, status, totals) and `import_batch_rows` (row number, raw JSON, errors JSON, status). Validation runs in two passes: a dry-run preview that reports every error, then a commit inside a transaction. The error report is downloadable with one column of reasons per row. Rows are upserted by `employee_number` or NIK.

---

## 5. UU PDP requirements for HR data

- **Specific (sensitive) data** under Pasal 4(2): health, biometric, genetic, criminal records, **children's data**, **personal financial data**, and others set by law.[2][22]
- **General data** under Pasal 4(3): full name, gender, nationality, **religion**, marital status, and data combined to identify a person.[2][22]
- For HRIS fields:
  - Sensitive: medical certificates and sick-leave diagnoses, fingerprint or face attendance, SKCK, and dependent children's records.[2]
  - Bank and salary data are disputed. GreatDay HR lists bank account and payroll as *general* data and "financial history" as specific.[23] The law's "personal financial data" (Pasal 4(2)(f)) is defined to include bank balances.[2] Treat them as sensitive anyway `[unverified]`.
  - NIK, KK and NPWP are identifiers. They are general data, but they are high-risk when leaked and should be treated as confidential `[unverified]`.
- **Lawful basis.** Consent is one basis among several. Others are performing a contract with the data subject and meeting a legal obligation of the controller (Pasal 20(2)(a)–(c)).[2] Payroll, tax and BPJS data rest on contract and legal obligation. Optional data (photo in directory, emergency contacts, marketing) is better on explicit consent `[unverified]` (interpretation).
- **Consent and notice.** Consent must be free, informed, specific and unambiguous. Before consent the employee must be told the legal basis, purpose, data types, **retention period**, processing duration and their rights.[22] PP 33/2026 adds that consent must be provable and withdrawable (Arts 30, 32–37).[24] Gadjian's onboarding form bundles a consent statement.[19] Store `consents` with version, timestamp and withdrawal.
- **Access control and confidentiality.** Controllers must protect data with technical and operational measures sized to its risk (Pasal 35). They must keep it confidential (Pasal 36) and prevent unauthorised access (Pasal 39).[2] KantorKu restricts sensitive files to key HR staff.[17] Talenta lets admins set view/edit roles for transfers.[13] Proposed roles `[unverified]`:
  - `hr_admin`: full access.
  - `hr_staff`: no salary or bank data.
  - `manager`: own team, no NIK, bank or salary.
  - `employee`: self only.
  - `auditor`: read-only.
- **Masking in UI** `[unverified]` (no regulation prescribes a format; it follows from Pasal 35/39): NIK `3201••••••••0003`, bank `••••••7890`, NPWP the same as NIK. Reveal on a permission check, and log every reveal.
- **Encryption at rest** `[unverified]` (best practice under Pasal 35): use Laravel `encrypted` casts on NIK, NPWP, KK, BPJS numbers and bank account. Add **blind-index** hash columns (`nik_hash`) so uniqueness and lookup still work. Store document scans on a private disk.
- **Audit trail.** Controllers must record **all processing activities** (Pasal 31)[2] and keep a record of processing activities (PP 33/2026 Art 74).[24] Data subjects may request the **processing trail** of their data (Pasal 32).[2] So log who viewed, revealed, exported, changed or deleted personal data, with old and new values for changes.
- **Data-subject requests.**
  - Right to correct (Pasal 6) and to access and copy (Pasal 7).[2]
  - The controller must correct within **3×24 hours** (Pasal 30) and give access within **3×24 hours** (Pasal 32).[2]
  - Rights to delete and to withdraw consent (Pasal 8–9).[2]
  - Implement a `data_subject_requests` table with type, status and due timestamp, plus an ESS "request correction" flow.
- **Retention.** No fixed HR retention period was found in UU PDP. Data must be deleted when it is no longer needed for its purpose, on withdrawal of consent, or on request, "in accordance with laws" (Pasal 43).[2] The tax 10-year rule[26] justifies keeping payroll and tax records. Proposed policy `[unverified]`:
  - Core employment, contract and payroll records: 10 years after exit.
  - KTP/KK scans, emergency contacts and family records not needed for tax: purge 1–2 years after exit.
  - Recruitment data of rejected candidates: short period.
- **Breach.** Written notice to data subjects and the authority within **3×24 hours** (Pasal 46).[2][24]
- **DPIA.** PP 33/2026 requires a DPIA for high-risk processing, including processing of specific data and large-scale processing (Art 120(2)).[24] An HRIS with biometric attendance or health data likely qualifies `[unverified]` (interpretation).

---

## 6. Common HR dashboard widgets and reports

- Total employees, **new hires**, and **leaving** (in the resignation process): Talenta's employee dashboard.[12]
- Lists of **upcoming retirements** and **contracts ending soon**. Headcount distribution by gender, age and education.[27]
- Executive view: headcount by gender, role and **contract type**.[28]
- Contract-expiry alerts.[18] Use 30/60/90-day buckets, and flag any PKWT whose 7-day extension-notice deadline is near.[1]
- Recommended set for the demo `[unverified]` unless cited:
  - Headcount by company, branch, department and employment status, plus a trend.
  - Turnover rate = separations ÷ average headcount × 100, monthly and YTD, split voluntary vs involuntary.
  - New hires this month.
  - Contracts expiring in 30/60/90 days.
  - Probation ending (PKWTT ≤3 months).[1]
  - PKWT approaching the 4-year cap.[3]
  - Birthdays this month and work anniversaries (1/5/10 years).
  - Retirement in the next 12 months.[27]
  - Data-completeness widget (missing NIK, NPWP, bank, BPJS). Vendors show missing-field warnings per employee.[11]
  - Upcoming THR by religion.[25]

---

## 7. Gaps in the current employee module (ranked) with schema suggestions

Current module: `employees(employee_number, name, email, phone, department_id, position, employment_status[permanent|contract|intern], join_date, base_salary, ptkp_status, is_active)` and `departments(code, name)`.

1. **No contract history, and the PKWT rules are not modelled.** This is the highest legal risk under UU 27/2026.[1][3]
   - New `employment_contracts` table: `id, employee_id, contract_number, type enum(pkwt,pkwtt), sequence (0=initial,1,2), start_date, end_date nullable, probation_end_date nullable, extension_notice_sent_at, registered_at, registration_ref, compensation_paid_at, file_path, status`.
   - Rules: PKWT term ≤2 years; extensions ≤2, each ≤1 year; total ≤4 years; no probation on PKWT. PKWTT probation ≤3 months.
   - Rename the `employment_status` values to `pkwtt|pkwt` and move `intern` to a separate engagement type.[1]
2. **No identity or statutory fields, so payroll, PPh 21 and BPJS are blocked.**[11]
   - Add to `employees`: `legal_name, nik (encrypted) + nik_hash unique, citizenship, passport_no, npwp (encrypted, 16) + npwp_is_nik, kk_number (encrypted), bpjs_kes_no, bpjs_tk_no, birth_place, birth_date, gender, religion, marital_status`.
   - Validators: NIK 16 digits and consistent with birth date/gender[8]; NPWP 16 digits[6]; KK 16 digits[9]; BPJS Kesehatan 13 and BPJS TK 11 digits as warnings.[10]
3. **No org hierarchy, branch, legal entity or reporting line.** Department plus a free-text position cannot represent a multi-PT plantation group.[11][13][15]
   - New `companies(code, name, npwp, bpjs_reg_no)`, `branches(company_id, code, name, type, nitku, address)`, `org_units(company_id, parent_id, code, name)` (or add `parent_id` and `company_id` to `departments`), `positions(org_unit_id, code, title, job_grade_id, reports_to_position_id)`, `job_grades(code, name, level)`, `cost_centers(code, name)`.
4. **No movement history (mutasi, promosi, demosi), and the current salary is overwritten.**[13]
   - New `employee_assignments` or `employee_movements` table: `employee_id, effective_date, movement_type enum(hire,promotion,demotion,mutation,rotation,status_change,salary_change,termination), from_* / to_* (company, branch, org_unit, position, grade, cost_center, manager_employee_id, base_salary), sk_number, reason, attachment, approved_by, approved_at, status`.
   - Treat the current values on `employees` as a cache of the latest approved row.
5. **No PDP controls: everything is plaintext and visible.**[2][24]
   - Encrypted casts plus blind indexes; RBAC (Spatie permission); a reveal-sensitive permission; masking accessors.
   - New `audit_logs(user_id, action, auditable_type, auditable_id, old_values, new_values, ip, user_agent, created_at)`, with view and export events also logged.
   - New `consents(employee_id, purpose, version, given_at, withdrawn_at)` and `data_subject_requests(employee_id, type, details, status, received_at, due_at, resolved_at)`.
6. **No exit data or rehire support.**[1][20][21]
   - New `separations(employee_id, type, reason, submitted_at, effective_date, last_working_day, notice_days, eligible_for_rehire, exit_interview_notes, checklist_completed_at)`.
   - New `offboarding_tasks(separation_id, item, pic, due_date, done_at)`. Mirror them with `onboarding_tasks`.
   - Replace `is_active` with `status enum(active, probation, notice, inactive)` plus `SoftDeletes` (never hard-delete).
7. **PTKP is a single static value.**[7][12]
   - New `family_members(employee_id, name, relationship, nik_enc, birth_date, is_tax_dependant, is_bpjs_covered)` and `employee_tax_profiles(employee_id, tax_year, ptkp_status, tax_method)`.
   - Derive PTKP from marital status and dependants (max 3) and lock it per tax year.
8. **No bank, contact or address data.**[19]
   - New `employee_bank_accounts(employee_id, bank_code, account_no_enc, account_holder, is_primary)`, `employee_addresses(employee_id, type enum(ktp,domicile), street, village, district, city, province, postal_code)` and `emergency_contacts(employee_id, name, relationship, phone)`.
9. **No document storage.**[13][19]
   - New `employee_documents(employee_id, type enum(ktp,kk,npwp,ijazah,contract,sk,photo,other), file_path (private disk), uploaded_by, expires_at, retention_until)`.
10. **No bulk import pipeline.**[11][17]
    - New `import_batches` and `import_batch_rows`, with a dry-run, a per-row error report and NIK de-duplication.
11. **No dashboard or alerts.**[12][27]
    - Scheduled command that emails or notifies about contracts ending in 30/60/90 days, extension-notice deadlines (end − 7 days), probation end, birthdays and anniversaries.
    - Headcount and turnover queries over the assignment and separation history.
12. **Education and work experience are missing (lower priority).**[30]
    - New `employee_educations` and `employee_experiences` tables.

Suggested build order for a portfolio demo `[unverified]` (judgement): 2 → 3 → 1 → 4 → 5 → 6 → 11 → 10 → the rest. Items 1 and 5 make the best interview talking points, because they cover UU 27/2026 PKWT rules and UU PDP.

## Sources

[1] https://peraturan.bpk.go.id/Download/425330/UU%20Nomor%2027%20Tahun%202026.pdf — UU 27/2026 Pelindungan Ketenagakerjaan (BPK salinan)
[2] https://peraturan.bpk.go.id/Download/224884/UU%20Nomor%2027%20Tahun%202022.pdf — UU 27/2022 PDP (BPK salinan)
[3] https://www.callmylawyer.id/artikel/aturan-pkwt-uu-27-2026 — CallMyLawyer: Aturan PKWT UU 27/2026
[4] https://tirto.id/uu-pelindungan-ketenagakerjaan-kontrak-pkwt-maksimal-4-tahun-idx6 — Tirto: PKWT maksimal 4 tahun
[5] https://www.cnbcindonesia.com/entrepreneur/20261107145202-25-783186/uu-pelindungan-ketenagakerjaan-terbit-ada-aturan-baru-cuti-pesangon — CNBC: UU 27/2026 terbit
[6] https://pajak.go.id/id/artikel/coretax-djp-era-npwp-16-digit — DJP: Coretax, Era NPWP 16 digit
[7] https://www.pajak.go.id/id/penghasilan-tidak-kena-pajak — DJP: PTKP
[8] https://www.kompas.com/tren/read/2026/10/22/120100165/kenali-arti-16-digit-nik-di-ktp-angka-tanggal-lahir-perempuan-berbeda — Kompas: Arti 16 digit NIK
[9] https://dukcapil.klaten.go.id/arti-16-digit-nomor-kartu-keluarga — Dukcapil Klaten: 16 digit KK
[10] https://www.liputan6.com/feeds/read/5873438/perbedaan-bpjs-kesehatan-dan-bpjs-ketenagakerjaan-panduan-lengkap — Liputan6: BPJS number formats
[11] https://help.staffany.com/en/articles/15841300-preparing-employee-data-for-indonesia-payroll — StaffAny: Preparing employee data for Indonesia payroll
[12] https://help-center.talenta.co/hc/id/articles/11114836380441-Sekilas-Tentang-Menu-Employees — Talenta: Menu Employees
[13] https://help-center.talenta.co/hc/id/articles/11127114215705-Bagaimana-Cara-Mengelola-Transfer-Karyawan-Employee-Transfer — Talenta: Employee Transfer
[14] https://help-center.talenta.co/hc/id/articles/9132946253081-Bagaimana-Cara-Mengelola-Personal-Data-pada-General-Info-Karyawan-Tampilan-Baru — Talenta: Personal Data
[15] https://help-center.talenta.co/hc/en-us/articles/11120699493529-How-to-Manage-Company-Organization-Structure-in-the-Settings-Menu — Talenta: Organization structure
[16] https://help-center.talenta.co/hc/en-us/articles/11159379435161-How-to-Manage-Auto-Generate-Format-for-Employee-ID-Number-in-Settings-Menu — Talenta: Employee ID auto-generate
[17] https://kantorku.id/blog/tahapan-go-live-hris — KantorKu: Tahapan go-live HRIS
[18] https://kantorku.id/blog/hak-karyawan-kontrak-yang-tidak-diperpanjang — KantorKu: Hak karyawan kontrak tidak diperpanjang
[19] https://www.gadjian.com/blog/2026/03/26/form-onboarding-karyawan-baru — Gadjian: Form onboarding
[20] https://www.gadjian.com/blog/2026/06/25/sop-offboarding-karyawan — Gadjian: SOP offboarding
[21] https://www.hukumonline.com/klinik/a/aturan-jangka-waktu-pemberitahuan-pengunduran-diri-(one-month-notice)-cl6189 — Hukumonline: One month notice
[22] https://www.hukumonline.com/klinik/a/batasan-akses-data-pribadi-karyawan-oleh-perusahaan-lt5d0b056a7eb05 — Hukumonline: Batasan akses data pribadi karyawan
[23] https://greatdayhr.com/id-id/blog/uu-pdp-dan-pengelolaan-data-karyawan — GreatDay HR: UU PDP dan data karyawan
[24] https://www.rsm.global/indonesia/en/insights/pp-332026-six-implementation-priorities-16-january-2027 — RSM: PP 33/2026 priorities
[25] https://jdih.kemnaker.go.id/asset/data_puu/permenaker_6_2016.pdf — Permenaker 6/2016 THR
[26] https://news.ddtc.co.id/berita/nasional/1805429/ddtc.co.id — DDTC: dokumen disimpan 10 tahun (UU KUP 28(11))
[27] https://www.linovhr.com/blog/dashboard-hris-lengkap-linovhr-bantu-perencanaan-strategis-perusahaan — LinovHR: Dashboard HRIS
[28] https://www.talenta.co/en/blog/hr-dashboard — Talenta: HR dashboard
[30] https://www.talenta.co/blog/input-data-karyawan-lebih-mudah-gunakan-fitur-fitur-talenta-ini — Talenta: Mass import features
[31] https://jdih.kemnaker.go.id/download.php?id=1598 — Kemnaker SE THR (7 hari sebelum)
