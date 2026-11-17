# How Indonesian HRIS products implement leave (cuti / izin / sakit)

Research date: 16 Nov 2026. Sources: vendors' own help centres first, vendor blogs/feature pages second.
Every claim has its source URL after it. "(inferred)" = my reading, not stated by the source.

> Depth varies: Talenta and CATAPA have full public help centres; GajiHub has a short FAQ; Gadjian, LinovHR, KantorKu publish only feature pages/blogs; GreatDay has a small help site.

---

## Important legal context found along the way (2026)

- Talenta's editorial (12 Nov 2026) says the new **UU No. 27 Tahun 2026 tentang Pelindungan Ketenagakerjaan**, Pasal 118 ayat (6), means *"cuti bersama yang ditetapkan pemerintah tidak memotong hak cuti tahunan pekerja swasta"*. It tells HRIS users to keep cuti bersama as a separate category / company holiday, and to keep *istirahat panjang* (long leave) in its own ledger counted in calendar days. https://www.talenta.co/editorial/panduan-implementasi-uu-pelindungan-ketenagakerjaan-melalui-sistem-hris/
  - Same article: annual leave counted in working days; cuti bersama = holiday, does not cut balance; istirahat panjang counted in calendar days. https://www.talenta.co/editorial/panduan-implementasi-uu-pelindungan-ketenagakerjaan-melalui-sistem-hris/
  - Same article: maternity leave min 3 months + up to 3 more months with doctor letter (UU KIA 4/2024); pay 100% months 1–4, 75% months 5–6. https://www.talenta.co/editorial/panduan-implementasi-uu-pelindungan-ketenagakerjaan-melalui-sistem-hris/
  - This contradicts the older (SE Menaker 70/2018) behaviour still described in Talenta's help article on cuti bersama cutting annual leave (see below). So our build should make "cuti bersama deducts annual leave" a **setting, default OFF** (inferred).

---

## 1. Mekari Talenta (help-center.talenta.co)

### Structure
- Time Off menu pages: *Time off requests*, *Time off transaction* (assign policy, adjust balance, set assignment end date), *Balance history*, *Roster leave*, *Settings*. https://help-center.talenta.co/hc/id/articles/11193814259865-Sekilas-Tentang-Menu-Time-Off
- A policy is NOT automatically attached to everyone; HR must "Assign Time Off" per employee (or tick "Default time off for new employee" to auto-assign to new hires, optionally filtered). https://help-center.talenta.co/hc/id/articles/9351303115545-FAQs-Time-Management , https://help-center.talenta.co/hc/id/articles/11231340866585-Bagaimana-Cara-Membuat-Kebijakan-Cuti-Baru
- Talenta ships a "**Time Off Default**" set = *"cuti berdasarkan peraturan pemerintah"*, visible in View Settings. https://help-center.talenta.co/hc/id/articles/9351303115545-FAQs-Time-Management , https://help-center.talenta.co/hc/id/articles/11610339340185-Bagaimana-Cara-Mengelola-Pengaturan-Kebijakan-Cuti (exact list of default types not listed in text — screenshot only.)
- Codes: policy has a code, e.g. *"CT untuk Cuti Tahunan"*, *"Unpaid Leave (UL)"*; only the first 5 characters of the code show in attendance. https://help-center.talenta.co/hc/id/articles/11231340866585-Bagaimana-Cara-Membuat-Kebijakan-Cuti-Baru , https://help-center.talenta.co/hc/id/articles/11610339340185-Bagaimana-Cara-Mengelola-Pengaturan-Kebijakan-Cuti
- Policy option "This policy has unlimited balance" (for types with no quota, e.g. sick) (example inferred). https://help-center.talenta.co/hc/id/articles/11231340866585-Bagaimana-Cara-Membuat-Kebijakan-Cuti-Baru
- A customer's internal guide (Scribd, not official) shows Talenta set up with two sick types "Sakit Dengan Surat Dokter" (SDS) and "Sakit Tanpa Surat Dokter" (STS), STS limited to 1x per period, and no letter = salary cut. https://id.scribd.com/document/940525150/Absensi-Dan-Langkah-Pengajuan-Pada-Aplikasi-Talenta-v5 (customer config, not a Talenta default)

### Balance rules
- Policy Type (renewal cycle): **Anniversary** (renews on each join date), **Monthly** (renews every month on a set date), **Annually** (renews on a fixed day+month). https://help-center.talenta.co/hc/id/articles/11231340866585-Bagaimana-Cara-Membuat-Kebijakan-Cuti-Baru
- "First Emerge" settings: *Effective From Join Date*, *Prorate on first emerge*, *Emerge after month* (balance appears X months after joining), *First Emerge Status* (appears only once Permanent / Contract / Probation). Rounding rule for join date ("Employee who join before day ... rounded to 1 month"). https://help-center.talenta.co/hc/id/articles/11231340866585-Bagaimana-Cara-Membuat-Kebijakan-Cuti-Baru
- Worked example: join 1 Feb 2017, renew 1 Jan, emerge after 3 months → first balance 8 or 11 days depending on prorate/effective-from-join flags; full 12 from 2018/2019. https://help-center.talenta.co/hc/id/articles/11231340866585-Bagaimana-Cara-Membuat-Kebijakan-Cuti-Baru
- Monthly accrual exists: admin request article shows example policy *"karyawan mendapatkan 1,5 hari cuti per bulan dan kebijakan ini kedaluwarsa setelah 12 bulan"*. https://help-center.talenta.co/hc/id/articles/57466350284697-Bagaimana-Cara-Mengajukan-Cuti-sebagai-Super-Admin-Admin ; simulation example shows +3 days on 1 Apr then +1 day on 1 May. https://help-center.talenta.co/hc/id/articles/11611087815193-Bagaimana-Cara-Melakukan-Simulasi-Perhitungan-Cuti
- Prorate rounding setting e.g. *"1-4 = round down, 5-9 = round up"* (2.4 → 2, 2.6 → 3). https://help-center.talenta.co/hc/id/articles/11231340866585-Bagaimana-Cara-Membuat-Kebijakan-Cuti-Baru
- "Balance Generated" can vary by **Length of Service** (monthly/yearly) — i.e. more days for longer tenure. https://help-center.talenta.co/hc/id/articles/11231340866585-Bagaimana-Cara-Membuat-Kebijakan-Cuti-Baru
- Expiry options: **Months** (e.g. expires 3 months after emerging), **Selected day & month** (e.g. every 31 Dec), **Minimum expiry** (balance that emerges < N months before expiry rolls to next year), **Anniversary (monthly)**, **No expiry date**. https://help-center.talenta.co/hc/id/articles/11231340866585-Bagaimana-Cara-Membuat-Kebijakan-Cuti-Baru
- Carry forward: **Carry Forward** checkbox, **Carry Amount** (max days carried, example 2 of 3), **Carry Expired (Month)** (carried days usable N months after expiry; *"tidak boleh diisi dengan angka 0"*). https://help-center.talenta.co/hc/id/articles/11610339340185-Bagaimana-Cara-Mengelola-Pengaturan-Kebijakan-Cuti
- Negative balance: **Allow Minus** (*"karyawan bisa melakukan hutang cuti"*) + **Minus Amount** (e.g. 5 days). https://help-center.talenta.co/hc/id/articles/11610339340185-Bagaimana-Cara-Mengelola-Pengaturan-Kebijakan-Cuti
- Cash-out: **Time Off Compensation** = remaining leave paid out on resignation. https://help-center.talenta.co/hc/id/articles/11610339340185-Bagaimana-Cara-Mengelola-Pengaturan-Kebijakan-Cuti ; formula "Divided by": (5,000,000+500,000)/20×5 = 1,375,000. https://help-center.talenta.co/hc/en-us/articles/11570351830553-How-to-Manage-Time-Off-Compensation-Arrangements
- HR balance adjustment through "Time off transaction" (Assign / Adjust balance / Set assignment end date / Expired) with a description note per transaction. https://help-center.talenta.co/hc/id/articles/11193814259865-Sekilas-Tentang-Menu-Time-Off , https://help-center.talenta.co/hc/id/articles/11644176572825-Bagaimana-Cara-Menghentikan-Pemberlakukan-Kebijakan-Cuti-Expired-Cuti
- Initial balance upload done once; afterwards *"saldo karyawan akan secara otomatis di diperbaharui oleh sistem"*. https://help-center.talenta.co/hc/id/articles/23615155573273-Bagaimana-Cara-Set-Up-Kebijakan-Perusahaan-pada-Talenta
- Employees get a notification for balance expiring in < 30 days; balance detail shows history of additions and deductions. https://help-center.talenta.co/hc/id/articles/11271617702425-Sekilas-Tentang-Time-Off-di-Talenta-Mobile
- Time off simulation tool: pick policy + employee or join date + as-of date → shows each accrual line. https://help-center.talenta.co/hc/id/articles/11611087815193-Bagaimana-Cara-Melakukan-Simulasi-Perhitungan-Cuti
- Cuti bersama: help article (updated Oct 2025) cites SE Menaker 70/2018 and says admin cuts annual leave **manually** per employee via Attendance → Edit → Time Off. https://help-center.talenta.co/hc/id/articles/11677115343897-Bagaimana-Cara-Mengelola-Cuti-Bersama-Yang-Memotong-Cuti-Tahunan . BUT the FAQ also warns that manual attendance input does not affect balance. https://help-center.talenta.co/hc/id/articles/9351303115545-FAQs-Time-Management (contradiction in their docs; inferred that the edit-attendance time-off path does deduct while a plain status edit does not).
- Overtime → leave ("Overtime Leave", Talenta's cuti pengganti): needs activation by support; conversion by *Total duration* or *Minimum hours*; accumulation period *Continuous (No Expiration)*, expire on set date, or *No accumulation (expired Immediately)*; expiry counted from overtime approval date or request date. https://help-center.talenta.co/hc/id/articles/11620882056601-Bagaimana-Cara-Mengelola-Overtime-Leave , https://help-center.talenta.co/hc/id/articles/10919882813081-Bagaimana-Cara-Membuat-Kebijakan-Cuti-Overtime-Leave-pada-Menu-Settings
- Roster leave (mining-style rotation): converts days worked into leave balance. https://help-center.talenta.co/hc/id/articles/11220363863193-Bagaimana-Cara-Membuat-Kebijakan-Roster-Leave-pada-Menu-Settings

### Request rules
- Request types: **Full day**, **Half day – Before break**, **Half day – After break**; hourly also exists (export has "Start Time (Hourly)", "Hourly Duration"). https://help-center.talenta.co/hc/id/articles/57466350284697-Bagaimana-Cara-Mengajukan-Cuti-sebagai-Super-Admin-Admin , https://help-center.talenta.co/hc/id/articles/57466197041817-Bagaimana-Cara-Mengelola-Halaman-Time-Off-Request-Tampilan-Baru
- Per-policy settings: **Include Day Off** (if ticked, day-off days still deduct; so unticked = working days only (inferred)), **Allow Half Day**, **Set Schedule (Half Day)**, **Max Request** (max days per single request, e.g. 3), **Attachment Mandatory**, **Show** (visible in request list). https://help-center.talenta.co/hc/id/articles/11610339340185-Bagaimana-Cara-Mengelola-Pengaturan-Kebijakan-Cuti
- Attachments: up to 5 files. https://help-center.talenta.co/hc/id/articles/57466350284697-Bagaimana-Cara-Mengajukan-Cuti-sebagai-Super-Admin-Admin
- Delegate: *"Delegate approval during absence to"* (optional) on the request form; plus separate **Request Delegation** (delegate to, start/end date, notes). https://help-center.talenta.co/hc/id/articles/57466350284697-Bagaimana-Cara-Mengajukan-Cuti-sebagai-Super-Admin-Admin , https://help-center.talenta.co/hc/en-us/articles/11163111730969-How-to-Manage-Employee-Time-Off-Employee-Time-Management-Info
- Admin can file leave on behalf of an employee. https://help-center.talenta.co/hc/id/articles/57466350284697-Bagaimana-Cara-Mengajukan-Cuti-sebagai-Super-Admin-Admin
- Policy description is shown to the employee when they pick a policy. https://help-center.talenta.co/hc/id/articles/57466350284697-Bagaimana-Cara-Mengajukan-Cuti-sebagai-Super-Admin-Admin
- Cancellation: employee "Cancel" button on request. https://help-center.talenta.co/hc/en-us/articles/11163111730969-How-to-Manage-Employee-Time-Off-Employee-Time-Management-Info . Cancelling an already **approved** request: *"Super Admin atau Admin dapat merubah data ... Time Off yang sudah disetujui secara manual pada sub-menu Attendance"*. https://help-center.talenta.co/hc/id/articles/9351303115545-FAQs-Time-Management

### Approval
- Statuses: **pending** (shown as "Awaiting approval"), **approved**, **rejected**, **canceled**. https://help-center.talenta.co/hc/en-us/articles/11163111730969-How-to-Manage-Employee-Time-Off-Employee-Time-Management-Info , https://help-center.talenta.co/hc/id/articles/57466350284697-Bagaimana-Cara-Mengajukan-Cuti-sebagai-Super-Admin-Admin
- Multi-level "approval line"; Super Admin/Admin approving from the request page **bypasses all approval lines** (example of 3 lines). Bulk approve/reject of Pending. https://help-center.talenta.co/hc/id/articles/57466197041817-Bagaimana-Cara-Mengelola-Halaman-Time-Off-Request-Tampilan-Baru
- Approval detail view per request ("Approval" column). https://help-center.talenta.co/hc/en-us/articles/11163111730969-How-to-Manage-Employee-Time-Off-Employee-Time-Management-Info
- Approval rules (Settings > ESS > Approval): multiple layers via "Add more"; approver chosen by **Upper Job Position** (Value 1 = one level up, 2 = two levels up), **Employee ID**, or **Consultant**; rules ordered specific → general (All Employee). https://help-center.talenta.co/hc/id/articles/11371231766425-Bagaimana-Cara-Mengatur-atau-Mengubah-Approval
- Empty approver: **Auto Ascend** — *"apabila approval pada job position tersebut kosong, request akan diteruskan ke job position yang berada di layer atasnya"*. https://help-center.talenta.co/hc/id/articles/11371231766425-Bagaimana-Cara-Mengatur-atau-Mengubah-Approval
- Approver on leave: delegate field on the request + Request Delegation (see above).
- Notifications: email + push **approval reminder** for pending requests, daily/weekly/monthly ("Notify when any pending request"). https://help-center.talenta.co/hc/en-us/articles/11347538262425-How-to-Set-Up-Email-Push-Notif-Approval-Reminder
- Hourly leave per policy: *Enable hourly time off* + *Convert 1 day to [X] hours*. https://help-center.talenta.co/hc/en-us/articles/11194058723865-How-to-Manage-Employee-Time-Off-Policy

### Attendance & payroll
- Leave code (first 5 chars) shown on attendance. https://help-center.talenta.co/hc/id/articles/11231340866585-Bagaimana-Cara-Membuat-Kebijakan-Cuti-Baru
- Absence deduction basis (Payroll → Absence): **Based on Working Days**, **Based on Calendar Day**, **Custom** (salary ÷ fixed number), **Amount** (flat nominal). https://help-center.talenta.co/hc/en-us/articles/11413201536665-How-to-Manage-Basic-Settings-for-Attendance-Calculation
- Prorate settings: Calendar Day, Working Day, Custom on Calendar Day, Custom on Working Day; option "Count national holiday as working day"; shift-based option. https://help-center.talenta.co/hc/en-us/articles/11604310788633-How-to-Manage-Pro-Rate-Settings

### Reports
- Request export (spreadsheet): Request ID, Employee ID/Name, Job Position, Branch, Organization, Employment Status, SBU, Policy Code/Name, Start/End Date, Start/End Time (Hourly), Request Date, Approval Date, Time Off Type, Balance Used, Hourly Duration, Request Status; attachments export too. https://help-center.talenta.co/hc/id/articles/57466197041817-Bagaimana-Cara-Mengelola-Halaman-Time-Off-Request-Tampilan-Baru
- Balance history page; "Emerge History"; "Time Off Taken". https://help-center.talenta.co/hc/id/articles/11193814259865-Sekilas-Tentang-Menu-Time-Off , https://help-center.talenta.co/hc/en-us/articles/11163111730969-How-to-Manage-Employee-Time-Off-Employee-Time-Management-Info

---

## 2. Gadjian

Note: Gadjian has no public step-by-step help centre that I could find; its product behaviour is described in its feature pages and in product sections of its own blog. Lower detail than Talenta/CATAPA.

### Types
- Three request kinds: **cuti**, **izin**, **sakit**. *"Cuti adalah hak ketidakhadiran karyawan yang dijatah per tahun ... izin adalah ketidakhadiran untuk kepentingan tertentu di luar jatah cuti, dan sakit adalah ketidakhadiran karena alasan kesehatan yang biasanya disertai surat keterangan dokter"*; each recorded and reported separately. https://www.gadjian.com/features/aplikasi-cuti-izin-sakit
- Plus **unpaid leave** (*cuti di luar tanggungan*) as its own request type in approval settings. https://www.gadjian.com/blog/2026/10/26/multi-approval-cuti-karyawan/ ; pricing page lists *"Pengajuan & Persetujuan Cuti / Izin — Cakup cuti tahunan, unpaid, sakit, dsb"*. https://www.gadjian.com/pricing
- Employee can upload *surat keterangan* (sick note, permit letter) with the request. https://www.gadjian.com/features/aplikasi-cuti-izin-sakit , https://www.gadjian.com/blog/2022/10/03/aturan-potong-gaji-karena-sakit/

### Balance rules
- Leave period: supports *"periode cuti individu dan periode bersama"* (i.e. per-employee anniversary period and a common/company period) (interpretation inferred). https://www.gadjian.com/blog/2022/05/09/aturan-cuti-menikah-karyawan-kontrak-pkwt/
- **Single plafon** (same quota for all) or **multi plafon** (quota differs by grade or tenure). https://www.gadjian.com/blog/2022/11/11/cara-perhitungan-cuti-tahunan-karyawan/
- **Carry forward**: setting with *"jumlah cuti maksimal yang diakumulasikan ke periode berikutnya serta masa berlakunya"* (max days + validity). https://www.gadjian.com/blog/2022/11/11/cara-perhitungan-cuti-tahunan-karyawan/
- **Hutang cuti** (leave debt / negative balance) is calculated automatically. https://www.gadjian.com/features/aplikasi-cuti-izin-sakit
- Approved annual leave deducts the balance immediately (*"langsung memotong saldo cuti karyawan pada saat itu juga"*); example: 12 + 2 carry-forward, request 4 → 10 left (shows carry-forward days are used first) (inferred from the example). https://www.gadjian.com/blog/2022/05/09/aturan-cuti-menikah-karyawan-kontrak-pkwt/ , https://www.gadjian.com/blog/2020/05/16/apa-yang-dimaksud-dengan-unpaid-leave-karyawan-dan-bagaimana-aturannya/
- Leave cash-out (*cuti diuangkan*): set max days that can be cashed per period, working days per month, and base (basic salary only, or basic + fixed allowance); paid on the payslip at period end. https://www.gadjian.com/blog/2022/11/11/cara-perhitungan-cuti-tahunan-karyawan/
- Calendar of national holidays and cuti bersama visible to employees. https://www.gadjian.com/features/aplikasi-mobile-karyawan

### Approval
- Menu *Kehadiran > Pengaturan > Approval > Tambah Aturan Persetujuan*. Up to **4 levels** (not counting HR): atasan langsung, +1, +2, +3 levels above. Per request type (cuti, unpaid leave, izin, sakit can have different flows), assigned to selected employees. https://www.gadjian.com/blog/2026/10/26/multi-approval-cuti-karyawan/
- You choose which approver is decisive: **Final approver** (last level) or **Admin (HR)**. https://www.gadjian.com/blog/2026/10/26/multi-approval-cuti-karyawan/
- Admin list *Kehadiran > Kelola Cuti > Pengajuan Cuti* shows name, request date, number of days, approval progress, status. https://www.gadjian.com/blog/2026/10/26/multi-approval-cuti-karyawan/
- Manager can approve or reject **with a reason**; history kept for audit. https://www.gadjian.com/features/aplikasi-mobile-karyawan
- Employee notified of approval in the portal and by email. https://www.gadjian.com/faq

### Payroll
- Entering unpaid leave makes the payslip deduct automatically. https://www.gadjian.com/blog/2022/10/03/aturan-potong-gaji-karena-sakit/
- Prorate divisor setting (*Pengaturan > Gaji & LTHR*, item 11a): **hari kalender, hari kerja, atau input manual** (fixed number e.g. 25). https://www.gadjian.com/blog/2022/09/13/rumus-cara-perhitungan-gaji-prorata-bulanan/
- Gadjian's own formula: *"Potongan gaji = (Σ hari tidak bekerja : Σ hari kerja sebulan) x gaji sebulan"*; examples use 21 and 25 working days; 5-day week ÷21, 6-day week ÷25; hourly variant 1/173. https://www.gadjian.com/blog/2024/05/20/aturan-potong-gaji-karyawan-sesuai-pp-pengupahan/ , https://www.gadjian.com/blog/2022/04/27/ketentuan-cuti-tidak-berbayar/ , https://www.gadjian.com/blog/2026/05/18/cara-menghitung-gaji-karyawan-prorate/
- Sick without doctor's letter *"Dapat dipotong (dianggap mangkir)"* (legal guidance, not a setting). https://www.gadjian.com/blog/2022/10/03/aturan-potong-gaji-karena-sakit/

### Reports
- Downloadable *rekap sakit, izin dan cuti*; also visible to employee in GadjianKu. https://www.gadjian.com/features/aplikasi-cuti-izin-sakit

### Not documented publicly
- Half-day, hourly leave, min notice, max per request, backdating, cancellation/refund, delegate, approver-on-leave, attendance codes.

---

## 3. CATAPA (help.catapa.com)

### Types (three leave families + "absence" statuses)
- ESS leave statuses: **Leave (Annual)**, **Leave (Compensatory)** = cuti pengganti paying for overtime, **Leave (Other)**. https://help.catapa.com/articles/cara-mengajukan-cuti-melalui-employee-self-service-ess-036df92d-b637-48d4-a2e9-6d2fb43ff938
- **Cuti Lainnya (Other Leave)**: separate balance per type, HR creates as many as needed (code, name, description, *Tampilkan di ESS*), e.g. *Cuti Besar*, sick leave with a quota. HR adds balance per employee with year, grant date, valid-from and expiry date, amount. https://help.catapa.com/articles/fitur-cuti-lainnya-other-leave-61178edb-6278-414c-9c6f-aea00434f9dd
- Izin/sakit/special leave are modelled as **Attendance Status** of type **Absent** ("Ketidakhadiran", counted by duration not balance). Each has: code, name, **max duration (days)**, Show in ESS, option *"Perhitungan absensi mempertimbangkan akhir minggu dan hari libur sebagai hari kerja"*, **Lampiran** (attachment), and eligibility filters: has children, employment type, marital status, gender, religion. https://help.catapa.com/articles/setup-attendance-status-pada-modul-time-management-abb3ec9a-066e-49e7-aefe-6020a3aefdde , https://help.catapa.com/articles/fitur-cuti-lainnya-other-leave-61178edb-6278-414c-9c6f-aea00434f9dd
- *"Default Attendance CATAPA sudah mengikuti aturan pemerintah"*; Collective Leave, Holiday Overtime, Leave, Leave Early are built-in statuses; companies add Present/Absent types. https://help.catapa.com/articles/setup-attendance-status-pada-modul-time-management-abb3ec9a-066e-49e7-aefe-6020a3aefdde , https://help.catapa.com/articles/05-langkah-mudah-implementasi-catapa-time-management-957c21d5-38a9-41a7-85f6-7b36f2faa4da
- Absence duration counts working days per the *Working Days reference* (e.g. Mon–Sat; a 3-day absence from Friday = Fri, Sat, Mon). https://help.catapa.com/articles/pengaturan-policy-manajemen-waktu-3a101ecc-3df1-43af-8933-fa814f0b058b

### Balance rules (Leave Template)
- Template = yearly standard balance + **bonus balance** table (extra days, e.g. by tenure (inferred)). https://help.catapa.com/articles/setup-leave-template-untuk-karyawan-perusahaan-7d79440a-1500-4323-9aa4-7fafe7542fa9
- **First entitlement timing** (6 options): start date of current year; start date of next year (= after 12 months); start month of next year; permanent date of current year; permanent date of next year; next year on a specific date (e.g. 1 Jan). https://help.catapa.com/articles/setup-leave-template-untuk-karyawan-perusahaan-7d79440a-1500-4323-9aa4-7fafe7542fa9
- Frequency: **Yearly** (*"diberikan sepenuhnya (full) tiap awal tahun"*) or **Monthly** (*"berangsur (incremental) tiap bulannya"*). Plus "when employee may start using it" (months) — e.g. probation employees can use leave only after N months. https://help.catapa.com/articles/setup-leave-template-untuk-karyawan-perusahaan-7d79440a-1500-4323-9aa4-7fafe7542fa9 , https://help.catapa.com/articles/template-cuti-bagi-karyawan-probation-yang-baru-dapat-menggunakan-saldo-cuti-setelah-0c3fec85-e83a-49d6-b1e9-0cc788cb046b
- Expiry: specific date & year (e.g. 31 Dec, 0 years) or **duration in months** from grant. https://help.catapa.com/articles/setup-leave-template-untuk-karyawan-perusahaan-7d79440a-1500-4323-9aa4-7fafe7542fa9
- Proration for new joiners: on first entitlement / on second entitlement / no proration. https://help.catapa.com/articles/setup-leave-template-untuk-karyawan-perusahaan-7d79440a-1500-4323-9aa4-7fafe7542fa9
- Prorate month rounding (Leave Policy): join date ≤ 15 counts as a full month; last working date ≥ 20 counts as a full month (affects leave payout). Option to prorate when an employee's template changes mid-period. https://help.catapa.com/articles/pengaturan-policy-manajemen-waktu-3a101ecc-3df1-43af-8933-fa814f0b058b
- Template members chosen by organisation, job level, job title, location, employment type. https://help.catapa.com/articles/setup-leave-template-untuk-karyawan-perusahaan-7d79440a-1500-4323-9aa4-7fafe7542fa9
- **Carry-over = "perpanjangan saldo cuti"** (extension): policy sets max days extendable and max extension months (e.g. 3 → expires 3 months after normal expiry), and whether bonus days are included. **Employee must request extension via ESS**; button appears **1 month before expiry**; goes to approver; approved extension *"tidak dapat dibatalkan"*. Set either value to 0 to disable. https://help.catapa.com/articles/cara-memberlakukan-perpanjangan-periode-saldo-cuti-yang-diberikan-e0ff9c3c-42f1-40a8-a551-47e7a7e7fa29
- Balance formula shown in report: *balance + bonus − debt − annual leave usage − pending leave usage − collective leave usage* (pending requests already reserve balance). https://help.catapa.com/articles/leave-balance-reportlaporan-saldo-cuti-8775f985-e676-41c5-a199-672cc915e2d2
- Debt (*hutang cuti*): when a balance-deducting holiday (cuti bersama) hits a 0 balance, choose either *"Deduct employee's leave balance from next leave entitlement"* (becomes debt) or set attendance status to "Hadir" or "Cuti Potong Gaji". https://help.catapa.com/articles/pengaturan-policy-manajemen-waktu-3a101ecc-3df1-43af-8933-fa814f0b058b ; holiday setup default: not enough balance → deduct from next entitlement. https://help.catapa.com/articles/pengaturan-hari-libur-setup-holiday-387fd6a6-c191-429c-a7af-15090f1acba2
- **Cuti bersama** = holiday record of type *Collective Leave / Nasional / Keagamaan* with a **Deduct Leave Balance** checkbox, and an option to deduct from the same entitlement year as the holiday (otherwise oldest balance first). Deducted **automatically**. With monthly accrual, deductions are taken *"dari belakang periode"* (12/yr with 4 cuti bersama → accruals only Jan–Aug). https://help.catapa.com/articles/cara-menyetelsetting-cuti-bersama-yang-memotong-jatah-cuti-karyawan-5d39f2a7-4ce7-486f-b8ca-12b37cc8e0d0
- HR can add/edit/delete balances one by one or in bulk, or regenerate all balances for a year from templates; deletion only if unused. https://help.catapa.com/articles/pengelolaan-saldo-cuti-karyawan-24f8c07a-4a43-4ed0-acb0-855309c46fc0
- Cuti pengganti: overtime policy toggle *"Karyawan dapat mengajukan cuti pengganti sebagai tipe pembayaran"*. https://help.catapa.com/articles/pengaturan-policy-manajemen-waktu-3a101ecc-3df1-43af-8933-fa814f0b058b . Formula on a working day: paid overtime hours ÷ shift hours (2h OT / 8h shift = 0.25 day); on holidays uses a "max leave balance" value. https://help.catapa.com/articles/dasar-formula-perhitungan-cuti-pengganti-778efa2e-d017-4bea-941d-49d97b55905f . Balance has expiry type *Tidak terbatas / Terbatas*, bulk upload (Oct 2026). https://help.catapa.com/articles/migrasi-saldo-cuti-pengganti-01a17756-9f54-7aa7-8452-9ffc6710b6c3
- Leave payout (cash-out) for active and terminated employees with its own formula. https://help.catapa.com/articles/cara-proses-leave-payout-pembayaran-cuti-a89be0e7-f9b0-4bd1-b1dd-88362429839b

### Request rules
- Non-full-day leave: policy *"Employee can request Non-full Day Leave via ESS"* (Yes/No). If Yes, choose **Flexible Time** (any duration, by start/end time = hourly leave) or **Half Day** (duration forced = (shift − break) ÷ 2; end time auto-computed; blocked if not enough shift left). https://help.catapa.com/articles/penambahan-pengaturan-kebijakan-pengajuan-cuti-setengah-hari-019d2736-957c-7f2d-a82e-829801bb9037 , https://help.catapa.com/articles/aturan-durasi-cuti-tidak-sehari-penuh-non-full-day-leave-duration-setup-019f7dc8-1cac-7647-ada1-6790d3a905b8
- Default attendance status for a non-full-day leave is configurable (usually "Hadir"), which matters for daily allowances. https://help.catapa.com/articles/pengaturan-policy-manajemen-waktu-3a101ecc-3df1-43af-8933-fa814f0b058b
- Attachment: PDF up to 25 MB and/or image up to 4 MB. https://help.catapa.com/articles/cara-mengajukan-cuti-melalui-employee-self-service-ess-036df92d-b637-48d4-a2e9-6d2fb43ff938
- ESS hides leave types with zero balance; balances granted for a future date show *"Berlaku sejak [tanggal]"* (Aug 2026 update). https://help.catapa.com/articles/cara-mengajukan-cuti-melalui-employee-self-service-ess-036df92d-b637-48d4-a2e9-6d2fb43ff938
- Backdating limited by cutoff: *"Validate input attendance and overtime data based on default period"* — only this month / previous month / unlimited; attendance locked once payroll is processed. https://help.catapa.com/articles/pengaturan-policy-manajemen-waktu-3a101ecc-3df1-43af-8933-fa814f0b058b
- Overlap: admin can mark Present / Absent / Leave full-day as types that employees cannot overwrite; employees then cannot file leave on dates already holding those statuses. https://help.catapa.com/articles/pengaturan-untuk-mengganti-data-absensi-yang-sudah-ada-di-catapa-f7790d50-6779-48e2-86b6-0a06c75a6aa6
- Cancellation is its own request (**Leave Cancellation**) with its own approval template; half-day leave must be cancelled via ESS attendance cancellation menu. https://help.catapa.com/articles/bagaimana-cara-mengatur-template-persetujuan-approval-template-70ecaa3c-283b-4705-928f-db538da28183 , https://help.catapa.com/articles/pengaturan-untuk-mengganti-data-absensi-yang-sudah-ada-di-catapa-f7790d50-6779-48e2-86b6-0a06c75a6aa6

### Approval
- **Approval Template** per request type: Leave Entry, Leave Cancellation, Overtime Entry, Extend Leave Balance (and attendance). Step 1 default = **Supervisor**; add steps *By Superior Supervisor* or *Approver Group*. https://help.catapa.com/articles/bagaimana-cara-mengatur-template-persetujuan-approval-template-70ecaa3c-283b-4705-928f-db538da28183
- Workflow **Sequential** or **Non-sequential**. **Auto-advance**: a step is automatically Approved/Rejected after X days with no action. **Automatic approval**: whole entry auto Approved/Rejected X days after entry date or proposed date. (This is CATAPA's answer to "approver absent".) https://help.catapa.com/articles/pengaturan-policy-manajemen-waktu-3a101ecc-3df1-43af-8933-fa814f0b058b
- Statuses: **Disetujui (Approved)**, **Ditolak (Rejected)**, **Menunggu Persetujuan (Waiting for Approval)**; HR balance changes can land as *Tidak Dapat Disetujui*. https://help.catapa.com/articles/cara-mengajukan-cuti-melalui-employee-self-service-ess-036df92d-b637-48d4-a2e9-6d2fb43ff938 , https://help.catapa.com/articles/pengelolaan-saldo-cuti-karyawan-24f8c07a-4a43-4ed0-acb0-855309c46fc0
- Audit trail: **Riwayat Persetujuan (Approval History)** for both employee and manager, showing which step approved/rejected and when. https://help.catapa.com/articles/panduan-fitur-riwayat-persetujuan-bagi-manajer-6dee1ebe-636a-40d9-9a29-1d745813c92a , https://help.catapa.com/articles/panduan-fitur-riwayat-persetujuan-bagi-karyawan-897a5800-8aa8-45fa-98a7-ebdffe9019ce
- Manager approves in ESS: *Manajemen Karyawan > Persetujuan Absensi > Persetujuan Cuti*, sees attachment. https://help.catapa.com/articles/langkah-menyetujui-cuti-karyawan-dari-ess-79f679b7-24b0-4967-8994-fbcc370aff1b

### Attendance & payroll
- Each attendance status has an **Attendance Code** and name set by HR. https://help.catapa.com/articles/setup-attendance-status-pada-modul-time-management-abb3ec9a-066e-49e7-aefe-6020a3aefdde
- Built-in status "**Cuti Potong Gaji**" exists (unpaid leave). https://help.catapa.com/articles/pengaturan-policy-manajemen-waktu-3a101ecc-3df1-43af-8933-fa814f0b058b
- Deduction via formula variables: **WORKDAYS**, **NON_WORKDAYS**, **HOLIDAYS**. Example 1: `[GAJIPOKOK]/WORKDAYS` (working days, Jan 2020 → /20). Example 2: `[GAJIPOKOK]/(WORKDAYS+NON_WORKDAYS+HOLIDAYS)` (calendar days → /31, /29). Company chooses. https://help.catapa.com/articles/pengaturan-variabel-jumlah-hari-kerja-47142b67-e695-442e-b3a1-604ed018328b
- Time Management computes allowances/deductions that flow into payroll; needs payroll items of type attendance. https://help.catapa.com/articles/05-langkah-mudah-implementasi-catapa-time-management-957c21d5-38a9-41a7-85f6-7b36f2faa4da

### Reports
- **Leave Balance Report** (per entitlement year: valid from/to, extended to, remaining main/extended, current usable; detail: balance, bonus, debt, usage, pending, collective) with Excel export. https://help.catapa.com/articles/leave-balance-reportlaporan-saldo-cuti-8775f985-e676-41c5-a199-672cc915e2d2
- **Leave Report** (requests with entry date, leave date, type, description, approval status, attachment). https://help.catapa.com/articles/melihat-pengajuan-cuti-karyawan-dari-catapa-apps-60633c3a-24da-4754-bb49-c8849f54cf5a
- **Attendance Recap by Attendance Status** (pick up to 20 statuses, Excel export). https://help.catapa.com/articles/laporan-rekap-absensi-menurut-status-absensi-attendance-recap-by-attendance-status-03c3fb34-ca5c-4058-a198-743213762e65

## 4. LinovHR

Note: no public help centre found; details come from LinovHR's own feature pages/blog. The "Leave & Permit Policy" article is the most concrete source.

### Types
- Two families: **Leave** (quota-based cuti) and **Permit** (izin) *"on working days for urgent needs"*; for permits HR sets types, who is entitled, and *"the limit for permit requests that can be submitted"*. https://www.linovhr.com/en/time-module/
- HR sets leave types, who is entitled, quota *"flat or prorated"*. https://www.linovhr.com/en/time-module/
- Employee request includes leave type, notes, duration, and supporting document. https://www.linovhr.com/blog/sistem-informasi-cuti-pegawai-berbasis-web/

### Leave & Permit Policy settings (company-wide)
All from https://www.linovhr.com/fitur-leave-permit-policy/ :
- **Allowed Cancel of Approved Request** + who may cancel approved leave: **Requester**, **Administrator**, **Superior** (three separate switches).
- **Duration to Reject**: number of days after the request during which it can still be rejected.
- **Working Month Calculation Type**: months worked counted from **cut-off date** or **join date** (for proration).
- **Annual Leave**: which leave type counts as annual leave.
- **Generate Leave in Advance**: how many days before the entitlement date the quota appears.
- **Automatic Approved** + **Auto Approve In (days)**: pending requests auto-approve after N days.
- **Request Leave When Terminated**: whether an employee with a filed termination can still request leave.
- Separate **Leave Setting** covers quota, request procedure, and *pencairan cuti* (cash-out).

### Other
- Employee notified by email when approved; status visible in ESS. https://www.linovhr.com/en/faqs/faq-product-modules-and-features/
- ESS shows *"available leave or permit quotas"*. https://apps.apple.com/sn/app/linovhr-ess/id1570806192
- Not documented publicly: half-day, carry-over, negative balance, attendance codes, payroll formula, report list.

---

## 5. GajiHub (gajihub.com/faq)

Note: GajiHub's settings are a list of yes/no questions under *Pengaturan → Izin & Cuti*; FAQ quotes those questions verbatim.

### Types (menu tabs)
- **Cuti Tahunan, Cuti Khusus, Izin, Sakit, Unpaid Leave**: *"pilih cuti tahunan, cuti khusus, izin, sakit, atau unpaid leave -> pilih tambah pengajuan"*. https://gajihub.com/detail-faq/bagaimana-cara-menambahkan-cuti-izin-dan-sakit-melalui-website-gajihub/ (listed at https://gajihub.com/faq/kategori/kehadiran/3/)
- **Cuti Khusus** = list of special types with a max number of days each (archivable); *"Cuti khusus tidak mengurangi saldo cuti tahunan"*, examples *cuti menikah, cuti melahirkan atau keguguran, cuti karena anggota keluarga meninggal dunia*. https://gajihub.com/faq/kategori/pengaturan-izin-cuti/
- On mobile, Cuti Khusus request = pick type, date, note, **upload attachment**. https://gajihub.com/faq/kategori/mobile-apps/2/

### Settings documented (quoted questions)
All at https://gajihub.com/faq/kategori/pengaturan-izin-cuti/ unless noted:
- Annual: *"Berapa maksimal hari sebelum tanggal cuti pertama karyawan dapat mengajukan cuti dari aplikasi ess?"* (how many days before the leave start an employee may request — a booking-window/notice setting; exact meaning (min vs max) is ambiguous in their wording (inferred)).
- Annual: *"Apakah dapat mengajukan cuti tahunan setengah hari?"* (half-day yes/no). Unpaid leave can also be half-day. https://gajihub.com/faq/kategori/kehadiran/2/
- Annual: *"Apakah sisa cuti tahun sebelumnya bisa diuangkan?"* (cash-out).
- Annual: *"Apakah sisa cuti bisa digunakan untuk tahun berikutnya?"* (carry-over on/off; if on, remaining leave *"otomatis tidak hangus"*). https://gajihub.com/detail-faq/bagaimana-cara-agar-sisa-cuti-tahunan-dibawa-ke-tahun-berikutnya/
- Sick: *"Apakah karyawan dalam pengajuan sakitnya diwajibkan untuk melampirkan file?"* (doctor letter mandatory yes/no).
- Sick: *"Apakah karyawan dalam pengajuan sakitnya dibatasi jumlah pengajuannya?"* → max sick requests **per month**.
- **Cuti bersama** for staff without entitlement yet becomes **hutang cuti**: e.g. Imlek → 1 day debt, deducted next year when entitlement arrives. https://gajihub.com/detail-faq/apa-yang-dimaksud-cuti-bersama-terhitung-sebagai-hutang-untuk-karyawan-yang-belum-memiliki-jatah-cuti/
- Leave period follows the system automatically regardless of permanent/contract status (cannot reset everyone to 1 Jan). https://gajihub.com/faq/kategori/kehadiran/2/
- Quota can differ per department, job title, or tenure. https://gajihub.com/cuti/
- Supports *"periode cuti individu dan periode bersama"*. https://gajihub.com/en/

### Balances & admin
- Balance deducted on approval; employee sees balance in app. https://gajihub.com/cuti/
- HR edits balance via *Kehadiran → Izin Cuti → Lihat Sisa Cuti* with two fields: **"Sisa cuti periode ini"** and **"Sisa cuti periode lalu"** (current vs carried-over). https://gajihub.com/faq/kategori/payroll/ ; import balances via Excel. https://gajihub.com/faq/kategori/kehadiran/

### Approval
- Approval rules: *Pengaturan → Perusahaan → Approval → Tambah Aturan Approval*; fields Nama Aturan, **Berlaku Pada** (request type: Cuti, Izin, Reimburse...), **Berlaku Untuk** (all / division / job), **Alur Approval** rows processed top-down: **Atasan Level 1/2/3**, **Struktur Organisasi**, **Jabatan atau Pangkat**. https://gajihub.com/detail-faq/bagaimana-cara-membuat-alur-approval-bertingkat/
- Multi-level approval only on the **Elite** plan; single approval in free plan. https://gajihub.com/cuti/
- Approver approves/rejects izin, cuti, sakit, unpaid leave from Home → approval. https://gajihub.com/detail-faq/bagaimana-cara-melakukan-approval-di-aplikasi-gajihub/
- Push notifications for request status. https://apps.apple.com/id/app/gajihub-payroll-absensi/id1604540147?l=id
- Cancel approved leave: admin opens the approved request → **"batalkan persetujuan"**. https://gajihub.com/faq/kategori/kehadiran/2/

### Attendance & payroll
- *"Karyawan yang mengajukan izin, cuti, sakit, dan unpaid leave tidak terhitung hadir hari kerja"*. https://gajihub.com/faq/kategori/kehadiran/2/
- Admin can set daily status *"Hadir, Cuti, Izin, dll"*; there is also *tugas luar* and *"belum ada status"*. https://gajihub.com/faq/kategori/kehadiran/3/
- Leave policy synced with payroll; cash-out processed with payroll. https://gajihub.com/cuti/ . GajiHub blog formula for cash-out: *"1/25 x upah x hak cuti yang belum diambil"*. https://gajihub.com/blog/perhitungan-cuti-tahunan/

### Reports
- Export leave requests (csv/xlsx; approval status in last column) and export remaining balances. https://gajihub.com/faq/kategori/kehadiran/2/
- Leave calendar on dashboard. https://gajihub.com/cuti/

---

## 6. KantorKu (Dealls)

Note: no public help centre found (support via email/WhatsApp). Sources are KantorKu's own feature page and a long product blog listing "22 fitur Leave Management". Treat as marketing-level detail.

- Types: Annual, Sick (*"Surat dokter dapat diunggah sebagai lampiran jika diperlukan"*), Unpaid (*"otomatis mempengaruhi perhitungan payroll bulan bersangkutan"*), Maternity & Paternity, **Special Leave** with defaults *"menikah (3 hari), keluarga meninggal (2 hari), khitanan anak (2 hari)"*, and Custom types. https://kantorku.id/blog/hris-terbaik-di-indonesia/
- Accrual monthly or yearly; tenure tiers example *"masa kerja 1-3 tahun dapat 12 hari/tahun, 3-5 tahun dapat 15 hari/tahun"*; proration for mid-year join/leave. https://kantorku.id/blog/hris-terbaik-di-indonesia/
- Carry-over with cap, example *"maksimal 5 hari"*; excess *"hangus atau diuangkan"*; expiry with reminder to employees. https://kantorku.id/blog/hris-terbaik-di-indonesia/
- **Cuti Bersama Deduction** setting (deduct or not). https://kantorku.id/blog/hris-terbaik-di-indonesia/
- Half-day (morning/afternoon, *"Saldo cuti berkurang 0,5 hari"*); **Hourly Leave** (*"ke dokter 2 jam"*). https://kantorku.id/blog/hris-terbaik-di-indonesia/ (A LinovHR blog claims KantorKu has *"restricted half-day leave settings"* — competitor claim. https://www.linovhr.com/en/blog/best-hris-software-outsourcing/)
- Approval: multi-level *"karyawan → supervisor → HR"* or single; **Leave Delegation** when the approver is on leave; also *Acting Manager and Delegation*. https://kantorku.id/blog/hris-terbaik-di-indonesia/
- Overtime → leave: *"Tukar Lembur Jadi Cuti"*. https://kantorku.id/fitur/attendance-management/aplikasi-cuti-karyawan-online/
- System checks balance on submit; if insufficient it *"dapat memberikan peringatan atau menolak pengajuan"*. https://kantorku.id/blog/workflow-approval-cuti/
- Reports/views: Leave Calendar, Team Availability View, **Leave Liability Report** (value of all unused leave if cashed out). https://kantorku.id/blog/hris-terbaik-di-indonesia/
- Sanction module includes *"leave deduction"* (cut leave as a penalty). https://www.kantorku.id/pricing/
- Not documented: exact settings names, statuses, payroll formula, carry-over expiry months.

---

## 7. GreatDay HR (help.greatdayhr.com) and Hadirr

### GreatDay HR
- Request form: for self **or another employee**, leave type (e.g. *"Annual Leave, Sakit SWC"*), start/end date, message, attachment. https://help.greatdayhr.com/id/cuti/mengajukan-cuti/
- Status names: fully approved, **partially approved** (*"disetujui sebagian"* — one approver still pending), cancelled, **"Direvisi"** (sent back for revision). https://help.greatdayhr.com/id/cuti/mengajukan-cuti/
- Approver actions: Approve, **Revise**, Reject; mass approval; history. Revise/Reject need a reason (customer guide). https://id.scribd.com/presentation/691719937/Panduan-Geratday-Untuk-Staff-Atau-Pegawai , https://id.scribd.com/document/805649557/126-Peraturan-Terkait-Hak-Cuti-Karyawan-di-Indonesia-Ketentuan-Pengajuan-dan-Proses-Pengelolaan-Cuti-secara-Digital
- Employee can cancel a fully approved request (*"Anda dapat membatalkan permintaan cuti yang telah sepenuhnya disetujui"*). https://help.greatdayhr.com/id/cuti/membatalkan-cuti/
- Leave type form sections: *Pengaturan Umum, Penugasan Karyawan, Permintaan Validasi, Distribusi*. https://help.greatdayhr.com/id/cuti/menambahkan-mengubah-tipe-cuti/
- Leave type fields (customer-uploaded admin module, unofficial): *Hitung Hari* (working vs calendar days), *Eligibility Leave*, *Available after* (months from join), *Pemotongan jatah*, half/full day, *Repeat Yearly*, *Carry Over Leave*, *Enable minus* (*"hutang cuti"*). https://id.scribd.com/document/584742419/Module-Admins
- Admin edits balance per employee (*"Ubah Jatah Cuti"*). https://help.greatdayhr.com/id/cuti/mengubah-leave-balance/
- Payroll: system *"automatically calculate ... leave deductions"*. https://greatdayhr.com/en-en/features/attendance-management/e-leave/

### Hadirr (Gadjian's sister attendance app)
- Leave/izin/sakit requests with approval *"tidak terbatas pada satu orang karena disesuaikan dengan struktur organisasi"*. https://www.hadirr.com/blog/aplikasi-hrd-gratis-berbasis-web/
- Attendance letter codes in Hadirr's own Excel guide: **H** Hadir, **C** Cuti, **S** Sakit, **I** Izin, **A** Abstain/alpa. This is the common Indonesian convention, not a documented product setting. https://www.hadirr.com/blog/contoh-absen-karyawan-excel/
- Data is imported into Gadjian for payroll. https://www.gadjian.com/blog/2022/10/03/aturan-potong-gaji-karena-sakit/

---

## (a) Comparison table

Legend: ✔ documented · ? not found in public docs · (paid) = higher plan only

| Feature | Talenta | Gadjian | CATAPA | LinovHR | GajiHub | KantorKu | GreatDay |
|---|---|---|---|---|---|---|---|
| Custom leave types | ✔ policies w/ code | ✔ | ✔ Other Leave + Absent statuses | ✔ leave + permit | ✔ Cuti Khusus | ✔ | ✔ |
| Gov't default types shipped | ✔ "Time Off Default" | ? | ✔ "Default Attendance ... aturan pemerintah" | ? | ✔ "ijin khusus yang tersedia" list (inferred) | examples 3/2/2 days | ? |
| Separate izin / sakit flows | via policies | ✔ cuti/izin/sakit/unpaid | ✔ Absent status w/ max days | ✔ Permit | ✔ tabs | ✔ | via types |
| Unlimited-balance type | ✔ | ? | ✔ (Absent = duration, no balance) | ? | ✔ (izin/sakit no quota (inferred)) | ? | ? |
| Accrual yearly / monthly | ✔ Annually/Monthly/Anniversary | ? | ✔ Yearly/Monthly | flat/prorate | ? | ✔ | ? |
| Leave year: anniversary vs fixed date | ✔ both | ✔ individual/common period | ✔ 6 first-grant options | cut-off or join date | ✔ individual/common period | ? | ? |
| First grant after N months / on permanent | ✔ Emerge after / status | ? | ✔ next-year date / permanent date | ? | ? | ✔ (probation no leave) | ✔ Available after |
| Prorate joiners + rounding | ✔ prorate + 1–4/5–9 | ✔ formula | ✔ ≤15th=full month | ✔ | ? | ✔ | ? |
| Tenure-based quota | ✔ Length of Service | ✔ multi plafon | ✔ bonus table | ? | ✔ | ✔ 12→15 | ? |
| Expiry options | ✔ months / date / none | ✔ masa berlaku | ✔ date / months | ? | ✔ hangus unless carry | ✔ | ? |
| Carry-over: max days + months | ✔ Carry Amount + Carry Expired | ✔ max + validity | ✔ "perpanjangan", employee must request | ? | ✔ on/off only | ✔ cap | ✔ on/off |
| Negative balance / hutang cuti | ✔ Allow Minus + amount | ✔ | ✔ debt from next entitlement | ? | ✔ cuti bersama debt | ? | ✔ Enable minus |
| HR manual balance adjust w/ note | ✔ transactions | ? | ✔ add/edit/regen | ? | ✔ two fields | ? | ✔ |
| Cuti bersama auto-deduct | manual per employee | ? | ✔ holiday flag "Deduct Leave Balance" | ? | ✔ (as debt) | ✔ setting | ? |
| Cuti pengganti (overtime→leave) | ✔ Overtime Leave (add-on) | ? | ✔ Compensatory | ? | ? | ✔ | ? |
| Cash-out (diuangkan) | ✔ on resign | ✔ period-end | ✔ Leave Payout | ✔ pencairan | ✔ | ✔ | ? |
| Half-day | ✔ before/after break | ? | ✔ flexible or exact half | ? | ✔ | ✔ 0.5 | ✔ |
| Hourly leave | ✔ convert 1 day = X h | ? | ✔ flexible time | ? | ? | ✔ | ? |
| Max days per request | ✔ Max Request | ? | ✔ Absent max days | permit limit | ✔ special leave max; sick/month | ? | ? |
| Notice / booking window | ? | ? | ? | ? | ✔ days-before question | ? | ? |
| Attachment mandatory switch | ✔ per policy | upload | ✔ per Absent status | upload | ✔ sick | upload | upload |
| Count working days only | ✔ unless Include Day Off | ? | ✔ toggle per status | ? | ? | ? | ✔ working vs calendar |
| Backdate limit | ? | ? | ✔ cutoff (this/prev month); lock after payroll | ? | ? | ? | ? |
| Overlap block | ? | ? | ✔ non-overwritable statuses | ? | ? | ? | ? |
| Cancel approved leave | admin via Attendance | ? | ✔ cancellation request + approval | ✔ who-can-cancel switches | ✔ admin | ? | ✔ employee |
| Delegate / approver away | ✔ delegate + Auto Ascend | ? | ✔ auto-advance after X days | ✔ auto-approve after N days | ? | ✔ delegation | ? |
| Multi-level approval | ✔ layers | ✔ up to 4 + HR | ✔ sequential / non-seq | ✔ (inferred: superior + admin) | ✔ (paid) | ✔ | ✔ (partially approved) |
| Admin override / bypass | ✔ bypass all lines | ✔ HR as decider | ✔ | ✔ admin cancel | ✔ | ? | ? |
| Approval history / audit | ✔ approval detail | ✔ progress | ✔ Riwayat Persetujuan | ? | ✔ status in export | ✔ history | ✔ history |
| Notifications | email + push reminders | email + portal | ESS | email | push | ✔ | in-app |
| Attendance code per type | ✔ ≤5 chars (CT, UL) | ? | ✔ Attendance Code | ? | statuses Hadir/Cuti/Izin | ? | ? |
| Unpaid deduction divisor choice | ✔ working/calendar/custom/amount | ✔ calendar/working/manual | ✔ formula WORKDAYS / all days | ? | ? | auto | auto |
| Reports | request export, balance history | rekap download | balance report, leave report, recap | dashboard | request + balance export, calendar | calendar, liability report | history, calendar |

## (b) Common denominator — what every product does (must-haves for Mini HRIS)

Only items that every product with documentation shows (where a vendor is silent I note it):
1. **Several leave types, configurable by HR**, with at least: annual leave (with balance), sick, izin/permission, special paid leave (marriage, birth, death…), unpaid leave. (All 7.)
2. **Per-type quota/balance per employee**, shown to the employee in self-service before they apply. (All 7.)
3. **Balance auto-deducted when a request is approved** (CATAPA also reserves it while pending). (Talenta, Gadjian, CATAPA, GajiHub, KantorKu explicit; others implied.)
4. **Employee request form**: type, start/end date, reason/notes, **file attachment** (surat dokter etc.). (All 7.)
5. **Approval by the direct superior (atasan langsung)** with approve/reject, and HR/admin able to act too. Multi-level is offered by every vendor (GajiHub only on paid plan). Build: N-level chain from reporting line + HR.
6. **Statuses** at minimum: pending/menunggu persetujuan → approved/disetujui, rejected/ditolak, cancelled/dibatalkan.
7. **Notification** to approver and requester (email and/or in-app). (All that document it.)
8. **HR can enter leave on behalf of an employee and edit balances.** (Talenta, CATAPA, GajiHub, GreatDay explicit.)
9. **Approved leave writes into attendance** (day shows as cuti/izin/sakit, not absent/alpa) and **unpaid leave flows into payroll as a deduction**. (All that document payroll.)
10. **Carry-over / expiry of annual leave** as a company setting (6 of 7; LinovHR silent).
11. **Cash-out of remaining leave** (cuti diuangkan), at least on resignation (6 of 7; GreatDay silent).
12. **Export / recap** of leave requests and balances (Excel/CSV). (Talenta, Gadjian, CATAPA, GajiHub explicit.)

## (c) Nice extras (seen in 1–3 products)
- Leave policy **simulation** tool (Talenta).
- **Monthly accrual** with cuti bersama deducted "from the back of the period" (CATAPA).
- **Carry-over as an employee request** that needs approval, available 1 month before expiry (CATAPA).
- **Expiry reminder** < 30 days (Talenta; KantorKu mentions reminders).
- **Auto-ascend / auto-approve / auto-advance** after X days if approver idle (Talenta, CATAPA, LinovHR).
- **Delegation** of approval while away (Talenta, KantorKu).
- **Who-may-cancel-approved-leave switches** (requester / admin / superior) and cancellation needing its own approval (LinovHR, CATAPA).
- **Revise** (send back) status in addition to reject (GreatDay).
- **Eligibility filters** per type: gender, religion, marital status, has children, employment type (CATAPA) — good for cuti haid, melahirkan, paternity, ibadah.
- **Max sick requests per month** and doctor-letter-mandatory switch (GajiHub).
- **Exact half-day computed from shift minus break** (CATAPA).
- **Backdate cutoff** and **lock after payroll processed** (CATAPA).
- **Leave calendar / team availability** (GajiHub, KantorKu, GreatDay).
- **Leave liability report** (value of unused leave) (KantorKu).
- **Overtime → cuti pengganti** with conversion and expiry (Talenta, CATAPA, KantorKu).
- **Roster leave** for rotation sites (Talenta).
- **Bulk approve** (Talenta, GreatDay).
- **Tenure tiers / bonus days** (Talenta, Gadjian, CATAPA, KantorKu).

## (d) Default numbers found
| Number | Where | Source |
|---|---|---|
| Policy code shown in attendance = first **5 characters** (e.g. CT, UL) | Talenta | https://help-center.talenta.co/hc/id/articles/11231340866585-Bagaimana-Cara-Membuat-Kebijakan-Cuti-Baru |
| Max **5 attachments** per request | Talenta | https://help-center.talenta.co/hc/id/articles/57466350284697-Bagaimana-Cara-Mengajukan-Cuti-sebagai-Super-Admin-Admin |
| Expiry notification for balance expiring in **< 30 days** | Talenta | https://help-center.talenta.co/hc/id/articles/11271617702425-Sekilas-Tentang-Time-Off-di-Talenta-Mobile |
| Prorate rounding **1–4 down, 5–9 up** | Talenta | https://help-center.talenta.co/hc/id/articles/11231340866585-Bagaimana-Cara-Membuat-Kebijakan-Cuti-Baru |
| Examples: Max Request **3**, Minus Amount **5**, Carry Amount **2**, Carry Expired **3 months** (cannot be 0) | Talenta | https://help-center.talenta.co/hc/id/articles/11610339340185-Bagaimana-Cara-Mengelola-Pengaturan-Kebijakan-Cuti |
| Join on/before **15th** counts as full month; last day on/after **20th** counts as full month | CATAPA | https://help.catapa.com/articles/pengaturan-policy-manajemen-waktu-3a101ecc-3df1-43af-8933-fa814f0b058b |
| Extension button appears **1 month** before expiry; example max **3 days** / **3 months** | CATAPA | https://help.catapa.com/articles/cara-memberlakukan-perpanjangan-periode-saldo-cuti-yang-diberikan-e0ff9c3c-42f1-40a8-a551-47e7a7e7fa29 |
| Attachment PDF **25 MB**, image **4 MB** | CATAPA | https://help.catapa.com/articles/cara-mengajukan-cuti-melalui-employee-self-service-ess-036df92d-b637-48d4-a2e9-6d2fb43ff938 |
| Cuti pengganti = OT hours ÷ shift hours (2/8 = 0.25 day) | CATAPA | https://help.catapa.com/articles/dasar-formula-perhitungan-cuti-pengganti-778efa2e-d017-4bea-941d-49d97b55905f |
| Approval up to **4 levels** + HR | Gadjian | https://www.gadjian.com/blog/2026/10/26/multi-approval-cuti-karyawan/ |
| Unpaid deduction divisor **÷21** (5-day week) / **÷25** (6-day week); hourly **1/173** | Gadjian | https://www.gadjian.com/blog/2026/05/18/cara-menghitung-gaji-karyawan-prorate/ |
| Carry-forward cap example: max balance **18** → only **6** carried | Gadjian | https://www.gadjian.com/blog/2022/11/11/cara-perhitungan-cuti-tahunan-karyawan/ |
| Special leave defaults **menikah 3, keluarga meninggal 2, khitanan anak 2** days; half-day = **0.5**; carry-over example **5** days; tenure **12 → 15** days | KantorKu | https://kantorku.id/blog/hris-terbaik-di-indonesia/ |
| Cuti bersama before entitlement = **1 day debt** per day | GajiHub | https://gajihub.com/detail-faq/apa-yang-dimaksud-cuti-bersama-terhitung-sebagai-hutang-untuk-karyawan-yang-belum-memiliki-jatah-cuti/ |
| Cash-out formula example **1/25 × upah × sisa cuti** | GajiHub blog | https://gajihub.com/blog/perhitungan-cuti-tahunan/ |
| Customer setup: sick-without-letter (STS) **1× per period** | Talenta customer (Scribd) | https://id.scribd.com/document/940525150/Absensi-Dan-Langkah-Pengajuan-Pada-Aplikasi-Talenta-v5 |

**Not found:** no vendor documents a built-in default like "doctor letter required after 2 days" — every vendor exposes it as a per-type *attachment required yes/no* switch (Talenta, CATAPA, GajiHub). A "letter after N days" rule would be our own extension (inferred). No vendor documents a default minimum notice (e.g. H-7); KantorKu's blog only gives *"minimal H-7 atau H-14"* as a policy example (seen in search snippet of the page). https://kantorku.id/blog/cuti-tidak-disetujui/

## Build implications for Mini HRIS (inferred)
- Make **cuti bersama → deduct annual leave** a setting, default **OFF**, because UU 27/2026 Pasal 118(6) (per Talenta's Nov 2026 editorial) says it no longer cuts annual leave for private workers; older vendor docs still describe deducting.
- Model three things like CATAPA does: **balance-based types** (annual, other quota leave, cuti pengganti) vs **duration-based types** (izin, sakit, special leave with max days) vs **unpaid**.
- Keep a **balance ledger** (grant, accrual, adjust, use, cancel/refund, expire, carry, debt) — Talenta's "transactions" and CATAPA's "balance + bonus − debt − usage − pending − collective" show this shape.
- Payroll: deduction = salary ÷ divisor × unpaid days, divisor selectable: **working days in period / calendar days / fixed number (21, 25…)** — all three vendors that document it offer this choice.
