# Payroll law and tax edge cases (detail for doc 16)

Researched 23 Nov 2026. Summary and design: `16-payroll-and-payslip-design.md`. One correction found while checking: in example (c) the person is called "she"; a married woman would be taxed as TK/0 (PMK 168 Ps 9(2)), so read (c) as a man.


Tags: **[law]** = the regulation's own text. **[official]** = DJP / Kemnaker / BPJS guidance, an official template or an official tool. **[practice]** = common practice or practitioner opinion. "Not found" means I looked and found no rule.

Local texts read (OCR, read-only): `C:/Users/LEGION/Documents/mini-hris-notes/law/` (pmk168.txt, pp36_2021.txt, pp35_2021.txt, uu27.txt). Downloaded and read: PP 44/2015, Perpres 82/2018, Permenaker 5/2021, Permenaker 6/2020, Perdir BPJS Kesehatan 67/2021, the Coretax BPMP/BPA1/BP21 converters (all saved in `payslip_research/pdf/` and `payslip_research/`). Quotes are cleaned of OCR noise. [n] = source list at the end.

Already verified upstream and not repeated here: PTKP, TER A/B/C, the TER gross incl. employer JKK/JKM/Kes, December recalculation basics, BPJS rates and caps, DTP 2026, NIK as NPWP, UU 27/2026 validity.

---

## 1. Mid-year joiners and leavers (PMK 168/2023)

**The key rule: annualise only when the person's *tax-subject* status starts or ends mid-year.**
- [law] "Masa Pajak Terakhir adalah masa Desember, Masa Pajak tertentu di mana Pegawai Tetap berhenti bekerja, atau Masa Pajak tertentu di mana Pensiunan berhenti menerima uang terkait pensiun." (PMK 168 Ps 1 angka 18) [1]
- [law] Last-period tax = "selisih antara Pajak Penghasilan Pasal 21 yang terutang selama 1 (satu) Tahun Pajak atau bagian Tahun Pajak dengan Pajak Penghasilan Pasal 21 yang telah dipotong pada Masa Pajak selain Masa Pajak Terakhir" (Ps 15(1)b). [1]
- [law] Ps 15(3): "Dalam hal kewajiban pajak subjektif Pegawai Tetap ... baru dimulai setelah bulan Januari atau berakhir sebelum bulan Desember, penghitungan ... dilakukan berdasarkan penghasilan neto yang disetahunkan dan pajaknya dihitung secara proporsional terhadap jumlah bulan dalam bagian Tahun Pajak yang bersangkutan." [1]
- [law] Lampiran B I.2 angka 6a: for a permanent employee "yang kewajiban pajak subjektifnya sudah ada sejak awal tahun, tetapi mulai bekerja setelah bulan Januari atau berhenti bekerja sebelum bulan Desember", tax is based on "jumlah seluruh penghasilan ... baik yang bersifat teratur maupun tidak teratur, selama yang bersangkutan bekerja pada pemberi kerja". So: **actual income, no annualisation.** [1]
- Tax-subject status starts or ends mid-year when a foreigner arrives and settles, or someone leaves Indonesia for good (or dies). An Indonesian resident who changes jobs is **not** that case.
- [law] PTKP is set by the situation at the start of the calendar year (Ps 9(4)). The exception is an employee who newly arrives and settles in Indonesia: their status is taken at the start of the month they arrive (Ps 9(5)). [1]

**Joiner (resident; first job or moving from another employer)**
- [law] The calculation covers only the months worked at this employer. In the Lampiran example, Tuan B joins on 1 Sep 2024, so the December calculation covers Sep-Dec (4 months). [1]
- [law] It is not annualised. Biaya jabatan is capped at 500,000 x months worked ("maksimal 4 X Rp500.000"). PTKP is the **full** annual amount (54,000,000 for TK/0). Tuan B: tax due 280,000, TER already withheld 3,255,000, so he is refunded 2,975,000. [1]
- [law] Any refund goes back to the employee with the bukti potong "paling lambat akhir bulan berikutnya setelah Masa Pajak Terakhir" (Lampiran B I.2 angka 7). Overpaid tax that came from DTP is not refunded (angka 8; Ps 22(2)). [1]
- [law] For someone who came from another employer, the new employer **may** add the earlier income, but only if the employee shows the previous employer's last-period bukti potong: "PT AB dapat memperhitungkan penghasilan ... dari pemberi kerja sebelumnya ... dalam hal Tuan D menunjukkan Bukti Pemotongan Pajak Penghasilan Pasal 21 Masa Pajak Terakhir dari PT W" (Lampiran example I.2.2.2). [1]
  - Without that slip: count only this employer's months (biaya jabatan 4 x 500k, full PTKP). The employee settles the rest in their annual SPT.
  - With the slip: add the previous employer's **neto** to this employer's neto and deduct the full PTKP once. December tax = annual tax − tax withheld by the previous employer − this employer's Jan-Nov TER tax. (Tuan D: 19,320,000 − 6,180,000 − 6,075,000 = 7,065,000.)
- [official] Coretax BPA1 has the fields `WorkForSecondEmployer` and `PrevWhTaxSlip` for this merge. The template note: "Nomor bukti potong sebelumnya wajib valid jika ingin digunakan penggabungan bukti potong". [3]
- [law] Expat whose tax-subject status starts mid-year (Tuan C, from 1 Sep). Neto for Sep-Dec is 56,900,000. Annualised: x 12/4 = 170,700,000. Minus full PTKP 54,000,000 = PKP 116,700,000. Annual tax 11,505,000. Pro-rated: x 4/12 = 3,835,000. Minus TER 3,255,000, so 580,000 is due in December. [1]

**Leaver (resident)**
- [law] The exit month is the Masa Pajak Terakhir. No TER that month. Run the Pasal 17 recalculation on January to exit-month income: not annualised, biaya jabatan capped at 500k x months, full PTKP. [1]
- [law] Tuan D example:
  - He stops "pada tanggal 1 September 2024", so the last tax period is **August** (8 months).
  - Neto 135,200,000 − PTKP 54,000,000 = PKP 81,200,000. Tax due 6,180,000.
  - TER withheld Jan-Jul was 9,800,000, so he is refunded 3,620,000 "paling lambat akhir bulan berikutnya setelah Tuan D berhenti bekerja". [1]
- [law] Expat who leaves Indonesia for good (Tuan E): annualise neto x 12/8 and pro-rate the tax x 8/12. In that example 1,200,000 more is due, not a refund. [1]
- [official] The leaver gets one BPA1 for this employer's months. In Coretax, `TaxPeriodMonthStart`..`TaxPeriodMonthEnd` = first..last month, and `StatusOfWithholding` = `PartialYear`. Use `Annualized` with `NumberOfMonths` only for the Ps 15(3) case. `FullYear` requires months 1-12. [3]
- Not found: a rehire by the same employer in the same year. Treat each employment spell separately and flag it for a tax adviser.
- Calculator status: `pph21_december(..., months_worked=n)` already handles the resident joiner and leaver correctly (full PTKP, no annualisation). It does **not** handle (a) the expat annualise-and-pro-rate case or (b) the previous-employer merge.

## 2. Leave payout on exit (uang penggantian hak)

- [law] UU 27/2026 Ps 232(1): on PHK the employer must pay "uang pesangon dan/atau uang penghargaan masa kerja dan uang penggantian hak". Ps 232(4)a: uang penggantian hak includes "cuti tahunan yang belum diambil dan belum gugur". [2]
- [law] PP 68/2009 Ps 1 angka 4: "Uang Pesangon adalah penghasilan yang dibayarkan oleh pemberi kerja ... kepada pegawai, dengan nama dan dalam bentuk apapun, sehubungan dengan berakhirnya masa kerja atau terjadi pemutusan hubungan kerja, **termasuk uang penghargaan masa kerja dan uang penggantian hak**." [4]
- [law] PP 68/2009 Ps 4 sets final rates on gross: 0% up to 50,000,000; 5% above 50M up to 100M; 15% above 100M up to 500M; 25% above 500M. [4]
- [law] PMK 16/2010 Ps 2(2) (quoted on Ortax): the tiers apply to "jumlah kumulatif Uang Pesangon yang dibayarkan dalam jangka waktu paling lama 2 (dua) tahun kalender". Amounts paid in the third year or later are not final: code 21-100-25, Pasal 17 rates. [5][3]
- **Conclusion:** a payout of unused leave made **because the job ended** (for any reason, including resignation) is uang penggantian hak. That makes it part of Uang Pesangon, so it is taxed with **final PPh 21 under PP 68/2009**, not as regular income. [law, by combining the two definitions]
  - It stays out of the exit-month Pasal 17 recalculation.
  - It is not a tax credit (PMK 168 Ps 22(3): only non-final PPh 21 is a credit). [1]
  - Add it to the cumulative total with pesangon, UPMK and the other UPH items; the tiers apply to that total.
- [official] Report it on a **BP21** with code **21-401-01** "Uang Pesangon yang Dibayarkan Sekaligus" (JNSTARIF = PESANGON in the BP21 converter). [3]
- [practice] Issue the BP21 even when the tax is 0% (e.g. only 5 leave days on a resignation). No source found that exempts a 0% amount from reporting.
- [practice] Cashing out leave **during** employment (e.g. an annual buy-back) is not uang penggantian hak. It is ordinary irregular income: TER, then December.
- **Final pay month holding both the regular wage and the leave payout:**
  1. The exit month's regular wage (and any THR or bonus paid that month) goes into the Masa Pajak Terakhir recalculation and the BPA1.
  2. The leave payout, plus any pesangon, UPMK or other UPH, gets its own final PPh 21 calculation and BP21.
  3. The leave payout is not part of the BPJS wage base (that base is basic + fixed allowances for the month). [practice]
  4. Show the two taxes on separate payslip lines.
- Day rate for the payout: no rule in UU 27/2026, PP 35/2021 or PP 36/2021 (not found). See section 6.

## 3. THR and bonus

- [law] THR and bonuses are irregular income of a permanent employee (PMK 168 Ps 5(3)b: "bonus, tunjangan hari raya, jasa produksi, tantiem, gratifikasi, premi, dan penghasilan lain yang sifatnya tidak teratur"). [1]
- [official] In a TER month (Jan-Nov) they are added to that month's gross, and one TER rate applies to the total. DJP: "pemberi kerja hanya perlu menjumlahkan gaji dan THR, kemudian mengalikannya dengan tarif TER"; "Pada bulan Desember, pemberi kerja akan menghitung ulang". [6]
- **THR or bonus paid in December:** [law] December is the Masa Pajak Terakhir, so no TER applies. The amount just goes into the annual gross for the Pasal 17 recalculation (Lampiran B I.2 angka 6a: "baik yang bersifat teratur maupun tidak teratur"). The same goes for THR or a bonus paid in a leaver's exit month. [1]
- **Bonus paid after the employee has left:** [law] the payee is now a Mantan Pegawai (PMK 168 Ps 5(1)h: "jasa produksi, tantiem, gratifikasi, bonus, imbalan lain yang bersifat tidak teratur"). Tax = Pasal 17 rate x gross (Ps 12(8), 16(6)). Report it on a BP21, not in the BPA1. [1]
- [law] THR deadline: "paling lama 7 (tujuh) hari sebelum hari raya keagamaan" (PP 36 Ps 9(2)). Paying late costs a fine of 5% of the THR due (Ps 62(1)), and the THR itself is still owed (Ps 62(2)). [7]

## 4. Gross vs gross-up vs net (employer pays the tax)

- [law] PP 36/2021 Ps 68(2): income tax "dapat dibebankan kepada Pengusaha atau Pekerja/Buruh yang diatur dalam Perjanjian Kerja, Peraturan Perusahaan, atau Perjanjian Kerja Bersama." So the payroll setting must be per contract or policy. [7]
- [official, author's view] A pajak.go.id article (which carries a DJP disclaimer: the author's personal view) says that since PMK 66/2023 (natura), tax "ditanggung" (borne) by the employer is itself a taxable kenikmatan, so in practice it equals the gross-up method. Two methods remain: (1) the employee bears the tax; (2) the employer pays a deductible "tunjangan PPh" (gross-up). [8]
- [official] TER-month gross-up: tunjangan = gross_before x TER / (100 − TER), then re-check the bracket. DJP's worked example: 10,000,000 K/0. At 2% the result jumps into the next bracket, so use 2.25%: tunjangan 230,179, PPh 230,179, take-home 10,000,000. The DJP calculator (kalkulator.pajak.go.id) has a gross-up option. The reference calculator's `gross_up_allowance(10_000_000, "K/0")` returns **230,179** (matches). [8]
- **December / exit month with gross-up:** PMK 168 has no formula (not found).
  - [practice] Solve the fixed point on the annual calculation: T = annual_tax(annual gross incl. Jan-Nov allowances + T) − TER tax already withheld. December's tunjangan PPh is T.
  - [official] Coretax BPA1 has `GrossUpOpt`. When it is "Yes", "nilai tunjangan pph akan diabaikan dan sistem akan menghitung nilai gross up-nya". So Coretax does its own December gross-up, and the payroll result should match it. [3]
- [practice] Gross-up is common for expatriates and senior hires. Most local staff are paid gross (tax deducted). No statistics found.
- In a lebih-bayar December under gross-up, the refund cuts the allowance (the allowance is negative). The treatment is not found; flag it for a human.

## 5. BPJS edge cases

- **Wage base, per program:**
  - [law] JKK and JKM: "Upah yang dijadikan dasar pembayaran Iuran bagi Peserta penerima Upah adalah Upah sebulan", which "terdiri atas Upah pokok dan tunjangan tetap" (PP 44/2015 Ps 19(1)-(2)). For daily-paid workers: daily wage x 25 (Ps 19(3)). Piece-rate workers: the average of the last 3 months (Ps 19(4)). [9]
  - [official] BPJS Ketenagakerjaan FAQ: the same base (upah pokok + tunjangan tetap) applies to its programmes. Reporting a lower wage counts as "PDS upah" and is sanctioned under PP 86/2013. [10]
  - JHT and JP have the same base, with the JP cap on top. The PP 46/2015 and PP 45/2015 wording was not re-read in this pass.
  - [law] Kesehatan: "Gaji atau Upah pokok dan tunjangan tetap", and "Tunjangan tetap ... merupakan tunjangan yang dibayarkan kepada Pekerja tanpa memperhitungkan kehadiran Pekerja" (Perpres 82/2018 Ps 33(3)-(4)). The floor is the UMK, or the UMP if there is no UMK (Ps 32(2)-(3)). The floor does not apply to an employer that has a minimum-wage deferral (Ps 32(4)). [11]
  - So an attendance-based allowance (meal or transport paid per day present) is **not** in any BPJS base.
- **Mid-month joiners and leavers:**
  - [law] Every base is "Upah sebulan" (the monthly wage), and no proration rule was found in PP 44/2015, Permenaker 5/2021, Perpres 82/2018 or Perdir 67/2021.
  - [practice] Payroll vendors and BPJS invoices charge the **full month** on the reported monthly wage, in the month of joining and the month of leaving. Do not prorate BPJS.
  - [law] Kesehatan contributions are due by the 10th of each month (Perpres 82 Ps 39(1)).
  - [official] Permenaker 5/2021: new workers must be registered within 30 days of starting work. That comes from the 2015 BN snippet; the detailed article was not re-read.
- **Unpaid leave and long sick leave:**
  - Long sick leave: [law] UU 27 Ps 149(3) cuts the pay to 75%, 50% and then 25% of Upah. No rule was found on whether the BPJS base follows the reduced pay or stays at the contractual monthly wage.
  - [practice] Most employers keep reporting the normal monthly wage, so cover and benefits stay intact. If they report the reduced wage, the BPJS Kesehatan floor (UMK) still applies.
  - Unpaid leave: not found in the regulations. A Hukumonline Q&A discusses employers "deactivating" BPJS during unpaid leave; that is opinion, and the answer's BPJS conclusion was not readable. [12]
  - [practice] Membership continues during unpaid leave. Agree in writing who pays the employee's share when there is no wage to deduct it from.
- **Interns (pemagangan):**
  - [law] UU 27/2026 Ps 36(4): pemagangan "bukan merupakan Hubungan Kerja" (not employment). Ps 37(6)c-d and 37(9)d-e: the intern is entitled to "uang saku" and must be enrolled in "jaminan kecelakaan kerja dan jaminan kematian" (**JKK + JKM only**). Ps 38: at most 6 months; at most 8 hours a day and 40 a week. Without a written internship agreement the intern becomes an employee (Ps 37(10)). [2]
  - [law] Permenaker 6/2020 Ps 13(2): uang saku covers "biaya transportasi, uang makan, dan insentif". [13]
  - [law] Contribution base: Permenaker 5/2021 Ps 45(1)-(3). JKK and JKM for "peserta magang, siswa kerja praktek ..." are paid at the company's own rates, but "Upah yang dijadikan dasar ... didasarkan pada Upah terendah dari Pekerja yang melakukan pekerjaan yang sama di perusahaan tersebut". So the base is **not** the uang saku. Payment is due by the 15th of the contribution month (Ps 45(4)). The secondary source says Ps 45 was amended by Permenaker 1/2025; that text was not read, so re-check. [14]
  - [law/official] Intern tax: PMK 168 Ps 3(3)d lists "peserta pendidikan, pelatihan, dan magang" as Peserta Kegiatan. Tax = Pasal 17 rate x the full gross of each payment (Ps 12(6), 16(4)). The BP21 code is **21-100-16**. [1][3]
  - Uang saku for the government's Magang Nasional, paid by the state, is not taxed (pajak.go.id article). [15]
- **Extra 1% BPJS Kesehatan for other family members:**
  - [law] Perpres 82/2018 Ps 36: "Iuran bagi anggota keluarga yang lain dari Peserta PPU **dibayar oleh Peserta**". The rate is "1% ... dari Gaji atau Upah Peserta PPU per orang per bulan". It starts with "surat kuasa dari Pekerja kepada Pemberi Kerja untuk melakukan pemotongan tambahan Iuran". [11]
  - [law] It is optional and covers the 4th child onwards, father, mother and parents-in-law (Ps 5(3)-(4)). [11]
  - The employee pays it through payroll. Use the same capped and floored base. [16]
- **Rounding:**
  - [official] BPJS Kesehatan, Perdir 67/2021, private-sector PPU: "(a) Iuran dihitung langsung 5%. (b) Tarif ... (5%) dikali Dasar Perhitungan Iuran. (c) Hasil perhitungan iuran dinyatakan dalam bilangan bulat ... desimal kurang dari 0,5 ... tetap ... 0,5 atau lebih ... ditambah 1 (satu) rupiah penuh". [16]
    - So the invoice amount per employee is **round-half-up(5% x base)**, a single line, not the floored 4% + 1% added together.
    - Check: at the Jakarta 2026 UMP floor of 5,729,876, BPJS's own letter shows a minimum of 286,494. The reference calculator gives 229,195 + 57,298 = 286,493 (**1 rupiah short**). [16][17]
    - How the 5% is split into 4% employer and 1% employee: not specified for private employers. [practice] Compute the employee 1% with half-up and let the employer pay the remainder.
  - BPJS Ketenagakerjaan (SIPP) rounding rule: **not found**. [practice] Reconcile against the SIPP invoice.

## 6. Pro-rating and unpaid absence

- [law] UU 27/2026 Ps 135(1): the right to wages "timbul pada saat terjadi Hubungan Kerja ... dan berakhir pada saat putusnya Hubungan Kerja". So a mid-month joiner or leaver is owed wages only for their part of the month. Ps 149(1): "Upah tidak dibayar apabila Pekerja/Buruh tidak melakukan pekerjaan", except the paid cases in 149(2). [2]
- [law] PP 36/2021 Ps 17: "Dalam hal Upah ditetapkan secara harian, perhitungan Upah sehari ... a. ... 6 (enam) hari dalam seminggu, Upah sebulan dibagi 25 ...; b. ... 5 (lima) hari dalam seminggu, Upah sebulan dibagi 21". [7]
  - Strictly, this covers wages *set* per day.
  - PP 35/2021 Ps 33 uses the reverse rule (daily x 25 or x 21 = monthly) for overtime and severance. PP 44/2015 Ps 19(3) uses daily x 25 for BPJS.
- [law] Part-time hourly wage = Upah sebulan / 126 (PP 36 Ps 16(4)). Overtime hourly rate = monthly / 173 (UU 27 Ps 125(5)).
- Not found: any rule fixing the divisor for prorating a **monthly** wage or for an unpaid-absence deduction. UU 27/2026 is silent; the new PPs are due by Oct 2027.
- [practice] Common methods, all used by Indonesian payroll vendors:
  1. Working days actually worked / working days in that month (vendor default);
  2. Calendar days / calendar days in the month (30 or 31);
  3. Fixed 21 (5-day week) or 25 (6-day week), following PP 36 Ps 17;
  4. Fixed 30 or 22.
  - Make the method a company setting. Default to (1) for joiners and leavers, and to PP 36 Ps 17 (21 or 25) for the unpaid-absence day rate and the leave payout.
  - The method should be written in the PK/PP/PKB.
- [law] What counts as "Upah" for the day rate: PP 36 Ps 66 (pesangon base = upah pokok + tunjangan tetap) is the closest rule. [7]
- Minimum-wage check on a partial month: not found. [practice] Compare the full-month equivalent with the UMP/UMK, not the prorated amount.

## 7. Wage deductions

- [law] PP 36/2021 Ps 58(1) lists what can be offset against wages: "a. denda; b. ganti rugi; c. pemotongan Upah; d. uang muka Upah; e. sewa rumah dan/atau sewa barang milik Perusahaan ...; f. utang atau cicilan utang Pekerja/Buruh; dan/atau g. kelebihan pembayaran Upah", "sesuai dengan Perjanjian Kerja, Peraturan Perusahaan, atau Perjanjian Kerja Bersama" (58(2)). [7]
- [law] Ps 63(1) allows deductions for: fines, compensation for damage (ganti rugi), wage advances, rent of company housing or goods, debt or instalments, and overpaid wages.
  - Ps 63(2): fines, damages and advances follow the PK/PP/PKB.
  - Ps 63(3): rent and debt "harus dilakukan berdasarkan kesepakatan tertulis atau perjanjian tertulis".
  - Ps 63(4): overpaid wages can be recovered "tanpa persetujuan Pekerja/Buruh". [7]
- [law] Ps 64: a deduction for a **third party** needs a revocable surat kuasa from the worker, except for payments owed to the state (tax) and BPJS contributions. [7]
- [law] Ps 65: "Jumlah keseluruhan pemotongan Upah sebagaimana dimaksud dalam Pasal 63 paling banyak 50% (lima puluh persen) dari setiap pembayaran Upah yang diterima". The cap covers the Ps 63 items. Whether tax and BPJS count towards the 50% is not stated (not found). [practice] Apply the cap to the Ps 63 items only and warn when it would be exceeded. [7]
- [law] Fines on workers must be expressly provided for in the PK/PP/PKB (Ps 59(1)). The fine money may be used "hanya untuk kepentingan Pekerja/Buruh" (Ps 60(1)). [7]
- [law] Ps 51: a court seizure of wage money may not exceed 20% of the wage due. Ps 50: if the worker is bankrupt, wages stay outside the bankruptcy estate unless a judge rules otherwise, and never more than 25%. [7]
- **UU 27/2026:**
  - [law] Ps 134(4)g and (5): "hal-hal yang dapat diperhitungkan dengan Upah" is left to a future PP. So PP 36 Ps 58-65 still apply (UU 27 Ps 310).
  - [law] **New**, Ps 135(7)-(8): a worker who breaks a rule "dapat dikenai denda", and a worker already fined "tidak dapat dikenai sanksi lain atas pelanggaran yang sama" (no second sanction for the same breach). Ps 135(9): the Government will regulate fines.
  - Software impact: a fine and, say, a warning-letter pay cut for the same incident should be blocked or flagged. [2]

## 8. Payslip content and payment rules

- [law] PP 36 Ps 53(2): "Pengusaha wajib memberikan bukti pembayaran Upah yang memuat rincian Upah yang diterima oleh Pekerja/Buruh pada saat Upah dibayarkan." No list of required fields was found. [practice] Show every earning, every deduction (with its legal basis), employee BPJS by programme, PPh 21 with its TER rate or "Masa Pajak Terakhir", the period, the pay date and the net amount. [7]
- [law] Ps 52: a worker may ask for information about their own wage, and it must be kept confidential.
- [law] Ps 54(1): pay "dengan mata uang rupiah Negara Kesatuan Republik Indonesia". Ps 54(2): pay in full each period on the pay date. [7]
- [law] Ps 55(1): pay on the agreed date. Ps 55(2): when that date is a holiday, the PK/PP/PKB decides what happens. Ps 55(4): the pay period may not be longer than 1 month. Ps 57(2): wages paid through a bank must be cashable on the agreed pay date. [7]
- [law] Late-payment fine (Ps 61(1)):
  - from day 4 to day 8 after the due date: 5% of the wage due for each day late;
  - after day 8: plus 1% a day, capped at 50% of the wage in one month;
  - after one month: plus interest at the highest state-bank rate.
  - The wage itself is still owed (Ps 61(2)). [7]
- **UU 27/2026 changes:**
  - [law] Ps 135(6) confirms that an employer whose fault delays wages is fined a percentage of the wage, and Ps 135(9) leaves the details to a PP. So the PP 36 Ps 61 schedule still applies.
  - [law] Ps 150: when the wage is basic + fixed allowances, basic must be at least 75%. Flag structures below 75%.
  - [law] Ps 151(3): in bankruptcy, workers' other rights now rank above "semua kreditur, termasuk kreditur preferen".
  - [law] Ps 152: wage claims have no time limit, so keep payslips and payroll records **indefinitely**.
  - [law] Ps 144(3): micro and small businesses may agree wages below the minimum, but at least 50% of the applicable minimum wage.
  - [law] Ps 146-147: a structure and scale of wages is mandatory, with administrative sanctions. [2]
  - No UU 27 article changes the payslip (Ps 53), currency (Ps 54) or pay-period (Ps 55) rules: searched, none found.

## 9. Coretax e-Bupot 21 exports

- [official] Templates page: https://www.pajak.go.id/id/reformdjp/coretax/template-xml-dan-converter-excel-ke-xml [3]
  - BPMP converter v3 (17 Apr 2025): https://pajak.go.id/sites/default/files/2025-04/BPMP%20Excel%20to%20XML%20v.3.xlsx (XML sample: https://pajak.go.id/sites/default/files/2024-12/bpmp.zip)
  - BPA1 converter: https://pajak.go.id/sites/default/files/2024-12/BPA1%20Excel%20to%20XML.xlsx (XML sample: https://pajak.go.id/sites/default/files/2024-12/bpa1.zip)
  - BP21 converter v4 (severance, interns, ex-employees, non-permanent staff): https://pajak.go.id/sites/default/files/2025-04/BP21%20Excel%20to%20XML%20v.4.xlsx
  - Local copies: `payslip_research/bpmp.xlsx`, `bpa1.xlsx`, `bp21.xlsx`, `tpl/bpmp.xml`, `tpl/bpa1.xml`.
- **BPMP** = the monthly slip for permanent employees, used for Jan-Nov (not for the last tax period). XML root `MmPayrollBulk` > `TIN` + `ListOfMmPayroll` > `MmPayroll`. Fields:

| Excel | XML | Notes |
|---|---|---|
| NPWP Pemotong | `TIN` | 16 digits; must equal the logged-in NPWP |
| Masa Pajak / Tahun Pajak | `TaxPeriodMonth` / `TaxPeriodYear` | 1-12 / yyyy |
| Status Pegawai | `CounterpartOpt` | Resident / Foreign |
| NPWP/NIK/TIN | `CounterpartTin` | employee NIK (must be valid) |
| Nomor Passport | `CounterpartPassport` | foreigners; xsi:nil otherwise |
| Status | `StatusTaxExemption` | TK/0..K/3 (the REF sheet also lists HB/0..HB/3) |
| Posisi | `Position` | job title |
| Sertifikat/Fasilitas | `TaxCertificate` | N/A, DTP, ETC |
| Kode Objek Pajak | `TaxObjectCode` | 21-100-01 (21-100-32 for permanent staff with a regional facility) |
| Penghasilan Kotor | `Gross` | TER gross incl. employer JKK/JKM/Kes |
| Tarif | `Rate` | TER %, decimal point (e.g. 1.75) |
| ID TKU | `IDPlaceOfBusinessActivity` | 22 digits: NPWP16 + "000000" for the head office (sample) |
| Tgl Pemotongan | `WithholdingDate` | YYYY-MM-DD, not before the tax period |

- **BPA1** = the annual / last-period slip. Root `A1Bulk` > `TIN` + `ListOfA1` > `A1`. Fields:
  - `WorkForSecondEmployer` (Yes/No), `TaxPeriodMonthStart`, `TaxPeriodMonthEnd`, `TaxPeriodYear`
  - `CounterpartOpt`, `CounterpartPassport`, `CounterpartTin`, `TaxExemptOpt`, `CounterpartPosition`, `TaxObjectCode`
  - `StatusOfWithholding` (FullYear / PartialYear / Annualized), `NumberOfMonths` (only when Annualized, else 0)
  - Income split: `SalaryPensionJhtTht` (gaji), `GrossUpOpt`, `IncomeTaxBenefit` (tunjangan PPh), `OtherBenefit` (other allowances / overtime), `Honorarium`, `InsurancePaidByEmployer` (employer JKK + JKM + BPJS Kes + private premiums), `Natura`, `TantiemBonusThr`
  - Deductions: `PensionContributionJhtThtFee` (employee JHT 2% + JP 1%), `Zakat`
  - `PrevWhTaxSlip` (previous employer's A1 number, for the merge), `TaxCertificate`, `Article21IncomeTax` (the template says "DIISI 0": Coretax fills in the tax already withheld from the BPMPs), `IDPlaceOfBusinessActivity`, `WithholdingDate`.
  - **So the payroll database must store year-to-date income per BPA1 bucket**, not one gross total. [3]
- [official] Codes in the converters' REF sheets:
  - 21-100-01 Pegawai Tetap; 21-100-02 pensioner (paid periodically); 21-100-32 permanent employee with a regional facility;
  - 21-401-01 Uang Pesangon sekaligus (final); 21-401-02 pension/THT/JHT lump sum; 21-100-25 severance-type payments in the 3rd year or later;
  - 21-100-16 Peserta Pendidikan, Pelatihan, dan Magang (Pasal 17 rate, 100% of gross); 21-100-35 non-permanent staff paid monthly (TER); 21-100-24 daily/weekly workers up to 2.5M a day; 21-100-30 daily workers above 2.5M a day.
  - The Mantan Pegawai code is in the BP21 REF sheet; it was not extracted here. [3]
- [official] The last tax period (December or the exit month) is reported through the BPA1, not a BPMP. That is implied by `Article21IncomeTax` = 0 / "telah dipotong pada BPMP"; the DJP 2026 manual for government agencies says the same for that segment. [3][18]
- [law] Deadline: give the employee the last-period bukti potong (and any refund) by the end of the month after the last tax period (PMK 168 Lampiran B I.2 angka 7). [1]

## 10. Worked check values (reference calculator `payroll_id.py`, rules checked 2026-11-14; run 23 Nov 2026)

Assumptions: private employer, JKK 0.24% (sangat rendah), Jakarta UMP 2026 = 5,729,876 as the Kesehatan floor (it doesn't bind here), all pay fixed, no THR unless stated, no zakat, JP cap 10,547,400 for Jan-Feb and 11,086,300 from March 2026. Every item is floored, as the calculator does.

**(a) TK/0, basic 8,000,000 + fixed allowance 1,000,000, November 2026 (TER month)**
- BPJS base 9,000,000.
  - Employer: JHT 333,000; JKK 21,600; JKM 27,000; JP 180,000; Kes 360,000 (total 921,600).
  - Employee: JHT 180,000; JP 90,000; Kes 90,000 (total 360,000).
- PPh 21 gross = 9,000,000 + JKK 21,600 + JKM 27,000 + Kes 360,000 = **9,408,600**. TER A for 8,550,001-9,650,000 = 1.75%, so PPh 21 = **164,650**.
- Take-home = 9,000,000 − 360,000 − 164,650 = **8,475,350**. Employer cost 9,921,600.

**(b) Same person, joined 1 Jul 2026: December 2026 (Masa Pajak Terakhir)**
- July-November: 5 x 164,650 = 823,250 TER withheld.
- Annual gross (6 months x 9,408,600) = 56,451,600.
- Biaya jabatan = min(5% = 2,822,580; 6 x 500,000 = 3,000,000) = 2,822,580.
- Employee JHT + JP = 6 x 270,000 = 1,620,000.
- Neto = 52,009,020. Full PTKP 54,000,000, so PKP 0 and annual tax **0**.
- December PPh 21 = **−823,250** (lebih bayar). Refund it to the employee by the end of January 2027 with the BPA1 (PartialYear, months 7-12).
- December take-home = 9,000,000 − 360,000 + 823,250 = **9,463,250**.

**(c) K/1, 15,000,000 (all fixed), leaves 30 Sep 2026: exit-month calculation + 5 unused leave days**
- January-August, every month: PPh 21 gross = 15,000,000 + JKK 36,000 + JKM 45,000 + Kes 480,000 (base capped at 12M) = 15,561,000. TER B for 14,950,001-16,400,000 = 6%, so 933,660 a month. Total withheld = 8 x 933,660 = **7,469,280**.
- Employee JP: 105,474 in Jan-Feb (cap 10,547,400), 110,863 from March (cap 11,086,300). Employee JHT 300,000 a month.
- September = Masa Pajak Terakhir (she works the whole month):
  - Gross Jan-Sep = 9 x 15,561,000 = 140,049,000.
  - Biaya jabatan = min(7,002,450; 9 x 500,000) = 4,500,000.
  - Employee JHT + JP Jan-Sep = 3,686,989.
  - Neto 131,862,011 − PTKP K/1 63,000,000 = PKP **68,862,000** (rounded down).
  - Tax = 5% x 60,000,000 + 15% x 8,862,000 = 3,000,000 + 1,329,300 = **4,329,300**.
  - September PPh 21 = 4,329,300 − 7,469,280 = **−3,139,980** (refund, due by the end of October 2026; BPA1 PartialYear, months 1-9).
  - September take-home excluding the leave payout = 15,000,000 − 530,863 (JHT 300,000 + JP 110,863 + Kes 120,000) + 3,139,980 = **17,609,117**.
- Variant: THR of 15,000,000 paid in March. March gross 30,561,000 falls in TER B 12%, so March tax is 3,667,320 and Jan-Aug withheld is 10,202,940. The Sep recalculation: PKP 83,862,000, tax 6,579,300, September PPh 21 = **−3,623,640**.
- Leave payout, 5 days. **Assumption: day rate = monthly basic + fixed allowances / 21** (5-day week, PP 36 Ps 17 applied by analogy).
  - 15,000,000 x 5 / 21 = **3,571,428** (floored; half-up would be 3,571,429).
  - Final PPh 21 under PP 68/2009: 0% tier (≤ 50,000,000), so **0**. Report on a BP21, code 21-401-01.
  - The payout is outside the 4,329,300 Pasal 17 calculation and outside BPJS.
  - Other divisors: /22 = 3,409,090; /25 = 3,000,000; /30 = 2,500,000.
  - Total September cash = 17,609,117 + 3,571,428 = **21,180,545**.
- Cross-checks: the DJP gross-up example (10M K/0) gives **230,179** from both the DJP article and the calculator. The BPJS Kes minimum at the Jakarta floor is **286,494** (BPJS letter, half-up 5%), while the calculator gives 286,493.

---

## Rules for the software (one line each)

1. Treat December **and the exit month** as the Masa Pajak Terakhir: no TER, run the Pasal 17 recalculation. [law]
2. Resident joiners and leavers: actual months only, no annualisation, full PTKP, biaya jabatan max 500k x months. [law]
3. Annualise (x 12/n, then tax x n/12) only when tax residency starts or ends mid-year (expat arrival or departure, death). Store a "tax-subject start/end month" separate from the hire and exit dates. [law]
4. PTKP status is locked at 1 January; for a newly arrived expat, at the start of the arrival month. [law]
5. Previous-employer income: merge it only when the employee provides the previous A1 (store its number for `PrevWhTaxSlip`). Merge on neto, deduct PTKP once, and subtract both employers' withheld tax. [law/official]
6. Refund overpaid tax in the last period with the bukti potong, by the end of the following month; never refund the DTP part. [law]
7. A leave payout on termination = uang penggantian hak = Uang Pesangon: final PPh 21 under PP 68/2009 (0/5/15/25% on the cumulative total over 2 calendar years), BP21 code 21-401-01, kept out of the Pasal 17 recalculation. [law]
8. Payments in the 3rd calendar year or later after the exit: code 21-100-25, Pasal 17 rates, not final. [official]
9. A leave cash-out during employment is regular irregular income (TER, then the recalculation). [practice]
10. THR or bonus in Jan-Nov: add to that month's gross before looking up the TER rate. In December or the exit month: add to the annual gross only. [law/official]
11. A bonus paid after the exit date goes to a Mantan Pegawai: Pasal 17 x gross, on a BP21. [law]
12. Who bears the tax (employee or gross-up) is a per-contract setting (PP 36 Ps 68(2)); treat "employer-borne" as gross-up. [law/official-opinion]
13. TER gross-up: iterate T = TER(gross + T) x (gross + T) until stable. December gross-up: solve the fixed point on the annual tax; reconcile with Coretax `GrossUpOpt`. [official/practice]
14. The BPJS base (all programmes) = basic + fixed allowances paid regardless of attendance. Never include overtime, THR, bonuses or attendance-based allowances. [law]
15. Do not prorate BPJS for mid-month joiners or leavers: charge the full month on the monthly wage. [practice; no proration rule found]
16. BPJS Kesehatan per employee = round-half-up(5% x base), with base = min(max(wage, UMK or UMP), 12M). Split it as employee 1% (half-up) and the employer the remainder. [official]
17. Extra BPJS Kes 1% per additional family member (4th+ child, parents, parents-in-law): optional, paid by the employee, needs a surat kuasa. [law]
18. Interns: JKK + JKM only, on the lowest wage of a worker doing the same job (not the uang saku), due by the 15th; tax as Peserta Kegiatan (Pasal 17, code 21-100-16); internship max 6 months. [law]
19. Sick-leave ladder 100/75/50/25% in 4-month blocks applies to Upah. Whether the BPJS base follows it is not regulated: make it configurable, default to the contractual wage. [law/practice]
20. Proration method is a company setting (working days, calendar days, 21/25, 30). Default: working days for joiners and leavers, PP 36 Ps 17 (21 or 25) for the absence day rate and the leave payout. [practice]
21. Check minimum wage on the full-month equivalent, not on a prorated partial month. [practice]
22. Allowed deductions: fines, damages, advances, rent, debts and overpaid wages only (PP 36 Ps 63). Rent and debts need a written agreement on file. [law]
23. The total of the Ps 63 deductions must be ≤ 50% of each wage payment: block or warn. [law]
24. Third-party deductions (e.g. a cooperative or bank loan) need a revocable surat kuasa; tax and BPJS do not. [law]
25. Never fine and otherwise sanction a worker for the same breach (UU 27 Ps 135(8)). [law]
26. Recover overpaid wages without consent, but within the 50% cap. [law]
27. Give a payslip at every payment, itemising earnings and deductions. [law]
28. Pay in rupiah, in full, at least monthly, cashable on the pay date. [law]
29. Late wages: compute the PP 36 Ps 61 fine (5% a day for days 4-8, then +1% a day up to 50% a month, then interest). Late THR: 5%. [law]
30. Flag a basic wage below 75% of basic + fixed allowances. [law]
31. Keep payroll records with no deletion: wage claims have no time limit. [law]
32. Coretax export: a BPMP per employee per month for Jan-Nov (TER gross, rate, NIK, PTKP, ID TKU, code 21-100-01). [official]
33. In the last period, a BPA1 with the income split into the 8 buckets, JHT + JP, zakat, and PartialYear / FullYear / Annualized. [official]
34. Final tax and non-employee tax go on BP21 lines. [official]
35. Keep effective-dated tables for: TER, the JP cap (March), the BPJS Kes cap and floor, PP 68 tiers, DTP, and the proration rules; the new UU 27 PPs are due by Oct 2027. [practice]

## Sources
1. PMK 168/2023 (incl. Lampiran B examples Tuan B, C, D, E), local OCR `mini-hris-notes/law/pmk168.txt`; official: https://jdih.kemenkeu.go.id (PMK 168/PMK.03/2023)
2. UU 27/2026 Pelindungan Ketenagakerjaan, local `uu27.txt`; https://peraturan.bpk.go.id/Download/425330/UU%20Nomor%2027%20Tahun%202026.pdf
3. DJP Coretax "Template XML dan Converter Excel ke XML": https://www.pajak.go.id/id/reformdjp/coretax/template-xml-dan-converter-excel-ke-xml (BPMP v3, BPA1, BP21 v4 converters and XML samples, downloaded 23 Nov 2026)
4. PP 68/2009 (tarif PPh 21 atas uang pesangon ...): https://jdih.kemnaker.go.id/asset/data_puu/PP_No_68_2009.pdf ; elucidation https://peraturan.go.id/files/pp68-2009pjl.pdf
5. PMK 16/PMK.03/2010 Ps 2 (cumulative over 2 years), quoted on Ortax: https://ortax.org/forums/discussion/pph-pesangon-karyawan-yang-masih-bekerja ; DDTC: https://news.ddtc.co.id/literasi/kelas-pajak/1814459/pph-pasal-21-final-atas-pesangon-yang-dibayarkan-sekaligus ; https://news.ddtc.co.id/berita/nasional/1795077/pesangon-phk-dibayarkan-bertahap-pajaknya-bisa-bersifat-tidak-final
6. DJP, "Meluruskan Narasi Kenaikan Pajak atas THR": https://www.pajak.go.id/id/artikel/meluruskan-narasi-kenaikan-pajak-atas-thr ; DDTC: https://news.ddtc.co.id/terima-thr-hitung-pajak-pakai-ter-tidak-dipisah-dengan-gaji-bulanan-1801557
7. PP 36/2021 Pengupahan (Ps 9, 16, 17, 50-68), local `pp36_2021.txt`; https://peraturan.go.id/files3/pp-no-36-tahun-2021_asli.pdf
8. DJP article (author's opinion), "Penghitungan TER: Mau Terima Gaji Utuh? Di-Gross Up Saja": https://pajak.go.id/id/artikel/penghitungan-ter-mau-terima-gaji-utuh-di-gross-saja
9. PP 44/2015 JKK & JKM, Ps 19: https://peraturan.bpk.go.id/Download/28927/PP%20Nomor%2044%20Tahun%202015.pdf
10. BPJS Ketenagakerjaan FAQ (PDS upah): https://faq-int.bpjsketenagakerjaan.go.id/
11. Perpres 82/2018 Jaminan Kesehatan, Ps 5, 32, 33, 36, 39: https://learning.hukumonline.com/wp-content/uploads/2020/10/PERPRES_NO_82_2018.pdf (as amended; the cap is now 12M per Perpres 64/2020 and 59/2024, verified upstream)
12. Hukumonline Klinik, "Pemotongan THR dan Penonaktifan BPJS bagi Karyawan yang Unpaid Leave" (2020): https://www.hukumonline.com/klinik/a/pemotongan-thr-dan-penonaktifan-bpjs-bagi-karyawan-yang-iunpaid-leave-i-lt5f0d312a718b5/
13. Permenaker 6/2020 Pemagangan di Dalam Negeri, Ps 13: https://llg-bwi.org/file_publish/Permenaker%20Nomor%206%20Tahun%202020.pdf
14. Permenaker 5/2021 (JKK, JKM, JHT), Ps 45-46: https://www.llg-bwi.org/file_publish/Permenaker%20Nomor%205%20Tahun%202021.pdf (may be amended by Permenaker 1/2025, per https://regulasikerja.com/teks/permenaker-5-2021/; not re-read)
15. DJP article, "Program Magang Nasional 2026, Uang Sakunya Bebas Pajak" (18 Sep 2026): https://pajak.go.id/id/artikel/program-magang-nasional-2026-uang-sakunya-bebas-pajak ; Kring Pajak on interns as Peserta Kegiatan: https://x.com/kring_pajak/status/2097956872125092252
16. Perdir BPJS Kesehatan 67/2021, Pedoman Pengelolaan Iuran (5% formula, half-up rounding, extra family members): https://peraturan.bpk.go.id/Download/347995/Perdir%20BPJS%20Nomor%2067%20Tahun%202021%20tentang%20Pedoman%20Pengelolan%20Iuran.pdf
17. BPJS Kesehatan letter 2323/IV-01/1225 (29 Dec 2025), Jakarta 2026 minimum contribution 286,494 (secondary copy): https://www.scribd.com/document/982145926/2323-Pemberitahuan-Perhitungan-Batas-Paling-Bawah-Iuran-PPU-BU-Th
18. DJP manual "Membuat Bukti Pemotongan PPh Pasal 21 Masa Pajak Terakhir bagi Instansi Pemerintah" (Jan 2026): https://pajak.go.id/sites/default/files/2026-01/Membuat%20Bukti%20Pemotongan%20PPh%20Pasal%2021%20Masa%20Pajak%20Terakhir%20bagi%20Instansi%20Pemerintah%20v20260105.pdf
19. PP 35/2021 Ps 33 and Ps 40, local `pp35_2021.txt`
20. Reference calculator: `C:/Users/LEGION/AppData/Local/hermes/skills/productivity/indonesian-payroll/scripts/payroll_id.py` (not modified)
