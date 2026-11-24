# Review 6: how Indonesian HRIS products handle late changes, leavers, mid-year start, cut-off and joiners with no working days

Checked 24 Nov 2026. Sources are vendor help pages unless marked "(blog)". A blog post describes practice or marketing. It is weaker evidence than a help page.
"Not found" means I searched the product's help or site and found nothing. It does not mean the feature is missing.
LinovHR and GajiHub have no public help centre that I could find, so they have little coverage below.

---

## Q1. Overtime recorded after its month's payroll is locked or paid

**Talenta**
- Talenta has two separate cut-offs. The **attendance cut-off** covers daily components ("overtime, late deductions, lunch allowance"). The **payroll cut-off** covers prorated monthly components such as basic salary. [1][2]
- With **"Attendance Pay Last Month"** turned on, "the daily component calculation will refer to the previous month's attendance data". Talenta's example: "the employee's income in August is IDR 5,100,000 obtained from the basic salary of 5,000,000 plus overtime calculation for July". [1]
  - Talenta's reason: payroll is transferred on the 28th, so attendance for 29–31 August could not be paid in August. [1]
  - The newer Payment Schedule screen calls the same option "Use last month's attendance". [2]
- Locking payroll freezes payroll data: "payroll data for the employee in question cannot be changed once locked". You can lock and unlock per employee or in bulk. [4]
- Locking attendance is a **separate, manual** feature (Time > Attendance > Attendance data locking). You pick a period and all or some employees, and you can unlock it again. Its purpose is "to lock employee attendance data for payroll purposes, therefore the data cannot be changed". [3]
- While a payroll run is being calculated, Talenta blocks reads and writes on the related data, "ensur[ing] that no attendance or compensation changes are introduced during the process". [9]
- Not found: any rule that locking payroll also locks attendance automatically.
- Back pay: a payroll component has a **Backpay** checkbox: "Centang pada informasi Backpay apabila komponen tersebut ada backpay atau pembayaran secara rapel" (tick Backpay if the component has back pay, i.e. a lump-sum catch-up payment). The example is a raise to a daily allowance that should have started in July but was approved in September. It is paid as back pay for July and August. [10]
- Not found: a Talenta article on overtime approved after its period's payroll is locked, or the payslip label for it.

**CATAPA**
- Its attendance policy has an option: "Data absensi dikunci ketika gaji pada bulan tersebut sudah diproses" (attendance data is locked once that month's payroll has been processed). It exists "untuk mencegah user mengganti data di attendance entry setelah payroll diproses" (to stop users changing attendance entries after payroll is processed). [7]
- A cut-off validation option stops attendance and overtime from being changed before a cut-off, whether the change comes from the employee (overtime, leave and correction requests and their approvals) or from HR (the attendance and overtime tables). It works on "Bulan ini" (this month) or "Bulan sebelumnya" (the previous month). With "previous month", April data can still be entered in May, but data before 1 April cannot. [7][18]
- The **Retroactive (Retroaktif)** menu recalculates months that were already processed. Examples: "Penambahan gaji pada periode bulan yang sudah diproses" (extra pay for a month already processed) and "selisih penghitungan gaji di bulan-bulan sebelumnya sementara gaji sudah diproses" (a pay difference in earlier months that were already processed). [17]
  - It only applies to salary items set to Retroactive = Yes. [17]
  - It can have a different payment date from the regular run. [17]
  - For BPJS to be adjusted as well, the retroactive run must happen **before** that month's regular run. [17]
- For late items, Additional Income has a "Calculate Tax Immediately = No" option. It is meant for "data susulan atas penggajian reguler sebelumnya, tapi pajaknya ingin disusulkan pada penggajian reguler selanjutnya" (late data for an earlier regular payroll whose tax should be caught up in the next regular payroll). [23]
- Its payroll policy (update of 17 Apr 2025) lets the company choose whether paid payroll data "Masih dapat diubah (Batalkan proses > Ubah data > Proses ulang)" (can still be changed: undo, edit, re-process) or is "Terkunci dan tidak dapat diubah (pembayaran gaji tidak dapat dibatalkan)" (locked; the payment cannot be undone). [19]
- Not found: the payslip label CATAPA uses for late overtime.

**Gadjian** (blog)
- Gadjian treats late overtime as an **adjustment** line on the payslip. Its examples include "Koreksi lembur bulan lalu yang baru disetujui bulan ini" (correction for last month's overtime that was only approved this month) and "Pembetulan gaji karena kelebihan/kekurangan bayar bulan sebelumnya" (fixing last month's over- or under-payment). [35]
- It says such lines are "biasanya disertai keterangan singkat" (usually shown with a short note). [35]
- Its general rule: anything recorded after the cut-off "otomatis masuk ke penggajian bulan berikutnya" (goes into the next month's payroll automatically). [36]

**GajiHub** (blog): "Jam kerja yang dilakukan setelah tanggal cutoff akan dihitung untuk periode pembayaran berikutnya" (hours worked after the cut-off are counted in the next pay period). [40]

**LinovHR**: not found.

---

## Q2. Resignation entered after the exit month's payroll was locked or paid

**Talenta**
- The Resign form records the resignation date, merit pay, reason, severance amount, compensation amount and **Time off compensation** (unused leave). [13]
  - You then choose when severance and compensation are paid: "**This period**" or "**Next period**". [13]
  - Talenta warns that resigning someone "will affect the approval line, payroll, and employee access". [13]
  - An option recalculates the leave payout if the leave balance changes later. [13]
- Unused-leave payout settings use either a "Divided by" type or a fixed amount per day. Talenta's example is "(5.000.000+500.000)/20×5=1.375.000" (basic + fixed allowance, divided by 20 working days, times 5 days left). [14]
- **Ex-Employee Allowance** is a separate screen for "benefits that must be paid to employees who are no longer working at your company". [12]
  - You choose the year and month, tick "Taxable" if it is taxed, enter an amount and pick the ex-employees. [12]
  - The FAQ describes it as managing "income components paid in the next period for employees who have resigned". [11]
- Not found: Talenta help on the leaver's PPh 21 final-period recalculation, or on recovering salary overpaid after the leaving date.

**CATAPA**
- CATAPA **blocks** this case. Error: "Tidak dapat menyetujui / mengembalikan data termination apabila gaji telah diproses" (cannot approve or return a termination once salary has been processed). [20]
  - Fix: "Undo penggajian karyawan tersebut lalu kembali lakukan pemberhentian karyawan" (undo that employee's payroll, then redo the termination), or check the date is correct. [20]
- A help article covers this exact case: a tax refund one month after the employee leaves. It uses three dates [21]:
  - "Last working date": "referensi masa perolehan penghasilan di 1721-A1 serta maksimum biaya jabatan" (sets the income period on the 1721-A1 and the cap on biaya jabatan, the job-expense deduction).
  - "Tax membership end date": "referensi periode pemrosesan payroll terakhir terjadi di bulan apa" (sets which month the last payroll run falls in).
  - "Cutoff payroll": used to prorate the last salary.
- Case 1 in that article: the cut-off is the 25th, August payroll is already processed, and the employee leaves on 27 August. Steps [21]:
  1. Update the salary decree effective 27 August.
  2. Set September salary items to 0.
  3. Terminate with last working date 27 Aug and **tax membership end date 1 Sep**.
  4. Run September payroll, which does the final tax recalculation and refund.
- Case 2: the employee leaves on or before the cut-off (25 August), with August already processed. Steps: **undo** August payroll, then terminate with tax end date 1 September. Then choose whether the last month is paid in full or prorated. [21]
- **Leave payout** for terminated staff runs from Time Management > Leave Payout > Terminated Employee. [22]
  - "Nominal pembayaran cuti akan masuk ke dalam penggajian bulanan/mingguan sesuai dengan tanggal termination" (the payout goes into the payroll matching the termination date). [22]
  - Example: termination on 27 Jan with a 20 Dec–19 Jan cut-off means the payout lands in **February's** payroll. [22]
  - The payout is prorated by month of exit: 7/12 of 12 days = 7, minus 3 used = 4 days. [22]
- Extra income for someone already terminated whose last regular payroll has run: "Pajak akan dihitung langsung … (tidak dapat ditunda ke penggajian reguler terdekat)" (tax is calculated at once and cannot be deferred to the next regular run). [23]
- CATAPA's year-end checklist lists "Annual Tax (Pajak Tahunan) – Verifikasi untuk karyawan permanen yang resign atau masa pajaknya berakhir" (check annual tax for permanent staff who resigned or whose tax period ended). [32]
- For leavers on PPh 21 DTP (government-paid tax), the final month refunds only the tax the employee actually bore. [33]

**LinovHR**: its payroll page says PPh 21 includes "recalculation in December or upon employee resignation". [39] Not found: how a late resignation is handled.

**Gadjian** (blog): tax over-withheld from a leaver is refunded and offset in the next month's SPT Masa (the monthly tax return). This applies only to gross and gross-up methods, not net. [38] Not found: a product final-pay flow.

**Overpaid salary after the leaving date**: not found in any product's help. The nearest is CATAPA case 1 above, which corrects the salary decree and runs a final month at 0. [21]

---

## Q3. Starting mid-year: opening tax balances

**Talenta**
- Employee Payroll Info has two fields [15]:
  - **Beginning Netto**: "Total net income for the previous period (for employees who transfer or join in the middle of the year)".
  - **PPh 21 Paid**: "Total PPh 21 of the previous period that has been paid (for employees who transfer or join in the middle of the year)".
- The Rehire form asks for the same "Salary, Beginning Net and PPh 21 Paid". [5]
- These are **neto** (net income), not gross. Not found: a months field, separate JHT/JP fields, or any split between "same company, earlier months" and "previous employer".

**CATAPA** (Admin Panel > Data Migration > Tax) offers two templates [24]:
- **Monthly Tax Report Data Migration**: "migrasi data untuk perhitungan pajak bulanan yang telah dilaporkan ke DJP dan belum dilakukan perhitungan pajak setahunnya" (months already reported to the tax office but not yet annualised). [24]
  - One row per employee per **month**. [25]
  - Gross-side fields: Basic Salary, Tax Allowance, Other Allowance (including overtime), Honorarium, Insurance Premium (JKK, JKM, employer BPJS Kesehatan, other insurance), Natura, Bonus/THR. [25]
  - Deductions: Retirement Contribution (the employee's JP, JHT and DPLK) and Zakat. [25]
  - Tax: Monthly Tax (PPh 21) and Tax DTP. [25]
- **Annual Tax Report Data Migration**: "untuk perhitungan pajak karyawan tetap yang telah resign … atau karyawan yang telah dibuatkan 1721-A1 nya" (for permanent staff who already resigned, or who already have a 1721-A1). It also covers a previous year when starting in January. [24][6]
  - Fields: Year, **Tax Start Month** and **Tax End Month**, the same gross and deduction fields, and Annual Tax (PPh 21). [6]
  - It also has two **separate** fields for the previous employer:
    - "**Previous Period Net Income** … penghasilan karyawan dari perusahaan sebelumnya (jika merupakan karyawan pindahan …)" (income from the employee's previous company, if a transferee). [6]
    - "**Previous Period Tax** … PPh 21 yang telah dibayarkan dari perusahaan sebelumnya" (PPh 21 already paid by the previous company). [6]
- **So CATAPA keeps the two cases apart.** The company's own earlier months go in as monthly gross detail. A previous employer goes in as a neto figure plus tax paid. [6][25]
- Tax migration is a step before the regular run, "Hanya jika karyawan ditambahkan pada pertengahan tahun berjalan" (only if the employee is added in the middle of the current year). [26]
- A separate Payroll Data Migration loads past payslip results per employee, year, month and salary item. [27]

**Gadjian**: "PPh 21/26 Awal" (opening PPh 21/26), under Kelola PPh 21/26. Per employee [8]:
- **Dari bulan** (from month): "1 (Januari) atau bulan saat karyawan … mulai bekerja di perusahaan" (1 = January, or the month the employee joined).
- **Ke bulan** (to month): "bulan terakhir sebelum menggunakan Gadjian" (the last month before using Gadjian).
- Gross sums for that span: basic salary, PPh allowance (gross-up), other allowances including overtime and the employer's JKK, JKM and BPJS Kesehatan, honorarium, insurance premiums, natura, and bonus/THR.
- **Iuran pensiun atau JHT** (pension or JHT contribution): "JHT 2% upah dan JP 1% upah yang ditanggung oleh karyawan" (the employee's 2% JHT and 1% JP).
- **PPh 21 terbayar** (PPh 21 paid): "PPh 21 yang telah dibayarkan dari bulan ke bulan" (PPh 21 paid month by month).
- Purpose: "agar perhitungan pajak karyawan di akhir tahun tidak keliru" (so the year-end tax calculation is not wrong). [8] The feature page says it "mencegah kesalahan hitung akumulasi pajak setahun, terutama saat perhitungan ulang di Masa Desember" (prevents errors in the annual tax total, especially at the December recalculation). [34]
- It is aimed at "perusahaan yang mulai menggunakan Gadjian di tengah tahun berjalan" (companies that start using Gadjian mid-year), i.e. system migration. [34]
- Not found: a separate previous-employer (1721-A1) field in Gadjian.

**LinovHR, GajiHub**: not found ("saldo awal PPh 21" did not turn up).

**How December uses these figures**: no vendor documents the formula. Inferred from the field shapes and PMK 168/2023, not from the vendors:
- Same-company gross is added to annual gross. JHT/JP are added to the deductions. Tax paid is added to tax already withheld.
- A previous employer's neto is added after biaya jabatan, and their tax is subtracted at the end.

---

## Q4. Locking before month end; attendance cut-off vs payroll cut-off

- **Talenta** separates the attendance cut-off from the payroll cut-off, and the payment schedule sets the payday. [1][2]
  - "Attendance Pay Last Month" exists because payday (the 28th) comes before month end. [1]
  - Custom cut-offs let a single month be shortened. Example: 21–15 instead of 21–20, with 16–20 rolled into the next month. [1]
  - Payroll can be locked once it has been run. Not found: any rule requiring month end first. [4]
- **CATAPA** sets cut-offs per pay group. [28][29]
  - A monthly salary cut-off: "cutoff 20 → 21 bulan lalu – 20 bulan ini" (cut-off 20 means the 21st of last month to the 20th of this month). [28]
  - A separate cut-off for daily components, based on "Current Month" or "Previous Month". Example: attendance for 19 May–18 June feeds **July** payroll. [28][29]
  - Its cut-off example explains that February payroll uses 1–31 January attendance, so January data must not change after payroll. [18]
  - Data Lock can freeze a finished year. [32]
- **Gadjian** (blog): the cut-off should be "7-10 hari sebelum tanggal penggajian" (7–10 days before payday). Usual pairs are 16–15 with payday on the 25th, and 21–20 with payday on the 27th–28th. [36] Proration should use the cut-off period, not the calendar month, or salary is overpaid. [37]
- **GajiHub** (blog): work after the cut-off goes to the next period. [40]
- No product says a period may only be locked after its last calendar day.

---

## Q5. A joiner with no working days in the month (e.g. joins Saturday the 31st)

- **Not found in any product.** Related settings:
  - Talenta's pro-rate can be "Based on Calendar Day" (all days, including days off) or "Based on Working Day" (working days only), plus custom fixed divisors. [16] So the same joiner gets 1/31 of salary on calendar days and 0 on working days.
  - CATAPA prorates a "karyawan baru yang masuk ditengah periode cutoff" (new employee joining mid cut-off period). [30] For bonuses, it can require a "minimal working day(s) of employee to obtain additional income". [31]
  - Gadjian (blog) says companies base BPJS either on the "upah prorate" (prorated wage) or the "upah penuh" (full contract wage). [37]
- Not found: whether any product issues a zero-value payslip, or charges BPJS, for a month with no working days.

---

## What this means for Mini HRIS

1. **Keep "corrections go into the next run", with a visible label.** Gadjian uses "adjustment" lines with a note ("koreksi lembur bulan lalu…"). [35] Talenta uses "backpay/rapel". [10] Store the source period on each line and print it, e.g. "Lembur Okt 2026 (susulan)", meaning late overtime for Oct 2026.
2. **Lock attendance, leave and overtime when payroll is locked.** CATAPA has this as a policy switch. [7][18] Talenta makes it a separate manual lock. [3] With our single lock, a late approval of overtime dated in a locked month should be accepted but paid in the next open run, not edit the locked month.
3. **Consider an "attendance lag" option** (Talenta's "Attendance Pay Last Month", CATAPA's "Previous Month"). It removes the payday-before-month-end problem for overtime. [1][29]
4. **Leavers after lock or paid**: CATAPA refuses the termination until the run is undone. If the run is paid, it moves the tax end date to the next month and runs a zero-salary final month to recalculate tax. [20][21] For us:
   - locked-not-paid: unlock (with a reason) and redo;
   - paid: create a final settlement in the next run that holds the final-period PPh 21, the leave payout and any recovery.
   - Talenta's "This period / Next period" choice and "Ex-Employee Allowance" are the same idea. [12][13]
5. **Recovering salary overpaid after the leaving date** has no vendor pattern. Treat it as a manual receivable or deduction. Don't automate it.
6. **Opening balances: follow CATAPA's split.** [6][25]
   - (a) Same company, earlier months: gross components, JHT/JP and PPh 21 withheld, per month or for a from–to month range (like Gadjian [8]).
   - (b) Previous employer: neto and PPh 21 from their 1721-A1.
   - Talenta's single "Beginning Netto" field mixes the two cases and loses the gross needed for biaya jabatan. [15]
7. **Locking before month end is normal** (payday on the 25th, cut-off on the 20th or earlier). No product forbids it. [1][28][36] Allow it, and send attendance after the cut-off to the next run.
8. **Zero-working-day joiner**: no vendor rule. Choose a default and document it. Example: no payslip if prorated pay is 0, but BPJS starts from the registration month. Make the proration basis (calendar vs working days) a setting, as Talenta does. [16]

---

## Sources
1. https://help-center.talenta.co/hc/en-us/articles/11346410764825-How-to-Manage-Cut-Off-Tax-Settings
2. https://help-center.talenta.co/hc/en-us/articles/11409571958809-How-to-Manage-Payment-Schedule-Settings
3. https://help-center.talenta.co/hc/en-us/articles/36009368366105-How-to-Lock-Attendance-Data
4. https://help-center.talenta.co/hc/en-us/articles/18882960963225-How-to-Manage-Payroll-History-Feature-New
5. https://help-center.talenta.co/hc/en-us/articles/11147353605657-How-to-Rehire-Employees
6. https://help.catapa.com/articles/petunjuk-pengisian-file-migrasi-pajak-tahunan-36cad0fb-9c02-4ac5-9c8b-958e6e46e705
7. https://help.catapa.com/articles/pengaturan-policy-manajemen-waktu-3a101ecc-3df1-43af-8933-fa814f0b058b
8. https://www.gadjian.com/blog/2021/10/21/kalkulator-pajak-pph-21-di-aplikasi-gadjian/
9. https://help-center.talenta.co/hc/en-us/articles/11235650939673-How-to-Calculate-Employee-Payroll-Run-Payroll-New
10. https://help-center.talenta.co/hc/id/articles/9133584187161-Bagaimana-Cara-Melakukan-Update-Payroll-Component-Tampilan-Baru
11. https://help-center.talenta.co/hc/en-us/articles/9352155855001-FAQs-Payrolls
12. https://help-center.talenta.co/hc/en-us/articles/11354961634329-How-to-Manage-Allowance-Payments-to-Ex-Employees-Ex-Employee-Allowance
13. https://help-center.talenta.co/hc/en-us/articles/9132852241049-How-to-Resign-Employees
14. https://help-center.talenta.co/hc/id/articles/11570351830553-Bagaimana-Cara-Mengelola-Pengaturan-Kompensasi-Cuti-Time-Off-Compensation
15. https://help-center.talenta.co/hc/en-us/articles/11159908928793-How-to-Manage-Employee-Payroll-Information-Employee-Payroll-Info
16. https://help-center.talenta.co/hc/en-us/articles/11604310788633-How-to-Manage-Pro-Rate-Settings
17. https://help.catapa.com/articles/apa-kegunaan-menu-retroactive-retroaktif-ce8d47a5-e971-405c-956c-3243e335adc1
18. https://help.catapa.com/articles/cutoff-data-manajemen-waktu-membatasi-periode-untuk-input-data-manajemen-waktu-bed30bce-f907-4282-9d4d-628fc9ccce1d
19. https://help.catapa.com/articles/aturan-penggajian-payroll-policy-bfc7cea3-02e1-4afa-9b49-5fdeb8a5ee49
20. https://help.catapa.com/articles/bagaimana-cara-melakukan-pemberhentian-karyawan-di-catapa-bccea92d-7c1c-4217-964d-8aa56450df43
21. https://help.catapa.com/articles/pengembalian-pajak-1-bulan-setelah-karyawan-berhenti-kerja-b460e678-c9dd-410b-bc47-eb9b3a367c00
22. https://help.catapa.com/articles/cara-proses-leave-payout-pembayaran-cuti-a89be0e7-f9b0-4bd1-b1dd-88362429839b
23. https://help.catapa.com/articles/penundaan-perhitungan-pajak-atas-additional-income-penghasilan-tambahan-8355efe1-cc4a-4b32-af2f-cfebb7335934
24. https://help.catapa.com/articles/langkah-langkah-melakukan-migrasi-pajak-d5b33f7b-e9a5-47d2-a56d-a4329e74dc61
25. https://help.catapa.com/articles/file-migrasi-data-laporan-bulanan-pajak-permanen-5135d2b1-0fa7-4b8f-95f0-5317a494cb31
26. https://help.catapa.com/articles/regular-salary-process-proses-gaji-reguler-93b5fc36-019b-435d-8028-dac8ee41b429
27. https://help.catapa.com/articles/payroll-data-migration-migrasi-data-penggajian-6ce84841-fda7-4a73-90f5-23fbd05631b3
28. https://help.catapa.com/articles/pengaturan-cutoff-penggajian-berdasarkan-paygroup-kelompok-gaji-7e67afff-8581-4a3f-b43c-e3bb8ee850f0
29. https://help.catapa.com/articles/dampak-aturan-cut-off-harian-pada-proses-allowance-tunjangan-modul-time-management-05f8de9d-5485-4bf3-ae7c-8e0f974d89e5
30. https://help.catapa.com/articles/apa-itu-proportional-calculation-perhitungan-prorata-4e6396fb-9aaa-4e1d-aa49-26cb2b1add42
31. https://help.catapa.com/articles/additional-income-penghasilan-tambahan-untuk-karyawan-baru-dan-karyawan-yang-diberhentikan-7bf847fa-1f09-4aeb-9f66-2bd7bc145b81
32. https://help.catapa.com/articles/akhir-tahun-eoy-awal-tahun-boy-checklist-2026-01a1e358-56f1-7975-bd8b-3afc4fb0b8b7
33. https://help.catapa.com/articles/perhitungan-pph-21-karyawan-berhenti-bekerja-yang-mendapatkan-pph-21-dtp-5f73cba0-fc96-4006-9841-cf2dc5b3ec44
34. https://www.gadjian.com/features/kalkulator-pph-karyawan
35. https://www.gadjian.com/blog/2026/03/28/deduction-gaji-dan-adjustment-payroll/ (blog)
36. https://www.gadjian.com/blog/2023/04/26/cara-menghitung-cut-off-gaji-karyawan/ (blog)
37. https://www.gadjian.com/blog/2026/05/18/cara-menghitung-gaji-karyawan-prorate/ (blog)
38. https://www.gadjian.com/blog/2023/02/24/perhitungan-pph-21-karyawan-resign/ (blog)
39. https://www.linovhr.com/en/payroll-modul/
40. https://gajihub.com/blog/cut-off-gaji/ (blog)
