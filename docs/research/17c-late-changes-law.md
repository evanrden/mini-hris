# Review 6: late exits, overpaid wages, mid-year migration, late overtime, BPJS start month

Checked 24 Nov 2026.

Tags:
- **[law]** = the regulation's own text, quoted from the local copies in `mini-hris-notes/law/` or from a primary PDF.
- **[official]** = DJP or BPJS guidance, templates, FAQ pages or slides.
- **[practice]** = practitioner sources (DDTC, Hukumonline, Talenta).
- **Not found** = I searched and found no rule.

Quotes are cleaned of OCR noise. The English after "=" is my gloss. [n] refers to the source list at the end.

Files read for this review:
- Local: `pmk168.txt`, `pp36_2021.txt`, `pp35_2021.txt`, `pp68_2009.txt`, `uu27.txt`.
- Newly saved: `law/kep102_2004.pdf/.txt` (Kepmenakertrans 102/2004).
- Earlier downloads: `research/payslip/pdf/` (PP 44/2015, Perpres 82/2018, Perdir BPJS Kesehatan 67/2021, Permenaker 5/2021) and the Coretax converters `research/payslip/bpa1.xlsx` and `bp21.xlsx`.
- Read without saving: PP 45/2015 (the local PDF from another session) and PP 46/2015 (the BPJS site copy).

One correction to earlier notes: overpaid wages may be deducted without consent under PP 36 **Ps 63(4)**, not Ps 64. The skill file `wage-payment-rules.md` said Ps 64.

---

## 1. Exit recorded late (left 30 Sep, September already paid with TER and reported on a BPMP)

### 1.1 The last tax period is fixed by the exit date, not by the date HR records it
- [law] PMK 168 Ps 1 angka 18: "Masa Pajak Terakhir adalah masa Desember, Masa Pajak tertentu di mana Pegawai Tetap berhenti bekerja, atau Masa Pajak tertentu di mana Pensiunan berhenti menerima uang terkait pensiun." = the last tax period is December, or the tax period in which the permanent employee stops working. [1]
- [law] PMK 168 Ps 15(1):
  - (a) "setiap Masa Pajak selain Masa Pajak Terakhir dihitung menggunakan tarif efektif bulanan" = TER applies only to periods other than the last one;
  - (b) "Masa Pajak Terakhir yaitu sebesar selisih antara Pajak Penghasilan Pasal 21 yang terutang selama 1 (satu) Tahun Pajak atau bagian Tahun Pajak dengan Pajak Penghasilan Pasal 21 yang telah dipotong pada Masa Pajak selain Masa Pajak Terakhir" = last-period tax is the tax due for the (part) year minus the TER tax already withheld. [1]
- [law] Lampiran B I: the recalculation "dilakukan pada: a. bulan di mana Pegawai Tetap berhenti bekerja atau pensiun; ... c. bulan Desember untuk Pegawai Tetap yang bekerja sampai dengan akhir Tahun Pajak" = it is done in the month the employee stops working, or in December for those still employed at year-end. [1]
- The question cited "Ps 12". PMK 168 Ps 12 only sets the tax base for other recipient groups; the last-period rule is in Ps 1 angka 18, Ps 15 and Lampiran B I.2.
- **Conclusion [law]:** if the employee stopped working in September, September is the Masa Pajak Terakhir. That stays true even if HR finds out in November.
  - No article lets the employer move the recalculation to the month the error is found or the month money is paid. **Not found**, searched: PMK 168 body and Lampiran, PP 58/2023 as summarised in PMK 168, DJP Coretaxpedia.
  - November is not a tax period in which he "berhenti bekerja", so November cannot be his Masa Pajak Terakhir.
- **Day-count trap [law]:** in Tuan D's example he "berhenti bekerja pada PT W" "pada tanggal 1 September 2024". His last tax period is **August**: TER covers January to July, and the bukti potong covers "Masa Pajak Januari sampai dengan Agustus 2024".
  - So the trigger is the last day actually worked. 1 September is treated as the first day not employed.
  - The app must store the **last working day** and take the Masa Pajak Terakhir from it. With a last day of 30 Sep, the last period is September. [1]

### 1.2 How to correct it (pembetulan)
- [official] Coretaxpedia, quoted by DDTC: for an employee who stops working mid-year, "di masa pajak akhir tersebut cukup dibuatkan bukti pemotongan tahunan A1 (BP A1) dan tidak perlu bukti potong bulanan pegawai tetap (BPMP)".
  - If a BPMP already exists, Coretax refuses the BPA1 with the message "Sudah ada pemotongan BPMP pada masa pajak tersebut". DJP's instruction: "Mohon batalkan BPMP terlebih dahulu." [2][3]
- [official] DDTC also cites PER-11/PJ/2025 Ps 7(1)e (a BPA1 is made for every Masa Pajak Terakhir) and Ps 7(1)g (which repeats the PMK 168 definition).
  - Ps 7(2): give the BPA1 to the employee no later than 1 month after the last tax period ends. [2][4]
  - I could not open the PER-11/PJ/2025 PDF itself: the pajak.go.id links return 404 or a bot page. These articles are quoted second-hand, so tag them [practice] until checked.
- [official] A KPP Madya Jaksel II speaker, quoted by DDTC on a different error (invalid NIK), described the general fix as: "pemberi kerja perlu membatalkan bukti potong lama, serta melakukan pembetulan SPT Masa" = cancel the old slip and file a corrected SPT Masa. [5]
- [law] PMK 168 Ps 21(4): "Dalam hal terdapat kelebihan penyetoran pajak pada pembetulan Surat Pemberitahuan Masa, kelebihan penyetoran tersebut dapat diperhitungkan dengan Pajak Penghasilan Pasal 21 ... yang terutang pada bulan-bulan berikutnya, tanpa harus berurutan." = an overpayment that results from a corrected SPT Masa can be offset against PPh 21 of later months, not necessarily the next one. [1]
- [law] Refund to the employee: PMK 168 Ps 21(1): the excess "wajib dikembalikan oleh Pemotong Pajak kepada Pegawai Tetap ... beserta dengan pemberian bukti pemotongan Pajak Penghasilan Pasal 21, paling lambat akhir bulan berikutnya setelah Masa Pajak Terakhir" = refund it, with the bukti potong, by the end of the following month (here, end of October). DTP tax is excluded (Ps 21(2)). [1]
  - When the exit is found in November, that deadline has already passed. PMK 168 states no penalty for a late refund to the employee (**not found**).
  - Interest on a corrected SPT Masa that shows *underpayment* comes from UU KUP. I did not re-read it in this pass, so check before coding.
- **The correct steps, in order:**
  1. Cancel September's BPMP for this person.
  2. Issue a BPA1 for January to September: `TaxPeriodMonthStart` = first month at this employer, `TaxPeriodMonthEnd` = 9, `StatusOfWithholding` = PartialYear.
  3. File a pembetulan of the September SPT Masa PPh 21.
  4. Refund the lebih bayar, or deal with the kurang bayar (see below).
- If the result is **kurang bayar** (more tax due), the former employee has no later wage to withhold it from. PMK 168 is silent on recovering it (**not found**). [practice] The employer pays it with the pembetulan and claims it from the ex-employee, or absorbs it.

### 1.3 Payments to a former employee after they stopped working
- [law] PMK 168 Ps 1 angka 15: "Mantan Pegawai adalah orang pribadi yang sebelumnya merupakan Pegawai di tempat pemberi kerja, tetapi sudah tidak lagi bekerja di tempat tersebut." = a former employee is someone who used to work for the employer but no longer does. [1]
- [law] PMK 168 Ps 5(1)h: their taxable income is "penghasilan atau imbalan yang diterima atau diperoleh Mantan Pegawai, yang dapat berupa: 1. jasa produksi; 2. tantiem; 3. gratifikasi ...; 4. bonus; dan 5. imbalan lain yang bersifat tidak teratur." = production bonus, tantiem, gratuities, bonus and other irregular pay. [1]
- [law] Rate:
  - Ps 12(8): the base is "sebesar jumlah penghasilan bruto sebagaimana dimaksud dalam Pasal 5 ayat (1) huruf h" = the gross amount;
  - Ps 16(6): "dihitung menggunakan tarif Pasal 17 ayat (1) huruf a" = Pasal 17 rates;
  - Lampiran B VII: Pasal 17 rate × gross "yang diterima atau diperoleh Mantan Pegawai dalam 1 (satu) Masa Pajak" = per tax period, with no PTKP and no biaya jabatan. [1]
- [law] Example (Lampiran C VI.3): Tuan O retires on 1 April 2024 and is paid jasa produksi of Rp60,000,000 on 1 October 2024. Tax = "5% x Rp60.000.000,00 = Rp3.000.000,00", withheld in October with its own bukti potong. [1]
- **Tax object code:**
  - [official] The Coretax BP21 converter v4 REF sheet has **no** "Mantan Pegawai" code (checked every code; **not found**). [6]
  - [official] The pre-Coretax e-Bupot 21/26 upload format still lists "21-100-11 | Mantan Pegawai yang Menerima Jasa Produksi, Tantiem, Bonus atau Imbalan Kepada Mantan Pegawai | 411121 | 100 | TIDAK FINAL". [7]
  - In Coretax, check the e-Bupot dropdown for the current code before coding. Do not hard-code 21-100-11.
- **What this means for a late-found exit:**
  - Arrears of *regular* pay for the months worked (salary for September) are not Mantan Pegawai income. They belong in the January to September recalculation, through the pembetulan.
  - Only genuinely *irregular* pay made after the exit (a bonus, or other irregular pay) uses the Mantan Pegawai route in the month paid.
  - The law does not say how to treat regular-pay arrears (such as late overtime) paid after exit (**not found**). [practice] Treat them as September income (pembetulan), because they relate to the period worked. The alternative is to treat them as "imbalan lain yang bersifat tidak teratur" at Pasal 17 rates in the month paid. Flag this for a tax adviser.

### 1.4 Can the unused-leave payout be paid later and still be final?
- [law] PP 68/2009 Ps 1 angka 4: Uang Pesangon is income paid "sehubungan dengan berakhirnya masa kerja atau terjadi pemutusan hubungan kerja, termasuk uang penghargaan masa kerja dan uang penggantian hak" = it includes uang penggantian hak. [8]
- [law] Ps 2(1): taxed by "pemotongan Pajak Penghasilan Pasal 21 yang bersifat final". Ps 2(2): it is "dianggap dibayarkan sekaligus dalam hal sebagian atau seluruh pembayarannya dilakukan dalam jangka waktu paling lama 2 (dua) tahun kalender" = it counts as a lump sum if paid within at most 2 calendar years. [8]
- [law] Elucidation of Ps 2(2): payment in instalments within 2 calendar years "dianggap sebagai pembayaran secara sekaligus, dan dihitung sebagai satu kesatuan untuk pengenaan pajaknya". Worked example: payments in December 2009 and February 2010 are taxed together, at 0% on the first 50M and then 5%. So the 2 years are **calendar years** (the exit year and the next one), not 24 months. [8]
- [law] Ps 6(1)-(2): any part "yang terutang atau dibayarkan pada tahun ketiga dan tahun-tahun berikutnya" is taxed at Pasal 17 rates on that year's gross, and "tidak bersifat final". The BP21 code is 21-100-25. [8][6]
- **Answer:** yes. A leave payout for a September 2026 exit, paid in November 2026 (or at any time up to 31 Dec 2027), stays final under PP 68/2009 and is reported on a BP21 with code 21-401-01.
  - Which masa: PMK 168 Ps 19(1)a sets the tax point at "pembayaran atau terutangnya penghasilan ..., sesuai dengan peristiwa yang terjadi lebih dahulu" = payment or the income falling due, whichever comes first. [1]
  - "Terutangnya penghasilan" is not defined in PMK 168 (**not found**). If the payout was fixed and due on the exit date, a strict reading puts it in September's masa.
  - [practice] Most payroll systems withhold in the month paid. Default to the payment month, warn when the payment month is later than the exit month, and let a tax adviser override.

---

## 2. Salary paid for days after the leaving date (overpayment)

- [law] UU 27/2026 Ps 135(1): "Hak Pekerja/Buruh atas Upah dan imbalan dalam bentuk lain timbul pada saat terjadi Hubungan Kerja ... dan berakhir pada saat putusnya Hubungan Kerja." = the right to wages ends when the employment ends. So pay for days after the leaving date is not owed. [9]
- [law] PP 36/2021 Ps 58(1)g lists "kelebihan pembayaran Upah" among the "hal-hal yang dapat diperhitungkan dengan Upah" = items that may be offset against wages.
  - Ps 58(2): offsetting is "dilaksanakan sesuai dengan Perjanjian Kerja, Peraturan Perusahaan, atau Perjanjian Kerja Bersama". [10]
- [law] Ps 63(1)f allows a wage deduction for "kelebihan pembayaran Upah".
  - **Ps 63(4): "Pemotongan Upah sebagaimana dimaksud pada ayat (1) huruf f dilakukan tanpa persetujuan Pekerja/Buruh."** = an overpayment can be deducted **without the worker's consent**.
  - Compare 63(3): rent and debts need "kesepakatan tertulis atau perjanjian tertulis". [10]
- [law] Cap, Ps 65: "Jumlah keseluruhan pemotongan Upah sebagaimana dimaksud dalam Pasal 63 paling banyak 50% (lima puluh persen) dari setiap pembayaran Upah yang diterima Pekerja/Buruh." = all Ps 63 deductions together are capped at 50% of **each** wage payment. The overpayment recovery counts toward that cap. [10]
- [law] UU 27/2026 Ps 134(4)g leaves "hal-hal yang dapat diperhitungkan dengan Upah" to a future PP. Until then PP 36 Ps 58-65 still apply (UU 27 Ps 310, from earlier review). [9]
- **Gaps (not found in PP 36 or UU 27):**
  - What to do when there is no later wage payment to deduct from, because the person has left.
  - Whether the cap or the offset rule applies to *non-wage* exit money (uang penggantian hak, pesangon). Those are not "Upah", so Ps 63 does not plainly cover them.
- [law, via practice] The general civil rule, KUHPerdata Ps 1359: "Tiap pembayaran mengandalkan adanya suatu utang; apa yang telah dibayar tanpa diwajibkan untuk itu, dapat dituntut kembali." Ps 1360: whoever receives what was not owed "wajib mengembalikannya". The text is quoted from Hukumonline; I did not open a primary KUHPerdata copy. [11]
- **Tax side:** if the overpayment sits in the exit month, that month's BPA1 should show the income actually earned.
  - If it is found after the run is paid, cancel and re-issue the bukti potong (pembetulan), or record the repayment as a negative in the same tax period.
  - PMK 168 has no rule on wages that are later repaid (**not found**). Flag it for an adviser.

---

## 3. Mid-year system migration (same employer)

- [law] The December (or exit) calculation covers the whole year at **this employer**, whichever software produced the earlier months:
  - Ps 8(5): neto "merupakan seluruh jumlah penghasilan bruto ... dalam 1 (satu) Tahun Pajak atau bagian Tahun Pajak dikurangi dengan pengurangan yang diperbolehkan".
  - Lampiran B I.2 angka 5a: bruto "yang diterima atau diperoleh dari pemberi kerja dikurangi dengan biaya jabatan, iuran terkait program pensiun dan hari tua, dan zakat ... dalam Tahun Pajak bersangkutan".
  - Ps 15(1)b: subtract the PPh 21 "yang telah dipotong pada Masa Pajak selain Masa Pajak Terakhir". [1]
- [law] Deductions:
  - Ps 10(1)b: the employee's own pension and old-age contributions to BPJS Ketenagakerjaan (JHT 2% + JP 1%) for **all** months;
  - Ps 10(2): biaya jabatan "5% (lima persen) dari penghasilan bruto, paling banyak Rp6.000.000,00 ... setahun atau paling banyak Rp500.000,00 ... sebulan". The month count is the months worked **at the employer** (e.g. 12), not the months since migration.
  - Ps 10(3): biaya jabatan is counted "pada masing-masing pemberi kerja" = per employer. A software change does not create a second employer. [1]
- [law] PTKP is the status at 1 January (Ps 9(4)). The migration must carry it over unchanged. [1]
- [official] Coretax BPA1 template, from `research/payslip/bpa1.xlsx` [12]:
  - `TaxPeriodMonthStart` "Diisi dengan bulan awal bekerja" and `TaxPeriodMonthEnd` "bulan akhir bekerja". Use the employment months, e.g. 1-12, even if the new system started in July.
  - `StatusOfWithholding` = FullYear "wajib 1-12". `NumberOfMonths` is only for Annualized (0 otherwise).
  - Income buckets: `SalaryPensionJhtTht`, `IncomeTaxBenefit`, `OtherBenefit` ("Tunjangan Lainnya / Lembur"), `Honorarium`, `InsurancePaidByEmployer`, `Natura`, `TantiemBonusThr`.
  - Deductions: `PensionContributionJhtThtFee`, `Zakat`.
  - `Article21IncomeTax`: "Diisi dengan total PPh pasal 21 yang telah dipotong pada BPMP | DIISI 0". Fill 0, because Coretax takes the January to November tax from the BPMPs already filed.
  - `PrevWhTaxSlip`: "Nomor bukti potong sebelumnya wajib valid jika ingin digunakan penggabungan bukti potong" (only for merging another employer's slip).
- [official] Coretaxpedia: "Untuk pemindahan pegawai antar cabang (NITKU) yang masih dalam satu NPWP tidak perlu dibuatkan BPA1/BPA2. Cukup penyesuaian pemotongan bulanan". A BPA1 is made only "Jika pegawai pindah ke pemberi kerja dengan NPWP berbeda". [13]
  - So the test is the **NPWP**. Same NPWP = same employer = one BPA1 for the year, even across systems and branches.
- **What the migration must import, per employee:**
  1. Year-to-date gross per BPA1 bucket (not one total).
  2. Year-to-date employer JKK + JKM + BPJS Kesehatan (the `InsurancePaidByEmployer` part of gross).
  3. Year-to-date employee JHT 2% + JP 1%, and zakat paid through payroll.
  4. Year-to-date TER PPh 21 withheld per month, with any DTP shown separately.
  5. First month of employment this year, and the PTKP status at 1 January.
  6. Any final-tax items (pesangon, BP21) kept apart.
- The imported tax must equal the BPMPs filed in Coretax. Coretax uses its own BPMP totals, not the app's numbers, so a mismatch makes the payslip's December figure differ from the BPA1. [practice/inference]
- **Previous employer (different NPWP) is different:**
  - [law] Lampiran C, Tuan D: "PT AB dapat memperhitungkan penghasilan yang diterima atau diperoleh dari pemberi kerja sebelumnya yaitu PT W, dalam hal Tuan D menunjukkan Bukti Pemotongan Pajak Penghasilan Pasal 21 Masa Pajak Terakhir dari PT W" = the new employer *may* include the earlier income only if the employee shows the previous employer's last-period bukti potong. [1]
  - Without the slip, count only this employer's months (biaya jabatan capped at 500k × those months, full PTKP).
  - With the slip, merge using `WorkForSecondEmployer` + `PrevWhTaxSlip`; Coretax "akan memvalidasi dan melakukan penghitungan porsi PPh". [12][13]

---

## 4. October overtime paid in November

### 4.1 Which tax period
- [law] PMK 168 Ps 19(1)a: "Saat terutang Pajak Penghasilan Pasal 21 ... yaitu pada saat terjadinya: a. pembayaran atau terutangnya penghasilan yang bersangkutan, sesuai dengan peristiwa yang terjadi lebih dahulu" = the tax point is payment or the income falling due, whichever is earlier.
  - Ps 19(3): withholding "dilakukan paling lambat akhir bulan saat terutang". [1]
- Applying it [law + inference]:
  - **Overtime is due on the November pay date** (the company's PK/PP/PKB uses an attendance cut-off, so October overtime is payable with November pay): both events fall in November. It is November income, taxed with TER in November's BPMP. This is the normal case.
  - **Overtime was due in October but paid late in November:** "terutangnya" came first, so strictly it is October's masa. October's BPMP would need a pembetulan.
  - PMK 168 does not define when employee income "terutang" (**not found**).
- [practice] Indonesian payroll software builds this in: Talenta's "Cut Off & Tax Settings" set an attendance cut-off for "overtime, late deductions, lunch allowance", separate from the payroll period. [14]
- **Default for the app:** tax the overtime in the month it is payable under the company's cut-off rule (normally the payment month). Flag an overtime line whose due date is before the run month.

### 4.2 Is late overtime fined?
- [law] Overtime pay is a wage. PP 35/2021 Ps 1 angka 8: "Upah Kerja Lembur adalah Upah yang dibayarkan oleh Pengusaha kepada Pekerja/Buruh yang melaksanakan pekerjaan dalam waktu kerja lembur". [15]
- [law] When wages are due: PP 36 Ps 55(1): "Pengusaha wajib membayar Upah pada waktu yang telah diperjanjikan antara Pengusaha dengan Pekerja/Buruh." Ps 55(4): "Jangka waktu pembayaran Upah oleh Pengusaha tidak boleh lebih dari 1 (satu) bulan." [10]
- [law] Fine, PP 36 Ps 61(1): "Pengusaha yang terlambat membayar dan/atau tidak membayar Upah sebagaimana dimaksud dalam Pasal 55 ayat (1) dikenai denda, dengan ketentuan:
  - a. mulai dari hari keempat sampai hari kedelapan terhitung tanggal seharusnya Upah dibayar, dikenakan denda sebesar 5% (lima persen) untuk setiap hari keterlambatan dari Upah yang seharusnya dibayarkan;
  - b. sesudah hari kedelapan, apabila Upah masih belum dibayar, dikenakan denda keterlambatan sebagaimana dimaksud pada huruf a ditambah 1% (satu persen) untuk setiap hari keterlambatan dengan ketentuan 1 (satu) bulan tidak boleh melebihi 50% (lima puluh persen) dari Upah yang seharusnya dibayarkan; dan
  - c. sesudah sebulan, apabila Upah masih belum dibayar, dikenakan denda keterlambatan sebagaimana dimaksud pada huruf a dan huruf b ditambah bunga sebesar suku bunga tertinggi yang berlaku pada bank pemerintah."
  - Ps 61(2): the fine "tidak menghilangkan kewajiban Pengusaha untuk tetap membayar Upah". [10]
- [law] UU 27/2026 Ps 135(6): "Pemberi Kerja yang karena kesengajaan atau kelalaiannya mengakibatkan keterlambatan pembayaran Upah, dikenai denda sesuai dengan persentase tertentu dari Upah" = the fine requires intent or negligence. The PP 36 schedule stays until the new PP. [9]
- **A specific due date for overtime pay: not found.**
  - Kepmenakertrans 102/2004 has no payment-timing article. I read all 16 articles; Ps 4(1) only says "wajib membayar upah lembur". [16]
  - PP 35/2021 Ps 31 sets the rates. Its only timing text is Ps 34(3), and that covers overtime paid "dengan sebutan lain": "Pelaksanaan pembayaran Upah Kerja Lembur ... diatur dalam Perjanjian Kerja, Peraturan Perusahaan, atau Perjanjian Kerja Bersama". [15]
  - UU 27/2026 Ps 116(5) leaves overtime details to a future PP. [9]
- **Answer:** overtime is due on the date agreed in the PK/PP/PKB (Ps 55(1)), and the pay period may not exceed one month (Ps 55(4)).
  - October overtime paid on the November pay date under a written cut-off rule is **not late**.
  - Overtime paid after its agreed date is late wages. The Ps 61 fine runs from the 4th day after the due date, on "Upah yang seharusnya dibayarkan". Whether that means only the late overtime or the whole month's wage is not stated (**not found**). [practice] Compute it on the late amount only.

---

## 5. BPJS for a new hire who joins on the last day(s) of a month with no working day

### 5.1 BPJS Ketenagakerjaan (JKK, JKM, JHT, JP)
- [law] Membership starts only once registered and the first contribution is paid:
  - PP 44/2015 Ps 6(2)-(3) (JKK/JKM): "BPJS Ketenagakerjaan wajib mengeluarkan nomor kepesertaan paling lama 1 (satu) hari kerja sejak formulir pendaftaran diterima secara lengkap dan benar serta Iuran pertama dibayar lunas" and "Kepesertaan pada BPJS Ketenagakerjaan mulai berlaku sejak nomor kepesertaan dikeluarkan".
  - PP 46/2015 Ps 7(2)-(3) (JHT): the same wording.
  - PP 45/2015 Ps 3(1) (JP): "Kepesertaan pada program Jaminan Pensiun mulai berlaku sejak Pekerja terdaftar dan Iuran pertama telah dibayarkan dan disetor".
  - Permenaker 5/2021 Ps 3(4) and (7): the number is issued "pada hari yang sama saat formulir pendaftaran diterima secara lengkap dan benar serta Iuran pertama dibayar lunas", and JKK/JKM/JHT membership "mulai berlaku sejak nomor kepesertaan dikeluarkan". [17][18][19][20]
- [law] Contributions are monthly, per "bulan Iuran":
  - PP 44 Ps 21(2): "setiap bulan, paling lambat tanggal 15 bulan berikutnya dari bulan Iuran yang bersangkutan";
  - PP 46 Ps 19(2): the same;
  - PP 45 Ps 30(3): "setiap bulan paling lambat tanggal 15 bulan berikutnya". [17][18][19]
- [official] BPJS Ketenagakerjaan FAQ no. 14: membership "dinyatakan sah dan berlaku sejak formulir pendaftaran diterima dan iuran pertama sudah dibayar lunas (cash basis). Apabila tanggal iuran pertama lunas tidak sesuai dengan tanggal awal kepesertaan sebagaimana dinyatakan pada formulir F1 PU, maka tanggal awal kepesertaan disesuaikan dengan Bulan Tahun (BLTH) tanggal iuran pertama lunas." = the start is moved to the month in which the first contribution is paid. (Stated for employers; the same cash-basis logic is applied to workers.) [21]
- **Proration or skipping a join month with no working day: not found.** Searched PP 44, 45 and 46/2015, Permenaker 5/2021 and the BPJS TK FAQ.
  - The first iuran month follows the month the worker is actually registered and the first contribution paid.
  - A hire on 30/31 October who is registered in November first pays for November.
  - If HR registers them in October, October is a full contribution month. There is no daily proration; the base is "Upah sebulan" (PP 44 Ps 19).
- Registration deadline:
  - [official/law, from earlier review] new workers must be registered within 30 days of starting work (BN 2015 snippet, not re-read).
  - PP 44 Ps 6(1) and PP 46 Ps 7(1) give 30 working days to return the forms.
  - Risk: before registration, the employer bears the accident risk itself. That clause was not re-read here.

### 5.2 BPJS Kesehatan
- [law] Perpres 82/2018 Ps 13(1): "Pemberi Kerja wajib mendaftarkan dirinya dan Pekerjanya sebagai Peserta Jaminan Kesehatan kepada BPJS Kesehatan dengan membayar Iuran."
  - Ps 13(5): until the employer registers and pays, it "wajib bertanggung jawab pada saat Pekerjanya membutuhkan pelayanan kesehatan".
  - Ps 39(1): contributions are paid "paling lambat tanggal 10 (sepuluh) setiap bulan". [22]
- [official] Perdir BPJS Kesehatan 67/2021, private-sector PPU ("Pegawai Swasta"):
  - "5). Perhitungan tagihan iuran untuk Pegawai Swasta dibuat secara kolektif per Badan Usaha melalui sistem BPJS Kesehatan berdasarkan perhitungan jumlah peserta pada akhir bulan sebelumnya."
  - "6). Pendaftaran peserta yang dilakukan setelah tanggal perhitungan iuran, diperhitungkan pada tagihan iuran bulan berikutnya." [23]
  - So the bill is built from the headcount at the end of the previous month. A worker added after the billing cut-off appears on the next month's bill.
  - The text does not say whether that bill also charges the join month (**unclear**).
- **Proration: not found** (Perpres 82/2018, Perdir 67/2021).
- **Answer:** no regulation sets a special rule for a join date with no working day. In both schemes the first contribution month is the month in which the worker is registered (and, for BPJS TK, the first iuran paid), always for a full month.
  - A last-day joiner registered in the following month starts contributing in the following month.
  - The real-world source of truth is the BPJS invoice (SIPP / EDABU).

---

## What this means for Mini HRIS

1. **Exit date drives the tax period.** Store `last_working_day`. Masa Pajak Terakhir = the month of that date. Never move it to the month HR records the exit or the month money is paid.
2. **Late-recorded exit (the exit month is already Paid with TER):**
   - Keep the Paid run unchanged in the app.
   - Create a **tax correction record** for the exit month: Pasal 17 recalculation for January to the exit month, with an instruction to cancel that month's BPMP, issue a BPA1 for that masa, and file a pembetulan of that SPT Masa.
   - Put the cash effect (refund of lebih bayar, or a recovery or employer cost for kurang bayar) on the next open run as a clearly labelled line ("Koreksi PPh 21 masa 09/2026").
   - Warn that the refund deadline (end of the month after the exit) may already have passed.
3. **Do not run the Pasal 17 recalculation in November** for someone who left in September.
   - In later months, a former employee may only get Mantan Pegawai items: irregular pay at Pasal 17 rates × gross for that masa, no PTKP, on a BP21.
   - Make the Coretax object code configurable. The BP21 v4 REF has no Mantan Pegawai code; the old e-Bupot code was 21-100-11.
4. **Regular-pay arrears for months worked** (salary or overtime for September paid after exit) go into the exit-month recalculation through the correction. Never put them in a new TER month.
5. **Leave payout after exit:**
   - Final PPh 21 under PP 68/2009, BP21 21-401-01, cumulative with any other pesangon/UPMK/UPH paid in the exit year and the next calendar year.
   - From 1 January of the third calendar year: code 21-100-25, Pasal 17 rates, non-final.
   - Default the masa to the payment month and warn when it is later than the exit month.
6. **Overpayment after the leaving date:**
   - It is "kelebihan pembayaran Upah". Deduct it without consent (PP 36 Ps 63(4)), but with all Ps 63 deductions together at most 50% of that wage payment (Ps 65).
   - Never offset it automatically against the leave payout or pesangon. Those are not Upah, and the rule is unclear; require a recorded written agreement.
   - Any remainder becomes a receivable (KUHPerdata 1359), outside payroll.
7. **Migration:**
   - Require an opening-balance import per employee: YTD per BPA1 bucket, employer JKK/JKM/Kes, employee JHT+JP, zakat, TER tax per month, DTP, employment start month and PTKP at 1 January.
   - The December calculation uses the whole year at this NPWP. Months worked come from employment dates, not from migration. BPA1 `TaxPeriodMonthStart` = the employment start month.
   - `Article21IncomeTax` = 0 in the export. Reconcile the imported tax with the Coretax BPMP list before December.
8. **Previous employer (different NPWP):** merge only when the employee supplies the previous BPA1 number (`PrevWhTaxSlip`). Never merge silently.
9. **Overtime timing:**
   - Each overtime line carries `work_month` and `due_date`, where the due date comes from a company cut-off setting written in the PK/PP/PKB.
   - Tax it in the run of its due or payment month. Flag lines paid after their due date: the Ps 61 fine runs from day 4 (5% a day, then +1% a day, capped at 50% a month, then bank interest). Show the fine calculation as a suggestion for HR; do not add it automatically.
10. **BPJS start month:**
    - Add a per-employee `bpjs_tk_start_month` and `bpjs_kes_start_month` (the month of registration and first iuran). There is no proration.
    - Default for a hire with no paid working day in the join month: first contribution month = the next month. HR can override to match the SIPP/EDABU invoice.

---

## Not found (searched)
- Any rule letting the last-period recalculation move to a later month (PMK 168, DJP Coretaxpedia).
- A definition of when employee income "terutang" (PMK 168).
- A Mantan Pegawai object code in the Coretax BP21 v4 converter.
- The PER-11/PJ/2025 primary PDF (the pajak.go.id link returns 404 / a bot page). Ps 7 is quoted via DDTC.
- The overtime payment due date (Kep 102/2004, PP 35/2021, UU 27/2026).
- The base for the Ps 61 fine when only part of the wage is late.
- Recovering overpaid wages when there is no further wage payment; offsetting against pesangon or UPH.
- BPJS TK or Kes proration, or a "no working day in the join month" rule.
- Whether the BPJS Kes "next month" bill also covers the join month.

## Sources
1. PMK 168/2023 (local `law/pmk168.txt`): https://www.peraturan.go.id/files/permenkeu-no-168-tahun-2023.pdf
2. DDTC, "Pegawai Resign di Tahun Berjalan, Dibuatkan BPMP atau BPA1?" (5 Apr 2026, quoting Coretaxpedia and PER-11/PJ/2025) [practice quoting official]: https://news.ddtc.co.id/berita/nasional/1818490/pegawai-resign-di-tahun-berjalan-dibuatkan-bpmp-atau-bpa1
3. DJP FAQ Coretax no. 80 (Telegram channel) [official]: https://t.me/s/FAQcoretax?after=993
4. DDTC, "Kapan Bikin Bupot A1 bagi Pegawai yang Resign dalam Tahun Berjalan?" [practice]: https://news.ddtc.co.id/review/konsultasi-coretax/1813273/kapan-bikin-bupot-a1-bagi-pegawai-yang-resign-dalam-tahun-berjalan
5. DDTC, "Penting bagi Perusahaan! Pastikan NIK Karyawan Terdaftar di Coretax" [practice quoting a KPP official]: https://news.ddtc.co.id/berita/nasional/1816929/penting-bagi-perusahaan-pastikan-nik-karyawan-terdaftar-di-coretax
6. DJP BP21 Excel-to-XML converter v4 (local `research/payslip/bp21.xlsx`) [official]: https://pajak.go.id/sites/default/files/2025-04/BP21%20Excel%20to%20XML%20v.4.xlsx
7. DJP e-Bupot 21/26 upload format (pre-Coretax) [official]: https://static.pajak.go.id/download/bupot21/FORMAT_UPLOAD_EBUPOT21.xlsx
8. PP 68/2009 (local `law/pp68_2009.txt`).
9. UU 27/2026 Ketenagakerjaan (local `law/uu27.txt`): https://peraturan.bpk.go.id/Download/425330/UU%20Nomor%2027%20Tahun%202026.pdf
10. PP 36/2021 Pengupahan (local `law/pp36_2021.txt`): https://peraturan.go.id/files/pp36-2021bt.pdf
11. Hukumonline Klinik, "Gaji Salah Transfer, Haruskah Dikembalikan?" (quotes KUHPerdata Ps 1359-1360) [practice]: https://www.hukumonline.com/klinik/a/gaji-salah-transfer-haruskah-dikembalikan--lt4f43699f96187/
12. DJP BPA1 Excel-to-XML converter (local `research/payslip/bpa1.xlsx`) [official]: https://pajak.go.id/sites/default/files/2024-12/BPA1%20Excel%20to%20XML.xlsx
13. Coretaxpedia, "Bupot pegawai yang pindah tempat kerja" (17 Sep 2025) [official]: https://www.pajak.go.id/coretaxpedia/bupot-pegawai-yang-pindah-tempat-kerja
14. Mekari Talenta help, "How to Manage Cut Off & Tax Settings" (local `research/payslip/raw/`) [practice]: https://help-center.talenta.co/hc/en-us/articles/11346410764825-How-to-Manage-Cut-Off-Tax-Settings
15. PP 35/2021 (local `law/pp35_2021.txt`).
16. Kepmenakertrans KEP.102/MEN/VI/2004 (local `law/kep102_2004.pdf/.txt`): https://jdih.kemnaker.go.id/asset/data_puu/peraturan_file_186.pdf
17. PP 44/2015 (local `research/payslip/pdf/pp44.txt`).
18. PP 46/2015 (BPJS TK copy): https://www.bpjsketenagakerjaan.go.id/assets/uploads/peraturan/15122015_104556_PP%2046%20Tahun%202015.pdf
19. PP 45/2015 (local `law/pp45_2015.pdf`, from another session).
20. Permenaker 5/2021 (local `research/payslip/pdf/pmn5p.txt`).
21. BPJS Ketenagakerjaan FAQ, items 8 and 14 [official]: https://faq-int.bpjsketenagakerjaan.go.id/
22. Perpres 82/2018 (local `research/payslip/pdf/perpres82.txt`): https://peraturan.go.id/files/ps82-2018.pdf
23. Perdir BPJS Kesehatan 67/2021 (local `research/payslip/pdf/perdir67.txt`): https://peraturan.bpk.go.id/Download/347995/Perdir%20BPJS%20Nomor%2067%20Tahun%202021%20tentang%20Pedoman%20Pengelolan%20Iuran.pdf
24. DJP slides, "Membuat Bukti Pemotongan PPh Pasal 21 Masa Pajak Terakhir bagi Instansi Pemerintah" (Jan 2026) [official]: "BPA1/BPA2 - Bukti Pemotongan Tahunan: untuk masa pajak terakhir (Desember/Bulan Berhenti Bekerja)": https://www.pajak.go.id/sites/default/files/2026-01/Membuat%20Bukti%20Pemotongan%20PPh%20Pasal%2021%20Masa%20Pajak%20Terakhir%20bagi%20Instansi%20Pemerintah%20v20260105.pdf
