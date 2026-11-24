# What an Indonesian HRIS needs: research summary (Nov 2026)

Three research reports sit in this folder. This page pulls them together and turns them into the build plan for Mini HRIS. Topic reports added later are listed below the table.

| File | Covers |
|---|---|
| `01-indonesian-hris-products.md` | 9 local HRIS products (Talenta, Gadjian, LinovHR, KantorKu, CATAPA, GreatDay, Hadirr, GajiHub, SunFish) compared module by module, with pricing |
| `02-payroll-and-labour-rules-2026.md` | PPh 21 TER, BPJS, overtime, THR, leave, contracts, UMP 2026, UU PDP, with regulation numbers and a worked tax example |
| `03-hris-developer-jobs-and-plantation-needs.md` | 16 HRIS developer job postings tagged by skill, plantation HR needs (BHL, premi, catu beras, multi-PT), interview questions |

Later topic reports:
- `05`: attendance modules and fingerprint data;
- `06`: employee data, org and lifecycle;
- `12`: payroll rules check (2026 rates, TER tables);
- `14`, with `14b` and `14c`: leave. This covers the rules checked against UU 27/2026, UU KIA and PP 35/36; how seven HRIS products do leave; and the design for Mini HRIS.
- `15`, with `15b` and `15c`: overtime (lembur). This covers UU 27/2026 Pasal 115-117 and 125 with PP 35/2021; how five HRIS products do overtime; the open legal questions; and the design for Mini HRIS.
- `16`, with `16b` and `16c`: payroll and payslips. This covers PP 36/2021 (payslips, deductions,
  late pay), UU 27/2026 Ps 135, 149 and 150, PMK 168/2023 (PPh 21 for joiners, leavers and women),
  PP 68/2009 (leave payout), BPJS rounding and interns, the Coretax files, how five HRIS products
  run payroll, and the design for Mini HRIS.
- `17`, with `17b`, `17c` and `17d`: changes after a month is locked (late overtime, late leaving
  dates), starting payroll mid-year, when a month can be locked, BPJS in the join month and JP
  after the pension age (PMK 168 Ps 1, 15, 19, 21; PP 36 Ps 55, 61, 63; PP 45/2015 Ps 15;
  Permenaker 29/2015), with how the products handle each.

Numbers marked unverified in the source reports need checking against the regulation PDF before they go into code. The TER tables need this most, because they were copied from a poor scan.

## 1. What every Indonesian HRIS has

These modules appear in almost all nine products:

1. Employee master data with contract type (PKWT/PKWTT), contract end alerts and career history
2. Org structure with a reporting line. The line decides who approves what
3. Clock-in from a phone: GPS inside an office radius plus a selfie (sold as protection against *titip absen*)
4. Shifts and a work calendar with national holidays and cuti bersama
5. Leave (cuti, izin, sakit) requests with approval and balances
6. Overtime (lembur) requests with approval, paid by the legal formula
7. Payroll tied to attendance: PPh 21 TER, BPJS Kesehatan and Ketenagakerjaan, THR
8. Digital payslip, protected with a PIN or password
9. Employee self-service (ESS) app
10. Reports: attendance, payroll, BPJS, tax
11. Kasbon (salary advance) and reimbursement, deducted or paid through payroll

Common paid extras: liveness check and anti fake GPS, fingerprint machine integration (Solution, Fingerspot, ZKTeco), multi-level approvals, e-Bupot and 1721-A1 export, bank transfer files, KPI and performance, ATS, LMS, accounting integration.

## 2. Rules the payroll engine must follow (2026)

| Topic | Rule |
|---|---|
| Labour law | **UU 27/2026 on Pelindungan Ketenagakerjaan** has been in force since 28 Oct 2026 and replaces UU 13/2003 and the labour part of Cipta Kerja. PP 35/2021 still applies where it doesn't conflict |
| PPh 21, Jan–Nov | TER rate x monthly gross. Category A = TK/0, TK/1, K/0. B = TK/2, TK/3, K/1, K/2. C = K/3 |
| PPh 21, December | Recalculate for the full year: gross − biaya jabatan 5% (max Rp6 jt/yr) − employee JHT and JP − PTKP (Rp54 jt + Rp4.5 jt per step), then brackets 5/15/25/30/35%, minus tax already withheld |
| Taxable benefits | Employer-paid JKK, JKM and BPJS Kesehatan 4% count as taxable income. Employer JHT and JP don't. No NPWP/NIK means 20% more tax |
| BPJS Kesehatan | 4% employer + 1% employee, wage cap Rp12 jt |
| BPJS Ketenagakerjaan | JHT 3.7% + 2%. JKK 0.24–1.74% by risk class. JKM 0.30%. JP 2% + 1% capped at Rp11,086,300 (from 1 Mar 2026) |
| Overtime | Hourly rate = monthly wage / 173. Workday: 1.5x for the first hour, then 2x. Separate multipliers for rest days and holidays on 5- and 6-day weeks. Max 4 h/day, 18 h/week |
| THR | Due from 1 month of service. Under 12 months: months/12 x wage. Paid 7 days before the holiday, not in instalments |
| Leave | 12 days a year after 12 months. Cuti bersama no longer reduces annual leave. 30-day long leave every 5 years. Paid special leave (marriage 3 days, death of close family 2 days, ...). Sick pay steps down 100/75/50/25%. Maternity 3 + up to 3 months |
| Contracts | PKWT up to 2 years + 2 one-year extensions, no probation. Compensation at the end of a PKWT = months/12 x wage |
| Minimum wage | UMP DKI Jakarta 2026: Rp5,729,876 |
| Data protection | UU PDP: health, biometric (selfies, fingerprints) and financial data count as sensitive. Breaches must be reported within 3 x 24 hours |

## 3. What employers ask for

From 16 HRIS developer postings: SQL (9), UAT and testing (8), PHP (7), API integration (7), **payroll knowledge, i.e. PPh 21 and BPJS (7)**, requirements gathering (7), enterprise HCM like SAP (5), reporting (5), Laravel (4).

First Resources is building its own in-house HRIS on Laravel + Flutter and plans to add AI. Other palm-oil groups: Salim Ivomas uses .NET + SQL Server with a checkroll system, and Astra Agro uses Laravel/CodeIgniter + Oracle.

Plantation HR differs from office HR:
- About 70% of workers are **daily casual workers (BHL/KHL)**. Daily workers on 21+ days a month for 3+ months become permanent by law
- **Harvest pay** per kg or per bunch (janjang), with a basic target (basis borong), premi above it and penalties
- **Catu beras** (rice ration) as a wage component, plus housing on the estate
- Many sites and **many PTs in one group**, each with its own NPWP and BPJS registration
- Offline attendance in remote estates

## 4. Updated build plan

| # | Milestone | Added because of the research |
|---|---|---|
| 1 | Employees and departments: **done** | Next to add: company (PT), supervisor, PKWT/PKWTT with an end date and alerts, NIK/NPWP, bank account |
| 2 | Attendance | GPS radius + selfie clock-in, shifts, a 2026 holiday and cuti bersama calendar, CSV import from a fingerprint machine, late and missing clock-out flags |
| 3 | Leave and overtime | An approval chain (employee, then supervisor, then HR) with an audit trail, leave balances under UU 27/2026 rules, overtime orders using the /173 formula and the 4 h/18 h limits |
| 4 | Payroll | Salary components, BPJS, PPh 21 TER + December recalculation, THR, kasbon deduction, PDF payslip, bank transfer CSV. **Unit tests first, using the worked example in report 02** |
| 5 | Reports, security, polish | BPJS and PPh 21 reports, roles (HR admin, supervisor, employee), salaries hidden from non-HR, encrypted NIK/NPWP, audit log, README, live demo |
| 6 | Plantation module (differentiator) | Daily workers (BHL) with the 21-day/3-month rule warning, harvest entry with basis borong and premi, catu beras, estates as sites |
| 7 | Flutter ESS app | Clock-in, leave, overtime and payslips over the Laravel API |

Milestone 6 is what will make the portfolio stand out to plantation companies like First Resources, Astra Agro or Sinar Mas.
