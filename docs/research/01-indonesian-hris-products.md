# Indonesian HRIS products — feature-module comparison (research for a "Mini HRIS" Laravel portfolio)

*Research date: 10 Nov 2026. Sources: official product/feature/pricing pages, fetched via web_extract. Numbers in [n] point to the source list (§5).*
*Legend: ✅ = stated on an official page · ◐ = only in a higher tier / add-on / partner product · ? = not found on the pages read (**unverified**, may still exist) · ✗ = the vendor says it isn't part of the product*

**Products covered:** Mekari Talenta (which absorbed Sleekr), Gadjian, LinovHR, KantorKu HRIS (by Dealls), CATAPA, GreatDay HR, Hadirr, GajiHub, and DataOn **SunFish HR**, added as an extra local player because DataOn publishes palm-oil customer stories (Bumitama, Eagle High Plantations), which matters for First Resources–type employers.

**Sleekr status:** Sleekr merged with Talenta under Mekari [32]. sleekr.co now shows a "Sleekr Blog powered by Mekari", and its HRIS page describes *Mekari Talenta* features [33]. You can treat Sleekr as discontinued and folded into Talenta.

---

## 1. Products × modules

| Module | Mekari Talenta | Gadjian | LinovHR | KantorKu | CATAPA | GreatDay HR | Hadirr | GajiHub | SunFish (DataOn) |
|---|---|---|---|---|---|---|---|---|---|
| Employee DB / personnel records | ✅ [1][5] | ✅ custom fields, bulk upload [9] | ✅ PKWT/PKWTT contract alerts, mutation/promotion history [12] | ✅ auto employee ID, contract-expiry reminder, promotion/transfer history [15] | ✅ [17] | ✅ [22] | ✅ basic "data personalia" [28] | ✅ [29] | ✅ [35] |
| Org structure / org chart / multi-entity | ✅ org chart, SBU, multi-branch up to 5 NPWP (more in top tier) [5] | ◐ org structure, grading & salary scale, holding account in "Sukses" tier [9] | ✅ hierarchical chart, multi-entity, job desc & authority limits [12] | ✅ multi-company/branch, multi-layer org, visual chart, reporting lines [15] | ✅ "Pengelolaan Organisasi" [17] | ✅ [22] | ◐ "grouping personalia" only [28] | ? | ✅ [35] |
| Mobile attendance — GPS | ✅ [1][4] | ✅ location restriction + GPS check-in [9] | ✅ [12] | ✅ [15] | ? (machine data + time tracking stated [21]) | ✅ geo-tagging [24] | ✅ [27] | ✅ free tier [29] | ✅ [35] (details unverified) |
| Selfie / face recognition | ✅ face scan [4] | ? (via Hadirr integration [10]) | ✅ [12] | ✅ [15] | ? | ✅ face matching [23][24] | ✅ [27] | ◐ Elite tier [29] | ? |
| Liveness / anti-spoof / anti-fake-GPS | ◐ AI liveness = add-on (built into Talenta 360) [5] | ? | ✅ anti-fake GPS, anti-root [12] | ? | ? | ✅ liveness check [23] | ◐ add-on Rp1.500/emp/mo [28] | ? | ? |
| Geofence / radius | ✅ geofencing [4] | ✅ "batasi lokasi absensi" [9] | ✅ GPS geofencing [12] | ? (GPS validation only) [15] | ? | ✅ selfie "in a radius location" [24] | ✅ geofencing [27] | ◐ GPS tracking in Elite [29] | ? |
| Fingerprint / face machine integration | ✅ G2/G3/G4/G4L/X304/C1/X606-S terminals + Hikvision; tablet kiosk [3][6] | ✅ Solution X100C, X401; Fingerspot Revo (EasyLink) — free remote setup [11] | ? (not on feature page) | ✅ "GPS, fingerprint, palm & face… hardware integration, real-time sync" [15] | ✅ "Data Mesin Absensi" [21] | ◐ Kiosk + XFace terminal (PH site, snippet only) [42] | ? | ✅ Fingerspot [31] | ? |
| Shift scheduling / roster | ✅ multiple shift, on-call, block/hourly leave, lock attendance [5] | ✅ work calendar & shift patterns [9] | ✅ dynamic roster for 24/7 [12] | ✅ unlimited shifts, bulk assign, shift-change request [15] | ✅ (no-shift attendance added Jul 2026) [21] | ✅ [23] | ✅ [27] | ◐ PRO tier [29] | ✅ [35] |
| Leave (cuti) request + approval | ✅ [1][5] | ◐ Sukses tier [9] | ✅ [12] | ✅ balance, calendar [15] | ✅ incl. cuti bersama, saldo cuti [20] | ✅ [24] | ? | ✅ free tier [29] | ✅ [35] |
| Overtime (lembur) request + calc | ✅ [1][5] | ✅ UU formula or custom; digital overtime order (SPL) [8][9] | ✅ [12] | ✅ caps, planning, backdated submission [15] | ✅ paid as allowance and/or compensatory leave [21] | ✅ [23][24] | ✅ online approval, auto recap [27] | ◐ PRO tier [29] | ✅ [35] |
| Multi-level approval workflow | ✅ multi-level approval [5] | ◐ Sukses tier only [9] | ✅ multi-level, parallel, conditional + audit trail [12] | ✅ custom multi-layer [15] | ? | ✅ request status tracking [24] | ✅ attendance approval [28] | ◐ Elite tier ("Approval Bertingkat") [29] | ✅ approvals [37] |
| Payroll engine | ✅ [2] | ✅ [8][9] | ✅ [12] | ✅ [15] | ✅ core product; weekly/monthly, cut-off dates, salary decree (SK gaji) [18] | ✅ [22] | ✗ payroll via Gadjian import [27] | ◐ PRO tier [29] | ✅ guided task-list payroll [34] |
| PPh 21 (TER) / PPh 26 | ✅ TER + PTKP, PKWT & PKWTT [2] | ◐ Sukses tier [9] | ✅ TER + PPh 26 [12] | ✅ [15][16] | ✅ Gross / Gross-up / Netto / Mix; 7 taxpayer types incl. expat & komisaris [19] | ✅ [22] | ✗ | ◐ Elite tier [29] | ✅ gross/net methods [34] |
| BPJS Kesehatan & Ketenagakerjaan (JHT/JP/JKK/JKM) | ✅ [2] | ◐ Sukses tier; configurable premium split [9] | ✅ [12] | ✅ [15] | ✅ [18] | ✅ [22] | ✗ | ◐ Elite tier [29] | ✅ regulatory reports [34] |
| THR / severance (pesangon) | ✅ THR, pesangon, prorata [2] | ✅ THR components [9] | ? | ✅ THR [15] | ✅ THR [18]; pesangon module [19] | ? | ✗ | ✅ THR (PRO), progressive THR (Elite) [29] | ? |
| Bank disbursement / transfer file | ✅ multi-bank via Virtual Account [2] | ✅ via Flip & multi-partner payout [9][10] | ? | ✅ VA, one-click to many banks [16] | ✅ per-bank .txt/.csv transfer files [18] | ✅ multibank; one employee can split salary across accounts [25] | ✗ | ✅ Mandiri, BRI, BCA, BNI, CIMB, DBS, Permata, BTPN, BSI [31] | ✅ native-format bank files with checksum [34] |
| Digital payslip (slip gaji) | ✅ email + app [2] | ✅ [9] | ✅ PIN/biometric-protected in ESS [12] | ✅ [15] | ✅ download [17] | ✅ password-protected e-payslip [24] | ✗ | ✅ custom layout, PDF [30] | ✅ password-protected [34] |
| e-Bupot / 1721-A1 / SPT | ◐ e-Bupot via Mekari Klikpajak (Plus tier); 1721-A1 delivered to ESS [2][5] | ◐ "Sinkronisasi Bupot Coretax, DJP Online, e-SPT, Form A1" (Sukses) [9] | ? | ◐ "auto-generated BPJS & tax reports" (e-Bupot not stated) [15] | ✅ Coretax XML import + XLSX→XML converter [19] | ? | ✗ | ? ("pelaporan pajak bulanan dan tahunan", no detail) [29] | ✅ monthly/annual tax reports [34] |
| Reimbursement / claims | ✅ claim + balance check in app [7] | ? (not in pricing table) | ✅ ceiling per grade, anti-duplicate claims [12] | ◐ Essential tier [15] | ✅ "Benefit Management (Reimbursement)" [20] | ✅ claims [24] | ✅ [27] | ◐ Elite tier [29] | ✅ shown on payslip [34] |
| Loan / kasbon / cash advance | ✅ loan + cash advance [5][7] | ✅ kasbon deducted on payslip; external loans via Payuung [9][10] | ✅ tenor, admin fee, auto-deduction [12] | ◐ Essential tier (cash advance + loan) [15] | ✅ "Manajemen Pinjaman" [20] | ✅ approval + payroll auto-deduct [26] | ◐ "Lend App" [27] | ◐ PRO tier kasbon [29] | ✅ loans on payslip [34] |
| ESS mobile app | ✅ [1][5] | ✅ GadjianKu [9] | ✅ [12] | ✅ [15] | ✅ [20] | ✅ [24] | ✅ Android/iOS [28] | ✅ free tier [29] | ✅ SunFish Mobile [37] |
| Performance / KPI / OKR / 360 | ◐ Talenta 360 tier / add-on (KPI, OKR, 9-box, succession) [1][5] | ◐ KPI & 360° in Sukses / "Apresiasi Kinerja" [9] | ✅ KPI, OKR, BSC, 360, 9-box, succession [12] | ◐ Suite tier: OKR, KPI, 360, 9-box [15] | ? | ✅ KPI [22] | ✗ | ◐ "Analisis Kinerja" (vague) [29] | ✅ [35] |
| Recruitment / ATS | ◐ ATS capped at 5 active jobs below 360 tier; CV parsing add-on [5] | ◐ Sukses tier; posts to Bisadaya [9] | ✅ career portal, AI CV scoring [12] | ◐ separate ATS (Dealls/LinkedIn/Indeed) [15] | ✅ CATAPA Recruitment [20] | ✅ [22] | ✗ | ◐ Champion tier [29] | ✅ [35] |
| LMS / training | ◐ add-on + Nusa LMS / Cakap integrations [5][6] | ? | ✅ [12] | ◐ Suite tier [15] | ? | ? | ✗ | ? | ✅ training module [35][36] |
| HR analytics / reports | ✅ [1] | ✅ [9] | ✅ [12] | ✅ [15] | ✅ custom reports [18] | ✅ [22] | ✅ auto recap [28] | ✅ [29] | ✅ [35] |
| Accounting integration | ✅ Mekari Jurnal, SAP, Odoo, NetSuite, etc. [6] | ✅ payroll journal / CoA export [9] | ? (Open API) [12] | ? | ? | ✅ Open API [22] | ✅ Open API; feeds Gadjian [27] | ✅ Kledo [31] | ? |
| Public API | ◐ add-on [5] | ✅ [9] | ✅ [12] | ? | ? | ✅ [22] | ✅ [27] | ✅ REST API [31] | ? |
| Other notable | Earned-wage access, flexible benefits, Mekari Sign e-sign [5][6] | Office inventory/assets (GAGA) [9] | On-premise option; plantation, mining & offshore editions [12][14] | Sanctions/SP (warning letters), on-call allowance, task-based incentive [15] | Multi-currency payroll [18] | Activity recording (photo + note) [24] | Client visit/canvassing, sales pipeline, timesheet [27] | Offline attendance, ID card generator, petty cash, asset inventory [29] | Field "daily timesheets" in plantations [37] |

### Published pricing (per employee per month, excl. PPN)
- **Talenta:** Essential / Plus / Talenta 360 tiers, but the page lists no prices. Contact sales [5].
- **Gadjian:** Standar Rp12.500; Sukses Rp20.000; Apresiasi Kinerja Rp6.000 (minimum 20 employees). The first 5 employees are free [9].
- **LinovHR:** quote-based [13].
- **KantorKu:** Basic Rp11.900; Essential Rp25.000; Suite Rp19.900, labelled "Paling Populer" [15]. The Suite price is lower than Essential even though Suite includes everything in Essential. That looks like a promo or an error on the page and is **unverified**.
- **CATAPA:** no price on the official pages I read. One third-party snippet says Payroll Rp9.900 and Payroll + Time Management Rp12.800 [40] (**unverified**).
- **GreatDay:** quote-based. "Stable and transparent pricing" is claimed but no figures are given [22].
- **Hadirr:** Rp12.500, minimum 6 employees; liveness add-on +Rp1.500 [28].
- **GajiHub:** Free (unlimited employees, attendance/leave/ESS); PRO Rp6.900; Elite Rp14.900; Champion Rp19.900 [29]. The same page's FAQ says "mulai Rp4.900", so the page contradicts itself.
- **SunFish:** quote-based (enterprise).

## 2. Must-have core (in nearly every full HRIS above)
1. **Employee master data:** personal data, employment status PKWT/PKWTT with contract-expiry reminders, position/department, and a career history of promotion/mutation/demotion [12][15].
2. **Organisation structure:** company → branch → department → position, with a reporting line (atasan langsung) that drives approvals. Multi-company/branch and multi-NPWP show up as soon as you move upmarket [5][9][15].
3. **Mobile attendance:** clock-in/out with **GPS + selfie/face**, restricted to an office location or radius [4][9][24][27][29].
4. **Shifts / work calendar:** work patterns, shift assignment, public holidays and *cuti bersama* [15][20].
5. **Leave (cuti/izin/sakit):** request → approval → balance deduction [9][15][20].
6. **Overtime (lembur):** request and approval, then calculation by the statutory formula or a custom one, which feeds payroll [9][15][21].
7. **Payroll** that pulls attendance, leave and overtime: earnings, allowances (tunjangan), deductions, **PPh 21 (TER)**, **BPJS Kesehatan + Ketenagakerjaan**, and **THR** [2][9][16][18][29].
8. **Digital payslip** in the ESS app or by email [2][24][30].
9. **ESS mobile app:** employees check in, request leave/overtime/claims, view payslips and balances [1][9][12][15][24].
10. **Reports/dashboard:** attendance recap, payroll recap, BPJS and tax reports [1][9][15].
11. **Kasbon/loan with automatic payroll deduction:** present in 8 of 9 products, including Hadirr's "Lend App" [9][12][15][26][29].
12. **Reimbursement/claims:** present in 7 of 9 products where it's confirmed, often in a mid tier [7][12][15][20][24][27][29].

## 3. Common differentiators (premium tiers, add-ons, or only some vendors)
- **Anti-fraud attendance:** liveness detection, anti-fake-GPS/root detection, tablet kiosk mode. Talenta sells it as an add-on, Hadirr charges +Rp1.500 [5][12][23][28].
- **Integration with physical fingerprint/face machines:** Solution, Fingerspot, Hikvision, and the G-series/X-series terminals Talenta lists [3][6][11][31].
- **Multi-level/conditional approval workflows:** GajiHub and Gadjian only include these in higher tiers [9][12][29].
- **Tax filing output:** e-Bupot 21/26 in **Coretax XML**, 1721-A1 issued to the employee's ESS [2][9][19]. Talenta keeps this in the Plus tier [5].
- **Bank disbursement:** direct payout through VA/fintech partners (Flip, multi-bank) versus generating bank-specific transfer files (.txt/.csv) [2][10][18][25][34].
- **Performance:** KPI/OKR/360°/9-box, succession, competency, career path [5][12][15].
- **Recruitment/ATS** (job-portal integrations, AI CV screening) and **LMS**, often add-ons or partner integrations [5][6][12][15].
- **Accounting/ERP integration:** Jurnal, Kledo, SAP, Odoo, NetSuite; journal export [6][9][31].
- **Enterprise features:** multi-currency, multi-entity payroll with different cut-offs, on-premise deployment, ISO 27001 [2][12][18].
- **Field/sales productivity:** client visits, timesheets, pipeline, activity photos [24][27].
- **Industry editions:** plantation, mining, outsourcing [12][14]. Palm-oil groups run SunFish at large scale (Bumitama: 1,500 managers and 30,000 field employees) [36][37]. Estate *checkroll* (harvest premi, BJR, Buku Kerja Mandor, cost by block) is usually a **separate specialist system** such as Pro-Int Checkroll, not a generic HRIS module [38].

## 4. Indonesia-specific UX details worth copying in a Mini HRIS
- **Approval chain via atasan:** requests (cuti, lembur, reimbursement, kasbon, shift swap) go employee → direct supervisor → (dept head) → HR. Approvers get push and email notifications and every step is audit-logged [12][15]. LinovHR supports multi-level, parallel and conditional chains [12].
- **Selfie + GPS clock-in:** the employee takes a selfie inside a configured office radius, and the record shows clock-in/out time, location and status (Approved/Pending) [4][24]. Showing an "attendance correction" request is a common ESS item [unverified as a universal feature].
- **"Titip absen" (buddy punching) prevention** is a top selling point: face matching, liveness, anti-fake-GPS [4][12][23].
- **Overtime document:** a digital *Surat Perintah Lembur* (overtime order) [8]. Overtime can be paid in money or as *cuti pengganti* (compensatory leave) [21], and overtime has caps and can be submitted backdated [15].
- **Payslip (slip gaji):** shows basic salary, attendance summary (days present/absent/overtime) and take-home pay [4]. It is delivered to the app and protected by a password/PIN/biometric [12][24][34], and some vendors let you customise its layout [30]. A typical component list is gaji pokok, tunjangan (fixed/variable), lembur, potongan BPJS (employee share), PPh 21, kasbon instalment and THP [unverified as a standard layout; assembled from [2][18][34]].
- **Tax model:** PPh 21 TER monthly and annual reconciliation [2][17]. Tax methods are Gross / Gross-up / Netto [19]. PTKP status is set per employee [2]. Employment types are PKWT/PKWTT [2], and there are separate taxpayer types such as tenaga ahli and komisaris [19].
- **Year-end:** generate the 1721-A1 into the employee's ESS and export e-Bupot XML for Coretax [2][19].
- **Payroll config:** cut-off date and pay date, monthly/weekly runs, taxable vs non-taxable and THP vs non-THP components, salary decree (SK) [18]. Multi-UMP/UMK per region [9][17].
- **Salary payout:** export a per-bank transfer file (BCA/Mandiri/BRI/BNI formats) or pay through a VA [2][18][31].
- **Local calendar:** national holidays plus *cuti bersama* (collective leave) settings [15][20].
- **Discipline:** *Surat Peringatan* (SP) warning letters and sanctions such as leave or salary deduction [15].

**Suggested Mini HRIS scope (opinion, based on §2):** employee + org (with reporting line); shifts and attendance (GPS radius + selfie upload, optional ZKTeco/Solution CSV import); cuti and lembur with a multi-level approval engine; payroll with PPh 21 TER + BPJS + THR; PDF payslip; kasbon/reimbursement with payroll deduction; a bank CSV export; and an ESS view. As a plantation bonus, add a daily-worker (BHL) wage or a simple harvest-premi table [38].

## 5. Sources
1. [Mekari Talenta – modul HRIS](https://mekari.com/produk/talenta/modul/hris/)
2. [Mekari Talenta – Software Payroll](https://www.talenta.co/fitur/software-payroll/)
3. [Mekari Talenta – Mesin absensi / Talenta Portal](https://www.talenta.co/fitur/attendance-management/talenta-portal/)
4. [Mekari Talenta – Absensi online](https://mekari.com/produk/talenta/absensi-online/)
5. [Mekari Talenta – Harga & Paket](https://www.talenta.co/harga/)
6. [Mekari Talenta – Integrasi](https://www.talenta.co/integrasi/)
7. [Mekari Talenta – Expense management](https://www.talenta.co/fitur/expense-management/)
8. [Gadjian – Fitur](https://www.gadjian.com/features)
9. [Gadjian – Harga & Paket](https://www.gadjian.com/pricing)
10. [Gadjian – Integrasi](https://www.gadjian.com/features/integrasi)
11. [Gadjian – Biaya tambahan (fingerprint models)](https://www.gadjian.com/addprice)
12. [LinovHR – Katalog fitur & modul](https://www.linovhr.com/feature/)
13. [LinovHR – Harga](https://www.linovhr.com/harga/)
14. [LinovHR – Plantation solution](https://www.linovhr.com/en/industry-solution/plantation/)
15. [KantorKu HRIS – Pricing](https://kantorku.id/pricing/)
16. [KantorKu HRIS – Aplikasi gaji karyawan](https://www.kantorku.id/fitur/software-payroll/aplikasi-pembayaran-gaji-karyawan/)
17. [CATAPA – Home](https://catapa.com/)
18. [CATAPA – Payroll](https://catapa.com/en/payroll)
19. [CATAPA – Pajak Penghasilan (PPh 21)](https://catapa.com/income-tax)
20. [CATAPA Help Center – module categories](https://help.catapa.com/categories/harga-dan-pembayaran-52b356b8-a6a5-4f9e-9d58-385f3d2ff063)
21. [CATAPA Help – Time Management update Jul 2026](https://help.catapa.com/articles/pembaruan-modul-time-management-juli-2026-019f3d16-21ee-7f8f-bdc3-783660649953)
22. [GreatDay HR – Home](https://greatdayhr.com/en-en/)
23. [GreatDay HR – Attendance](https://greatdayhr.com/en-en/features/attendance-management/)
24. [GreatDay HR – Employee role / ESS](https://greatdayhr.com/en-en/role/employee/)
25. [GreatDay HR – Multibank salary](https://greatdayhr.com/en-en/features/multibank-salary/)
26. [GreatDay HR – Loan management](https://greatdayhr.com/en-en/features/loan-management/)
27. [Hadirr – Fitur](https://www.hadirr.com/features)
28. [Hadirr – Harga](https://www.hadirr.com/harga)
29. [GajiHub – Home & pricing](https://gajihub.com/)
30. [GajiHub – Payroll](https://gajihub.com/payroll/)
31. [GajiHub – Integrations](https://gajihub.com/integrations/)
32. [Sleekr – Sleekr & Talenta merge](https://sleekr.co/blog/sleekr-talenta-merge-strengthen-indonesias-hr-solutions/)
33. [Sleekr – aplikasi HRIS page (now Mekari Talenta)](https://sleekr.co/aplikasi-hris/)
34. [DataOn SunFish HR – Payroll management](https://dataon.com/en-id/sunfish-hr/payroll-enterprise/payroll-management-system/)
35. [DataOn SunFish HR – overview](https://dataon.com/en-my/sunfish-hr/)
36. [DataOn – Bumitama customer story](https://dataon.com/en-id/customers/customers-stories/bumitama-hr-system-transformation/)
37. [DataOn – Eagle High Plantations story](https://dataon.com/en-id/customers/customers-stories/eagle-high-plantations-hr-transformation-sunfish-hr/)
38. [Pro-Int Plantation Checkroll](https://pro-int.co.id/pro-int-plantation-checkroll/)
39. [Weefer – 25+ HRIS Indonesia 2026 (listicle)](https://www.weefer.co.id/id/blog/aplikasi-hris-terbaik-indonesia-baru/)
40. [Ardata – payroll software 2026 (3rd-party, search snippet only)](https://ardata.co.id/software-payroll-pph-21-ter-2026/)
41. [KantorKu HRIS – Fitur](https://kantorku.id/fitur/)
42. [GreatDay PH – XFace terminal (search snippet only)](https://greatdayhr.ph/feature/greatday-xface/)

*Notes:* [40] and [42] were seen only as search-result snippets, not full page extracts. The listicle [39] was used only to discover other players (HashMicro, Jojonomic/JojoPayroll, Presensi, AqtiveHR were also listed but not researched). Cells marked ? mean "not found on the pages read", not "absent".
