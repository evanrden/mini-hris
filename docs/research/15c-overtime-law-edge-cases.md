# Overtime: legal edge cases (detail for doc 15)

Researched 17 Nov 2026. Summary and design: `15-overtime-rules-and-design.md`. Note: the clause keeping older rules valid is UU 27 **Pasal 310** (the baseline below first said 309; section 0 corrects it).


Status: DONE (17 Nov 2026). Tags: [law says] / [official guidance] / [practice/opinion] / [not found].

## Established baseline (verified earlier, cite as given)
- UU 27/2026 Ps 115(2): 7h/day+40h/wk (6-day) or 8h/day+40h/wk (5-day).
- Ps 116(1): consent + written/digital order; max 4h/day, 18h/week. 116(2): 1st hour 1.5x, next 2x. 116(3): hourly = (pokok + tunjangan tetap)/173.
- Ps 125: rest-day/holiday tables. Ps 310 (not 309 — see §0): old implementing rules stay valid unless in conflict.
- PP 35/2021 Ps 26-34 (see context).

## 0. Corrections and new law-text facts (read from leave_research/uu27.txt, pp35_2021.txt)
- CORRECTION: the transition clause is **UU 27 Pasal 310**, not 309 (Ps 309 is about BUMN outsourcing). Ps 310: implementing rules of UU 13/2003 and UU 6/2023 "dinyatakan masih tetap berlaku sepanjang tidak bertentangan dengan ketentuan dalam Undang-Undang ini." (uu27.txt l.9482-9505) [law says]
- Ps 311 revokes UU 13/2003 and the labour cluster of UU 6/2023. Ps 312: implementing rules must be issued within 1 year of enactment (~Oct 2027). [law says]
- Ps 1 angka 34: "1 (satu) Hari adalah waktu selama 24 jam." Angka 35: "1 (satu) Minggu adalah waktu selama 7 (tujuh) hari kalender." (l.425-441) [law says]
- Penjelasan Ps 116(1)(c): "waktu kerja lembur" = work beyond 7h/day & 40h/week (6-day) or 8h/day & 40h/week (5-day) "atau waktu kerja pada hari istirahat mingguan dan/atau pada hari libur resmi yang ditetapkan". [law says]
- Penjelasan Ps 116(3): "tunjangan tetap" = "tambahan penghasilan di luar Upah pokok yang bersifat tetap baik besaran maupun waktu pembayarannya, yang tidak dikaitkan dengan kehadiran Pekerja/Buruh atau pencapaian prestasi kerja tertentu." [law says]
- Ps 125(2): holiday work allowed if the work must run continuously "atau pada keadaan lain berdasarkan kesepakatan" between worker and employer. 125(6): kinds of such work set by Peraturan Menteri. [law says]
- Ps 285(1): not paying rest-day/holiday overtime under 125(3)/(4) = up to 1 year prison and/or fine category II. [law says]
- Ps 137-138: minimum wage = lowest monthly wage, either "Upah tanpa tunjangan" or "Upah pokok dan tunjangan tetap"; if wage = pokok + tunjangan TIDAK tetap, "Upah pokok paling sedikit sebesar Upah minimum". Ps 150: when wage = pokok + tunjangan tetap, pokok >= 75% of (pokok + tunjangan tetap). [law says]
- Ps 92(2)(a): probation (max 3 months, PKWTT only): pay at least 75% of the job's wage and not below minimum wage. Ps 92(6): probation counts as service. [law says]
- Ps 38(b): pemagangan max 8 h/day and 40 h/week, max 6 months; Ps 37(9)(d): organiser must pay "uang saku". Ps 37(10): internship without a valid agreement -> participant becomes a worker of the company. [law says]
- PP 35 Ps 1 angka 7 + Penjelasan Ps 26(2): "hari libur resmi" = "hari libur nasional, hari yang diliburkan secara nasional, atau hari libur yang ditetapkan oleh Pemerintah Daerah." [law says]
- PP 35 Ps 27(3): golongan jabatan tertentu = "pemikir, perencana, pelaksana, dan/atau pengendali jalannya Perusahaan dengan waktu kerja tidak dapat dibatasi dan mendapat Upah lebih tinggi"; 27(5): if not set in PK/PP/PKB, employer must pay overtime. [law says]
- PP 35 Ps 28(3): the overtime register ("daftar pelaksanaan kerja lembur") contains the worker's name and the length of overtime. [law says]
- PP 35 Ps 33(3) + penjelasan: piece-rate base below minimum wage -> use UMK (or UMP if no UMK) where the worker works. [law says]

## Q1. Does PP 35 Ps 32(4) (the 75% floor) survive UU 27 Ps 116(3)?
- [law says] UU 27 Ps 116(3) and 125(5): hourly wage = (Upah pokok + tunjangan tetap) / 173. No 75% floor in the UU.
- [law says] PP 35 Ps 32(4): if pokok + tunjangan tetap < 75% of total wage (incl. tunjangan tidak tetap), the base is 75% of total wage. Ps 310 keeps PP 35 "sepanjang tidak bertentangan".
- Analysis [practice/opinion]: Ps 32(4) only RAISES the base. It does not cut the worker's right below what the UU gives. A floor that pays more is arguably not "bertentangan" — it protects workers, which matches the UU's protective aim. Counter-view: the UU now fixes the formula exactly, so a different base contradicts it. No authoritative ruling found.
- Commentary since Oct 2026 [practice/opinion]:
  - regulasikerja.com: presents both results and "belum menilai pertentangan kedua dasar upah tersebut". https://regulasikerja.com/tanya/hitung-upah-lembur/
  - kalkulab.id calculator: non-fixed allowances "Tidak masuk upah sejam menurut UU 27/2026; diisi hanya untuk memeriksa dasar 75% PP 35/2021" (i.e. computes UU base, flags the 75% check). https://kalkulab.id/kalkulator/lembur
  - virtuenet.id (status 10 Nov 2026): details not in the UU "masih mengikuti Bab IV PP 35/2021 selama tidak bertentangan". https://www.virtuenet.id/post/perhitungan-lembur
  - No Kemnaker guidance found. No law-firm commentary found on this specific point.
- Related [law says]: UU 27 Ps 138(3): if the wage is pokok + tunjangan tidak tetap, pokok must be >= minimum wage. Ps 150: pokok >= 75% of (pokok + tunjangan tetap). These limit how small the fixed part can be, so the 75% case is rarer, but still possible (e.g. pokok = UMK, big attendance-based allowances).
- Software: compute base_uu = pokok + tunjangan_tetap; compute base_pp = max(base_uu, 0.75 x total incl. non-fixed). DEFAULT = apply the higher (safe: overpaying is never a violation; underpaying is a crime under Ps 281). Make it a company setting with a visible flag "PP 35 Ps 32(4) floor applied" on the payslip line. [practice/opinion]

## Q2. Does the "golongan jabatan tertentu" exemption (PP 35 Ps 27(2)-(5)) survive?
- [law says] UU 27 Ps 116(2): employer "wajib membayar Upah kerja lembur". No exemption for any job group. Text search of uu27.txt for "golongan jabatan" finds only a wage-structure clause (l.11559), not an overtime exemption. 116(4) exempts sectors from the HOURS LIMIT only, not from pay.
- [law says] UU 13/2003 had the delegation for this exemption in Kepmen 102/2004 Ps 4(2) ("Bagi pekerja/buruh yang termasuk dalam golongan jabatan tertentu, tidak berhak atas upah kerja lembur") and PP 35 Ps 27. https://jdih.kemnaker.go.id/download.php?id=289
- [practice/opinion] ABNR (Legal500, Nov 2026): "Law 27/2026 drops the GR 35/2021 exemption from overtime pay for certain positions." https://www.legal500.com/intelligence/indonesia/employment-and-hr/protection-first-indonesias-new-labor-law-and-what-it-means-for-employers
- Software: default = every worker is overtime-eligible. Keep an "exempt position" field only as a legacy marker; if set, show a warning ("PP 35 Ps 27 exemption likely conflicts with UU 27 Ps 116(2) — ABNR") and do NOT silently zero the pay. [practice/opinion]

## Q7. Tax and BPJS
- [law says] PMK 168/2023 Pasal 5(3)(a): taxable income of permanent employees includes "seluruh gaji, segala jenis tunjangan dan penghasilan teratur lainnya, termasuk uang lembur (overtime) dan penghasilan sejenisnya". So overtime is regular income: add it to that month's gross and apply the monthly TER (Jan-Nov); it is in the annual December reconciliation. (local pmk168.txt l.577-582)
- [law says] BPJS Kesehatan: Perpres 82/2018 Pasal 33(3): base for private PPU "terdiri atas Gaji atau Upah pokok dan tunjangan tetap"; 33(4): tunjangan tetap = "tunjangan yang dibayarkan kepada Pekerja tanpa memperhitungkan kehadiran Pekerja". Overtime is not pokok or tunjangan tetap -> excluded. (local perpres82.txt l.1015-1031; later amendments by Perpres 64/2020 and 59/2024 not re-checked for this clause)
- [law says] BPJS TK: JKK/JKM — PP 44/2015 Pasal 19(1)-(2): "Upah yang dijadikan dasar pembayaran Iuran ... adalah Upah sebulan ... terdiri atas Upah pokok dan tunjangan tetap." 19(3): daily wage x 25. 19(4): piece-rate = average of last 3 months. (local pp44.txt l.538-552). JP — PP 45/2015 Pasal 29(1): "Upah setiap bulan yang dijadikan dasar perhitungan Iuran terdiri atas Upah pokok dan tunjangan tetap pada bulan yang bersangkutan." (local overtime_research/pp45.txt l.729-731; https://www.peraturan.go.id/files/pp45-2015bt.pdf). JHT (PP 46/2015) uses the same "Upah pokok dan tunjangan tetap" base per common practice — not re-read here.
- Result: overtime is taxed (TER, regular income) but is NOT in any BPJS wage base. JKK/JKM/BPJS Kesehatan employer premiums are taxable benefits but they are computed on the fixed base, so overtime does not change them. [law says]

## Q9. Any PP/Permenaker implementing UU 27 on working time/overtime by 17 Nov 2026?
- [official guidance] Not found. JDIH Kemnaker's UU 27 page lists "Peraturan Pelaksanaan: -". The newest Kemnaker items are Permenaker 16/2026 (wage subsidy, 28 Oct 2026) and Kepmenaker 316/2026 (internal payroll centralisation, 12 Nov 2026) — none on working time or overtime. https://jdih.kemnaker.go.id/peraturan/detail/3126/undang-undang-nomor-27-tahun-2026 ; https://jdih.kemnaker.go.id/peraturan?sort=terbaru
- [law says] Deadline: Ps 312 — within 1 year (by ~28 Oct 2027). Pending delegations relevant here: Ps 115(5) (sector hours, PP), 116(5) (overtime time + pay, PP), 125(6) (kinds of holiday work, Permen).
- News: DPR member Nurhadi urged fast implementing rules (Oct 2026). https://www.dpr.go.id/kegiatan-dpr/berita/Nurhadi-Dorong-Pemerintah-Segera-Terbitkan-Aturan-Pelaksana-UU-Pelindungan-Ketenagakerjaan-70027

## Q3. Partial hours (30 or 45 minutes)
- [law says] Not regulated. UU 27 Ps 116(2) speaks of "jam kerja lembur pertama" and "setiap jam kerja lembur berikutnya". PP 35 Ps 31-32 and Kepmen 102/2004 (Ps 8-11, read in full from JDIH, local `overtime_research/kepmen102.txt`) give hourly rates only. No rounding rule in any of them.
- [practice/opinion] Hukumonline: Kepmen 102/2004 does not say whether under 30 minutes counts. The only rule found is PP 31/1954 on GOVERNMENT workers: "bagi waktu lembur yang tiap-tiap kali kurang dari 1/2 jam dihapuskan dan 1/2 jam atau lebih dibulatkan ke atas menjadi satu jam". Hukumonline is unsure whether PP 31/1954 is revoked; it does not cover private workers. https://www.hukumonline.com/klinik/a/bagaimana-jika-waktu-lembur-kurang-dari-30-menit-lt569c3fe3402a0/
- [practice/opinion] Some PKBs drop short overtime (Danamon PKB Ps 17(4): "Kerja Lembur kurang dari 1 (satu) jam tidak mendapat Upah Lembur"), criticised in an academic article as below the statutory standard. https://ejournal.unesa.ac.id/index.php/novum/article/download/28195/25796/32853
- [practice/opinion] HRIS vendors make rounding a company setting (Talenta "Rounding Setting ... The actual minute duration will be converted to the overtime compensation"). https://help-center.talenta.co/hc/en-us/articles/11446032209305-How-to-Manage-Overtime-in-Settings-Menu
- Kemnaker calculator: none found (no official Kemnaker overtime calculator; LemburPas etc. say they are unofficial).
- Software: default = pay pro-rata by minute within each band (e.g. 30 min = 0.5 x 1.5 x hourly). Allow a company rounding rule only if it never pays less than pro-rata (e.g. round UP to 30 min). Never drop minutes by default: an hour-only rule underpays, and Kepmen 102 Ps 12 / PP 35 Ps 34 only protect schemes that are "lebih baik". [practice/opinion]

## Q4. 18 h/week cap and rest-day/holiday overtime; what is a "week"
- [law says] UU 27 Ps 116(1)(c): max 4 h/day and 18 h/week. Penjelasan 116(1)(c) defines "waktu kerja lembur" to INCLUDE "waktu kerja pada hari istirahat mingguan dan/atau pada hari libur resmi". UU 27 itself has no exclusion like PP 35 Ps 26(2).
- [law says] PP 35 Ps 26(2): the 4h/18h limit "tidak termasuk kerja lembur yang dilakukan pada waktu istirahat mingguan dan/atau hari libur resmi". Same in Kepmen 102 Ps 3(2).
- Structure argument [practice/opinion]: Ps 125(3)-(4) tables pay up to the 11th/12th hour on a rest day. A 4 h/day cap on rest days would make those tables pointless. So the daily cap cannot apply to rest days, and PP 35 Ps 26(2) is a reasonable reading that survives Ps 310. Counter-view: the UU's own penjelasan puts rest-day work inside "waktu kerja lembur", so the weekly 18 h may now include it. No post-Oct-2026 guidance found. regulasikerja.com: "belum menilai hubungan keduanya untuk hari istirahat mingguan dan hari libur resmi".
- [official guidance, pre-UU 27] Kemnaker MHI training module (Aug 2025): "Ketentuan waktu kerja lembur tidak termasuk kerja lembur yang dilakukan pada waktu istirahat mingguan atau hari libur resmi." https://kclc.kemnaker.go.id/public/FilesUploaded/Media/2025/08/media__1754454204_259635163556cc17d6f1.pdf . Kemnaker JDIH Q&A: overtime must not be done "secara terus menerus (melembaga)". https://jdih.kemnaker.go.id/berita/detail/bagaimana-pengaturan-waktu-kerja-lembur-dan-upah-kerja-lembur-pada-hari-istirahat-mingguan-dan-apakah-lembur-dapat-diperbolehkan-setiap-hari-mengingat-jumlah-produksi-di-perusahaan-selalu-meningkat
- [practice/opinion] Umar Kasim (Hukumonline): on a 6-day week the single weekly rest day must be given (ILO C106 Art. 6), so rest-day overtime is really only workable on a 5-day week. https://www.hukumonline.com/berita/a/bolehkah-lembur-di-hari-istirahat-mingguan-dan-atau-hari-libur-resmi-bagian-ii-dari-iii-oleh--umar-kasim-lt5afeefbe83a13
- Week [law says]: UU 27 Ps 1 angka 35: "1 (satu) Minggu adalah waktu selama 7 (tujuh) hari kalender." It does not say Monday-Sunday or rolling. Not found: any guidance choosing one.
- Software: the cap is a compliance check, not a pay rule — always PAY all hours worked. Block/warn: weekday OT > 4 h/day; weekday OT > 18 h in the company's fixed 7-day work week; second (softer) warning if weekday + rest/holiday OT > 18 h (UU 27 penjelasan risk) and if any rolling 7-day window > 18 h. [practice/opinion]

## Q5. Specific situations
- Cuti bersama day worked:
  - [official guidance, NEW] Kemnaker Director of Work Relations & Wages Dhatun Kuswandari, at a UU 27 socialisation (detik, 16 Nov 2026): if the company applies cuti bersama and the worker is asked to come in by company order and both agree, "maka upah lembur berlaku". https://20.detik.com/detikupdate/20261116-261116022/video-masuk-kerja-saat-cuti-bersama-dihitung-lembur-ini-kata-kemnaker . Which multiplier table is not stated in the summary.
  - [official guidance, OLD, now contradicted] SE Menaker M/6/HK.04/XII/2024 point B4: "Pekerja/buruh yang bekerja pada hari cuti bersama, hak cuti tahunannya tidak berkurang dan kepadanya dibayarkan upah seperti hari kerja biasa". https://news.detik.com/berita/d-8066907/masuk-kerja-di-hari-cuti-bersama-apakah-dihitung-lembur-ini-aturannya
  - [law says] UU 27 Ps 118(6): if the company applies cuti bersama, it does not reduce annual leave. PP 35 penjelasan Ps 26(2): "hari libur resmi" includes "hari yang diliburkan secara nasional".
  - Software: company setting "applies cuti bersama" per date. If applied and the worker works -> pay as rest-day/holiday overtime (Ps 125 table) and flag "Kemnaker 16 Nov 2026 oral guidance". If NOT applied -> normal working day. [practice/opinion]
- Day off in lieu instead of holiday overtime pay: [official guidance] Kemnaker Instagram (14 May 2026): "Penggantian hari libur karena melakukan kerja lembur pada hari libur nasional tidak diatur dalam ketentuan peraturan perundang-undangan" — the employer must still pay. https://www.kompas.com/tren/read/2026/05/14/210000465/perusahaan-ganti-uang-lembur-dengan-libur-di-hari-lain-apakah-boleh-ini . (Indomaret mediation May 2026 ended with "diganti libur, bukan upah uang" for volunteers — a negotiated outcome, not a rule. https://www.cnnindonesia.com/ekonomi/20260526191010-96-1362676/hasil-mediasi-indomaret-tidak-ada-pembayaran-upah-lembur). Software: no "TOIL replaces pay" option by default.
- Half-day leave day: [not found] No rule. The statutory test is hours WORKED above 7/8 h a day (penjelasan 116(1)(c)). Paid leave hours are not worked hours. Software: compute overtime as worked hours beyond the scheduled end only when there is an overtime order; if the day has partial leave, flag for HR review instead of auto-paying or auto-cutting. [practice/opinion]
- Lateness: [practice/opinion] No law lets the employer offset lateness against overtime. Lateness can be handled only by rules in PK/PP/PKB (Hukumonline: "harus dikembalikan kepada pengaturan dalam perjanjian kerja, peraturan perusahaan, atau perjanjian kerja bersama"). https://www.hukumonline.com/klinik/a/bolehkah-memotong-tunjangan-pekerja-yang-terlambat-karena-lembur-lt5de09c31381f5/ . Note: staying late only to make up the late minutes does not push worked hours above 7/8 h, so it is not statutory overtime. Software: keep lateness deductions and overtime as separate lines; never net them; overtime = ordered work beyond the daily norm (or beyond the scheduled end, if company policy is more generous).
- Crossing midnight into a holiday: [not found] No rule. UU 27 Ps 1 angka 34: "1 Hari = 24 jam" (no clock start). Option A: split at 00:00 (hours after midnight use the Ps 125 table); option B: keep the shift's start day. Software: default A (split at 00:00) — usually equal or better for the worker, because weekday hours 2+ are 2x and holiday hours 1-7/8 are also 2x; it only changes the first hour (1.5x vs 2x) and the band count. Flag it. [practice/opinion]
- Overtime before the shift: [law says] the test is hours beyond the daily/weekly norm; the law does not care whether they are before or after. Treat pre-shift ordered work the same as post-shift. [practice/opinion]
- Breaks during overtime: [law says] UU 27 Ps 118(2): rest of at least half an hour after 4 h continuous work, "waktu istirahat tersebut tidak termasuk jam kerja" (via CNN quote https://www.cnnindonesia.com/ekonomi/20261109142935-532-1424971/uu-ketenagakerjaan-baru-waktu-kerja-40-jam-lembur-maksimal-4-jam). PP 35 Ps 29(1)(b): employer must give "kesempatan untuk istirahat secukupnya" during overtime; 29(1)(c)+(2): food and drink >= 1,400 kcal when overtime >= 4 h, "tidak dapat digantikan dalam bentuk uang". Software: subtract unpaid breaks from overtime minutes; raise a "meal required" task when OT >= 4 h; do not add a cash meal allowance as a substitute.

## Q6. Who is entitled
- PKWT: [law says] same overtime rules; UU 27 Ps 116 applies to every "Pekerja/Buruh". No exception found.
- Probation: [law says] UU 27 Ps 92(2)(a): pay >= 75% of the job's wage and not below minimum wage. Overtime applies; base = the actual probation pokok + tunjangan tetap. [practice/opinion]
- Interns (pemagangan): [law says] UU 27 Ps 36(2),(4): participants are "tidak berstatus sebagai Pekerja/Buruh" and pemagangan "bukan merupakan Hubungan Kerja"; Ps 38(b): max 8 h/day, 40 h/week; Ps 37(9)(d)-(e): uang saku + JKK/JKM. So no statutory overtime pay, and no overtime should happen. Ps 37(10): an internship without a valid agreement turns the participant into a worker. Software: block overtime for interns; uang saku is not an overtime base. [practice/opinion for the "block" rule]
- Daily workers (BHL): [law says] PP 35 Ps 33(1): monthly base = daily wage x 25 (6-day) or x 21 (5-day); then /173. (Also Kepmen 102 Ps 9(1).) Status of daily agreements under UU 27 is uncertain (see leave_research/law_edges.md §4); courts convert unlawful BHL to PKWTT (e.g. PHI Bandung 120/Pdt.Sus-PHI/2025, search snippet only). 
- Part-time: [law says] PP 36/2021 Ps 16: hourly wage only for part-time workers; hourly = monthly wage / 126. [not found] No rule on part-time overtime. Statutory overtime starts only above 7/8 h/day or 40 h/week; extra hours below that are paid at the plain hourly rate. [practice/opinion]
- Piece-rate: [law says] PP 35 Ps 33(2): monthly base = average of the last 12 months; Kepmen 102 Ps 9(3): if < 12 months, average over the period worked; PP 35 Ps 33(3): if below minimum wage, use the UMK (or UMP).
- "Golongan jabatan tertentu": see Q2 — pay by default.
- Minimum-wage floor: [law says] UU 27 Ps 137-138: minimum wage = lowest monthly wage (pokok without allowances, or pokok + tunjangan tetap); with non-fixed allowances, pokok >= UM. [practice/opinion] Floor the overtime base at the applicable UMK/UMP for every worker.

## Q8. Record-keeping
- [law says] UU 27 Ps 116(1)(a)-(b): worker's consent + employer's order "secara tertulis dan/atau melalui media digital". Ps 117: missing consent, missing order, or exceeding 4h/18h -> administrative sanctions (warning, fine, business restriction, licence revocation).
- [law says] PP 35 Ps 28(2): order and consent "dapat dibuat dalam bentuk daftar Pekerja/Buruh yang bersedia bekerja lembur yang ditandatangani oleh Pekerja/Buruh yang bersangkutan dan Pengusaha" (a signed list per overtime event is enough). 28(3): employer must keep a "daftar pelaksanaan kerja lembur" with the worker's name and the length of overtime.
- Per-request? [practice/opinion] The law says consent of "Pekerja/Buruh yang bersangkutan" for the overtime; a blanket clause in the contract is risky (Kemnaker Q&A: overtime must not be "melembaga"). Software: one digital order per overtime event (date, start/end, reason, approver) + one timestamped acceptance per worker. Keep the actual in/out times next to the planned ones.
- Payslip: [law says] PP 36/2021 Ps 53(2): employer "wajib memberikan bukti pembayaran Upah yang memuat rincian Upah". Show overtime hours per band, multiplier, hourly base, and amount.
- Retention: [not found] in labour law. [law says] UU 8/1997 (Dokumen Perusahaan) Ps 11(1): records, bookkeeping evidence and financial supporting data "wajib disimpan selama 10 (sepuluh) tahun". https://datacenter.ortax.org/ortax/aturan/show/25 . Tax records: also 10 years (UU KUP Ps 28(11), not re-checked here). Software: keep overtime orders, consents, registers and payslips 10 years; restrict access (UU PDP).
- Disputes: [law says] Kepmen 102/2004 Ps 13: a disagreement on the overtime amount is decided by the labour inspector (kabupaten/kota, then provinsi, then ministry). Status after UU 27: kept by Ps 310 if not in conflict.

## Q10. Worked examples (base 12,000,000 + fixed allowance 1,000,000; no non-fixed allowances)
Computed with Python `Decimal` (not by hand). Hourly wage = 13,000,000 / 173 = **75,144.5087** [law says: UU 27 Ps 116(3), 125(5)].
Rounding: no rule found. Recommended: keep full precision, round only the final line to whole rupiah. Rounding the hourly wage first gives a few rupiah more (shown for comparison). [practice/opinion]

1. Weekday, 2.5 h overtime (either week pattern) — UU 27 Ps 116(2):
   - Hour 1: 1 h x 1.5 = 1.5 units
   - Next 1.5 h: 1.5 h x 2 = 3.0 units (the half hour pro-rata, see Q3)
   - Total 4.5 units x 75,144.5087 = **Rp 338,150.29** (Rp 338,150 rounded down; Rp 338,152.50 if the hourly wage is first rounded to 75,145)
   - Checks: within 4 h/day; no meal duty (< 4 h).
2. 5-day week, weekly rest day (e.g. Saturday), 10 h worked — UU 27 Ps 125(4):
   - Hours 1-8: 8 x 2 = 16 units; hour 9: 1 x 3 = 3 units; hour 10: 1 x 4 = 4 units
   - Total 23 units x 75,144.5087 = **Rp 1,728,323.70** (Rp 1,728,323 floor; Rp 1,728,335 if hourly rounded first)
   - Checks: breaks are not counted (Ps 118(2)(a)) — 10 h means 10 h actually worked; meal >= 1,400 kcal required (PP 35 Ps 29); under PP 35 Ps 26(2) these 10 h do not count toward 18 h/week, under the strict UU 27 penjelasan reading they would (warn).
3. 6-day week, public holiday falling on the shortest working day (e.g. Saturday 5 h), 8 h worked — UU 27 Ps 125(3)(b):
   - Hours 1-5: 5 x 2 = 10 units; hour 6: 1 x 3 = 3 units; hours 7-8: 2 x 4 = 8 units
   - Total 21 units x 75,144.5087 = **Rp 1,578,034.68** (Rp 1,578,034 floor; Rp 1,578,045 if hourly rounded first)
   - Checks: meal required (>= 4 h); table stops at hour 9, so > 9 h on this day has no statutory rate (block or flag).
- 75% check (Q1) for the same worker: the PP 35 floor bites only if non-fixed allowances > 1/3 of 13,000,000 (= 4,333,333). Example: non-fixed 5,000,000 -> total 18,000,000; 75% = 13,500,000 > 13,000,000 -> PP 35 base 13,500,000, hourly 78,034.68.

## Rules for the software (one line each)
1. Hourly wage = (gaji pokok + tunjangan tetap) / 173; tunjangan tetap = fixed in amount and timing, not tied to attendance or performance. [law says: UU 27 Ps 116(3), 125(5) + penjelasan]
2. Also compute the PP 35 Ps 32(4) floor (75% of total wage incl. non-fixed allowances); pay the higher by default and flag it. [practice/opinion]
3. Floor the monthly overtime base at the applicable UMK/UMP. [law says for piece-rate: PP 35 Ps 33(3); practice/opinion for all others]
4. Daily-paid: monthly base = daily wage x 25 (6-day) or x 21 (5-day). [law says: PP 35 Ps 33(1)]
5. Piece-rate: monthly base = 12-month average (or average since joining), never below minimum wage. [law says: PP 35 Ps 33(2)-(3); Kepmen 102 Ps 9(3)]
6. Weekday OT: first hour 1.5x, each further hour 2x. [law says: UU 27 Ps 116(2)]
7. Rest-day/holiday OT, 6-day week: h1-7 2x, h8 3x, h9-11 4x; if the holiday is on the shortest day: h1-5 2x, h6 3x, h7-9 4x. [law says: UU 27 Ps 125(3)]
8. Rest-day/holiday OT, 5-day week: h1-8 2x, h9 3x, h10-12 4x. [law says: UU 27 Ps 125(4)]
9. Hours beyond the last band of a Ps 125 table: block the entry or flag for HR; never price silently. [practice/opinion]
10. Pay partial hours pro-rata by minute inside each band; allow only rounding that never pays less. [practice/opinion]
11. Every worker is overtime-eligible; an "exempt position" flag only warns and never zeroes pay. [practice/opinion: ABNR; UU 27 Ps 116(2) "wajib"]
12. Interns (pemagangan): block overtime; max 8 h/day, 40 h/week; uang saku is not a wage. [law says: UU 27 Ps 36(4), 38(b)]
13. Probation, PKWT, PKWTT, daily and piece-rate workers all get overtime. [law says: UU 27 Ps 116; Ps 92(2)]
14. Part-time: statutory OT only above 7/8 h/day or 40 h/week; below that, plain hourly pay (monthly/126). [practice/opinion; PP 36 Ps 16 for the hourly rate]
15. Require a digital order (per event) and a timestamped acceptance (per worker) before OT is payable-as-approved; if work happened without them, still pay and flag the compliance gap. [law says: UU 27 Ps 116(1), 117; PP 35 Ps 28; practice/opinion for "still pay"]
16. Keep the OT register: worker name, date, planned and actual start/end, minutes, day type, bands, amount. [law says: PP 35 Ps 28(3) (name + duration); rest practice/opinion]
17. Hard warning: weekday OT > 4 h/day or > 18 h per 7-day work week. [law says: UU 27 Ps 116(1)(c)]
18. Soft warning: weekday + rest/holiday OT > 18 h, and any rolling 7-day window > 18 h. [practice/opinion: penjelasan 116(1)(c) risk; "Minggu = 7 hari kalender"]
19. Rest-day/holiday OT never consumes the weekday 4 h/18 h budget for blocking purposes. [law says: PP 35 Ps 26(2), kept by UU 27 Ps 310 — contested]
20. Subtract unpaid breaks (>= 30 min after 4 h continuous work) from OT minutes. [law says: UU 27 Ps 118(2)(a)]
21. OT >= 4 h: create a "provide meal >= 1,400 kcal" task; no cash substitute. [law says: PP 35 Ps 29(1)(c), (2)]
22. Split OT at 00:00 when a shift runs into a rest day/holiday; price each part by its own day type; flag. [practice/opinion]
23. Pre-shift ordered OT is priced like post-shift OT. [practice/opinion]
24. Never net lateness against overtime; keep separate payslip lines. [practice/opinion: Hukumonline]
25. Day with partial leave + OT: route to HR review. [not found → practice/opinion]
26. Cuti bersama: per-date company setting; if the company applies it and the worker works on order + consent, price with the Ps 125 table and flag. [official guidance: Kemnaker Director, 16 Nov 2026 (oral, via detik)]
27. No "day off in lieu replaces holiday OT pay" option by default. [official guidance: Kemnaker 14 May 2026]
28. Overtime goes into monthly PPh 21 gross (TER) as regular income. [law says: PMK 168/2023 Ps 5(3)(a)]
29. Exclude overtime from BPJS Kesehatan, JKK, JKM, JHT and JP wage bases. [law says: Perpres 82/2018 Ps 33(3)-(4); PP 44/2015 Ps 19(2); PP 45/2015 Ps 29(1)]
30. Payslip shows OT hours per band, multiplier, hourly base, amount. [law says: PP 36/2021 Ps 53(2) (detail); rest practice/opinion]
31. Keep OT orders, consents, registers and payslips 10 years. [law says: UU 8/1997 Ps 11(1) for financial records]
32. Keep a company "better scheme" override that can only increase pay. [law says: PP 35 Ps 34; Kepmen 102 Ps 12]
33. Store rules as effective-dated config; re-check when the PP under UU 27 Ps 116(5)/115(5) or Permen under 125(6) is issued (deadline ~28 Oct 2027). [law says: UU 27 Ps 312]

## Sources
1. UU 27/2026 Pelindungan Ketenagakerjaan — https://peraturan.bpk.go.id/Download/425330/UU%20Nomor%2027%20Tahun%202026.pdf (local leave_research/uu27.txt); JDIH page https://jdih.kemnaker.go.id/peraturan/detail/3126/undang-undang-nomor-27-tahun-2026
2. PP 35/2021 — https://peraturan.go.id/files/pp35-2021bt.pdf (local leave_research/pp35_2021.txt)
3. Kepmenakertrans KEP.102/MEN/VI/2004 — https://jdih.kemnaker.go.id/download.php?id=289 (local overtime_research/kepmen102.txt)
4. PP 36/2021 (Pengupahan) Ps 16, 53 — local leave_research/pp36.txt; https://peraturan.go.id/files/pp36-2021bt.pdf
5. PMK 168/2023 Ps 5(3)(a) — local leave_research/pmk168.txt (jdih.kemenkeu.go.id)
6. Perpres 82/2018 Ps 33 — local leave_research/perpres82.txt
7. PP 44/2015 Ps 19 — local leave_research/pp44.txt
8. PP 45/2015 Ps 29 — https://www.peraturan.go.id/files/pp45-2015bt.pdf (local overtime_research/pp45.txt)
9. UU 8/1997 Dokumen Perusahaan Ps 11 — https://datacenter.ortax.org/ortax/aturan/show/25
10. ABNR via Legal500, "Protection First" (Nov 2026) — https://www.legal500.com/intelligence/indonesia/employment-and-hr/protection-first-indonesias-new-labor-law-and-what-it-means-for-employers
11. detik video, Kemnaker Director Dhatun Kuswandari on cuti bersama overtime (16 Nov 2026) — https://20.detik.com/detikupdate/20261116-261116022/video-masuk-kerja-saat-cuti-bersama-dihitung-lembur-ini-kata-kemnaker
12. detik, SE Menaker M/6/HK.04/XII/2024 points B3-B4 — https://news.detik.com/berita/d-8066907/masuk-kerja-di-hari-cuti-bersama-apakah-dihitung-lembur-ini-aturannya
13. Kompas, Kemnaker on day off in lieu (14 May 2026) — https://www.kompas.com/tren/read/2026/05/14/210000465/perusahaan-ganti-uang-lembur-dengan-libur-di-hari-lain-apakah-boleh-ini
14. CNN Indonesia, Indomaret mediation (26 May 2026) — https://www.cnnindonesia.com/ekonomi/20260526191010-96-1362676/hasil-mediasi-indomaret-tidak-ada-pembayaran-upah-lembur
15. CNN Indonesia, UU 27 working time (9 Nov 2026) — https://www.cnnindonesia.com/ekonomi/20261109142935-532-1424971/uu-ketenagakerjaan-baru-waktu-kerja-40-jam-lembur-maksimal-4-jam
16. Kompas, UU 27 overtime (14 Nov 2026) — https://www.kompas.com/tren/read/2026/11/14/123000065/uu-pelindungan-ketenagakerjaan-soal-lembur--wajib-minta-persetujuan-pekerja
17. Hukumonline, overtime < 30 min — https://www.hukumonline.com/klinik/a/bagaimana-jika-waktu-lembur-kurang-dari-30-menit-lt569c3fe3402a0/
18. Hukumonline, lateness and overtime — https://www.hukumonline.com/klinik/a/bolehkah-memotong-tunjangan-pekerja-yang-terlambat-karena-lembur-lt5de09c31381f5/
19. Hukumonline, Umar Kasim, rest-day overtime (Part II) — https://www.hukumonline.com/berita/a/bolehkah-lembur-di-hari-istirahat-mingguan-dan-atau-hari-libur-resmi-bagian-ii-dari-iii-oleh--umar-kasim-lt5afeefbe83a13
20. Kemnaker MHI training module (Aug 2025) — https://kclc.kemnaker.go.id/public/FilesUploaded/Media/2025/08/media__1754454204_259635163556cc17d6f1.pdf
21. Kemnaker JDIH Q&A on rest-day overtime / "melembaga" — https://jdih.kemnaker.go.id/berita/detail/bagaimana-pengaturan-waktu-kerja-lembur-dan-upah-kerja-lembur-pada-hari-istirahat-mingguan-dan-apakah-lembur-dapat-diperbolehkan-setiap-hari-mengingat-jumlah-produksi-di-perusahaan-selalu-meningkat
22. JDIH Kemnaker latest regulations list — https://jdih.kemnaker.go.id/peraturan?sort=terbaru
23. DPR, Nurhadi on implementing rules — https://www.dpr.go.id/kegiatan-dpr/berita/Nurhadi-Dorong-Pemerintah-Segera-Terbitkan-Aturan-Pelaksana-UU-Pelindungan-Ketenagakerjaan-70027
24. regulasikerja.com overtime Q&A — https://regulasikerja.com/tanya/hitung-upah-lembur/
25. kalkulab.id UU 27 calculator — https://kalkulab.id/kalkulator/lembur
26. virtuenet.id overtime guide (status 10 Nov 2026) — https://www.virtuenet.id/post/perhitungan-lembur
27. Talenta HRIS guide to UU 27 — https://www.talenta.co/editorial/panduan-implementasi-uu-pelindungan-ketenagakerjaan-melalui-sistem-hris/ ; Talenta overtime settings — https://help-center.talenta.co/hc/en-us/articles/11446032209305-How-to-Manage-Overtime-in-Settings-Menu
28. Unesa journal on Danamon PKB overtime clause — https://ejournal.unesa.ac.id/index.php/novum/article/download/28195/25796/32853
29. Earlier leave research (cuti bersama, BHL, divisors) — local leave_research/law_edges.md

## Open items / not found
- No Kemnaker regulation or written guidance on: the 75% floor after UU 27, partial hours, crossing midnight, half-day leave, rolling vs fixed week, part-time overtime.
- Cuti bersama overtime: only an oral statement reported by detik; multiplier table not stated. Watch for a new SE replacing M/6/HK.04/XII/2024.
- No PHI decision read in full for this task (the MA directory blocked the fetcher). Court practice on partial hours and lateness offset: not found.
