# Payroll rules check (Nov 2026): audit of the gajian library

Why: before building payroll (step 5) we audited github.com/naufaljct48/gajian (PPh 21 TER + BPJS, TypeScript, created 1-2 Nov 2026).
Code review: no network/exec/install scripts; 2,000 random payslips + 300 December reconciliations matched an independent implementation exactly.
Use it as a cross-check and test-case source only; our rules live in our own code with dated entries.

Key corrections for our implementation:
- JP wage cap 2026: Rp11.086.300 from 1 March 2026 (secondary sources + GDP indexation; confirm with a BPJS letter). Jan-Feb 2026: 10.547.400.
- JP caps Mar 2016-Feb 2024 (gajian wrongly uses 7.000.000): 2016 7.335.300; 2017 7.703.500; 2018 8.094.000; 2019 8.512.400; 2020 8.939.700; 2021 8.754.600; 2022 9.077.600; 2023 9.559.600.
- PPh 21 DTP (government-paid tax) 2026: PMK 105/2025 (5 sectors); 2025: PMK 10/2025 + PMK 72/2025. Needs a per-employee DTP flag.
- BPJS Kesehatan UMP/UMK floor does not apply to micro/small businesses (Perpres 59/2024 Pasal 32(4)-(5)).
- JKK 50% discount for labour-intensive industries Feb 2025-Jan 2026 (PP 7/2025, PP 36/2025).

Full researcher report below.

---

# gajian: regulation check (as of 14 Nov 2026)

Scope: checks the payroll constants in `gajian` (github.com/naufaljct48/gajian) against Indonesian regulations in force for payroll periods up to Nov/Dec 2026.

Labels: **[P]** = primary source (government, regulator or BPJS domain, or the official regulation PDF). **[S]** = secondary source (press, tax firm, consultant, or a document-sharing copy).

Working files are in `gajian_audit/pdf/`:
- downloaded regulation PDFs and their `pdftotext` output
- `ter_compare_djp_book.json`, the machine comparison of the TER tables

## Summary table

| # | Item | Status | Action for library |
|---|------|--------|--------------------|
| 1 | PTKP 54M / +4.5M / 4.5M × max 3 | **CORRECT** | None. A 2027 increase is announced but not enacted. |
| 2 | TER category mapping A/B/C | **CORRECT** | None |
| 3 | Monthly TER tables A/B/C (125 rows) and daily TER | **CORRECT** (0 mismatches) | None. PP 58/2023 and PMK 168/2023 are not amended. |
| 4 | Pasal 17 brackets and PKP rounding | **CORRECT** | None |
| 5 | Biaya jabatan 5%, 500k/month, 6M/year | **CORRECT** | Fix the citation only: it is PMK 168/2023 Pasal 10(2). |
| 6 | BPJS TK rates (JHT, JKK, JKM, JP) | **CORRECT** as base rates; **INCOMPLETE** for 2025–Jan 2026 | Optionally model the 50% JKK discount for labour-intensive industry (Feb 2025–Jan 2026). Document the JKP rekomposisi. |
| 7 | JP wage cap | **OUTDATED** (2026 missing) and **WRONG** for Mar 2016–Feb 2024 | Add 11,086,300 from Mar 2026. Add the 2016–2023 caps. |
| 8 | BPJS Kesehatan PPU 4%+1%, cap 12M, floor UMP/UMK | **CORRECT**, one gap | Floor exemption for micro and small businesses (Perpres 59/2024 Pasal 32(4)) |
| 9 | PPh 21 DTP | **NOT MODELLED** (by design) | Add a DTP flag/override: 2025 (PMK 10/2025 + PMK 72/2025) and 2026 (PMK 105/2025) |
| 10 | Employer JKK/JKM/BPJS Kes in PPh 21 gross | **CORRECT** | Fix the citation: it is Pasal 5 **ayat (3) huruf d & e**. See the JKP note under item 6. |
| 11 | Other 2025–2026 changes | See section 11 | Coretax bukti potong, NIK, UU 27/2026, UMP 2026 |

### Explicit mismatch list
- **TER table rows: none.** All 44 (A) + 40 (B) + 41 (C) rows match two DJP publications exactly, upper bounds and rates.
- **JP wage cap:**
  - The library resolves Mar 2016–Feb 2024 to 7,000,000. That is wrong. The correct values are in the table under item 7.
  - The library has no Mar 2026 value. The correct value is 11,086,300.
- **Citations:**
  - "PMK 168/2023 Pasal 5" should read "Pasal 5 ayat (3) huruf d dan e".
  - The daily TER above 2.5M is set by PMK 168 Pasal 12(2)b (the DPP is 50% of gross) together with Lampiran III.1 angka 5 b. The library's reference is acceptable.

---

## 1. PTKP: **CORRECT**
- **Correct value (2026):** TK/0 54,000,000. Married adds 4,500,000. Each dependent adds 4,500,000, up to 3. A wife whose income is combined with the husband's adds 54,000,000 (not relevant to withholding).
- **Sources:**
  - [P] PMK 101/PMK.010/2016 Pasal 1 (JDIH Kemenkeu). The text says "Rp4.500.000,00 … tambahan untuk setiap anggota keluarga … paling banyak 3 (tiga) orang untuk setiap keluarga": https://jdih.kemenkeu.go.id/api/download/fulltext/2016/101~PMK.010~2016Per.pdf and https://jdih.kemenkeu.go.id/dok/101-pmk-010-2016/view
  - [P] PMK 168/2023 Lampiran worked examples use "Penghasilan Tidak Kena Pajak setahun 54.000.000,00" and "tambahan untuk menikah 4.500.000": https://www.peraturan.go.id/files/permenkeu-no-168-tahun-2023.pdf
  - [P] DJP slides on PMK 168: "TER A = PTKP : TK/0 (54 juta); TK/1 & K/0 (58,5 juta) … TER C = PTKP : K/3 (72 juta)": https://pajak.go.id/sites/default/files/2024-02/PMK%20168%20Tahun%202023%20Tentang%20PPh%20Pasal%2021%20TER.pdf
  - [S] CNBC Indonesia, 13 Nov 2026: "saat ini PTKP yang berlaku adalah sebesar Rp54 juta setahun". Airlangga says the adjustment comes in 2027, "Tidak di 1 Januari", and the amount is not decided: https://www.cnbcindonesia.com/news/20261113170807-4-785129/kapan-ptkp-naik-ini-jawaban-airlangga
  - [S] DDTCNews, 26 Oct 2026: a PTKP increase is in the 2027 package, amount not set: https://news.ddtc.co.id/berita/nasional/1823568/bebas-pajak-karyawan-hingga-kenaikan-ptkp-masuk-paket-insentif-2027
- **Notes:** No PTKP change in 2024, 2025 or 2026. Watch for a 2027 PMK. Make PTKP date-versioned, because it will not take effect on 1 January 2027. PTKP status for TER is fixed at the **start of the tax year** (PP 58/2023 Pasal 2(3)).

## 2. TER categories: **CORRECT**
- **Correct value:**
  - A = TK/0, TK/1, K/0
  - B = TK/2, TK/3, K/1, K/2
  - C = K/3
- **Source:** [P] PP 58/2023 Pasal 2(4) a–c. Read from the official salinan: https://www.peraturan.go.id/files/pp-no-58-tahun-2023.pdf (status page: https://peraturan.bpk.go.id/Details/274247/pp-no-58-tahun-2023)

## 3. Monthly and daily TER tables: **CORRECT**
- **Method:** I parsed the library's 125 rows and compared them by machine with two DJP publications.
  - (a) [P] DJP book "Cermat Pemotongan PPh 21/26", Tabel 6.2–6.4: https://static.pajak.go.id/download/kalkulator/Buku_PPh2126_Release_20240108.pdf
  - (b) [P] DJP slide deck on PMK 168/2023: https://pajak.go.id/sites/default/files/2024-02/PMK%20168%20Tahun%202023%20Tentang%20PPh%20Pasal%2021%20TER.pdf
  - I also spot-checked the official scanned Lampiran PP 58/2023. The OCR is noisy, but the top bounds 1.405 bn (B) and 1.419 bn (C) and the 34% rate are confirmed: [P] https://www.pajak.go.id/sites/default/files/lampiran/Lampiran%20PP58TAHUN2023.pdf
  - Third copy: [S] ORTAX table PDF https://www.ortax.org/storage/splash/2024/02/Tabel-Tarif-dan-TER-PPh-Pasal-21-Tahun-2024-1.pdf. Its search snippet matches the first rows of A. The direct download was blocked, so this copy was not fully compared.
- **Result:** A 44/44, B 40/40, C 41/41 rows identical (upper bound and rate). **Mismatches: none.** The comparison data is saved in `ter_compare_djp_book.json`.
- **Daily TER:**
  - ≤ 450,000: 0%.
  - > 450,000 up to 2,500,000: 0.5%. Confirmed by PP 58/2023 Lampiran D and DJP book Tabel "Tarif Efektif Harian" [P].
  - > 2,500,000 per day: tax = Pasal 17 rate × 50% of daily (or average daily) gross. Sources [P]:
    - PMK 168/2023 Pasal 12(2)b: "lebih dari Rp2.500.000,00 … sebesar 50% … dari jumlah penghasilan bruto".
    - Lampiran III.1 angka 5 b.
    - Worked example IV.1.3: "5% x 50% x Rp3.000.000,00 = Rp75.000,00".
- **Amendments or replacement:** None found.
  - The BPK legal database lists PMK 168/2023 and PP 58/2023 with only "Mencabut" entries and no "Diubah dengan" [P]: https://peraturan.bpk.go.id/Details/286951/pmk-no-168-tahun-2023 and https://peraturan.bpk.go.id/Details/274247/pp-no-58-tahun-2023.
  - DJP material from 2026 still instructs withholding "sesuai PP 58 Tahun 2023 dan PMK 168 Tahun 2023" (June 2026 PP 20/2026 explainer) [P]: https://pajak.go.id/sites/default/files/2026-06/Mudah%20Mengerti%20Perubahan%20Pengaturan%20PPh%20Final%200,5%25%20Sesuai%20PP%20Nomor%2020%20Tahun%202026%20tentang%20perubahan%20atas%20PP%20Nomor%2055%20Tahun%202022%20tentang%20Penyesuaian%20Pengaturan%20di%20Bidang%20Pajak%20Penghasilan.pdf
  - JDIH Kemenkeu links only PMK 10/2025 and PMK 105/2025 (DTP) as related: https://jdih.kemenkeu.go.id/dok/pmk-168-tahun-2023/view
  - No TER change for 2025 or 2026.

## 4. Pasal 17 brackets and rounding: **CORRECT**
- **Brackets:**
  - 5% up to 60M
  - 15% from 60M to 250M
  - 25% from 250M to 500M
  - 30% from 500M to 5B
  - 35% above 5B
- **Sources:**
  - [P] DJP book Tabel 6.1 (link in section 3).
  - [S] mixwork tracker 2026 lists them as unchanged under UU 7/2021: https://www.mixwork.co/indonesia-employment-law-tracker
- **Rounding:** PKP is rounded down to whole thousands. Source [P]: PMK 168/2023 Pasal 8(4), "dibulatkan ke bawah hingga ribuan rupiah penuh", and Lampiran angka 3.
- No UU PPh rate change found for 2025–2026.

## 5. Biaya jabatan: **CORRECT**
- **Value:** 5% of gross, capped at Rp6,000,000 a year or Rp500,000 a month.
- **Source:** [P] PMK 168/2023 Pasal 10(2), verbatim: "5% … paling banyak Rp6.000.000,00 … setahun atau paling banyak Rp500.000,00 … sebulan".
- **Other provisions in the same article:**
  - Pasal 10(3): with more than one employer, biaya jabatan is computed separately per employer.
  - Pasal 10(1)b: employee JHT and JP contributions paid via the employer are deductible in the annual (December) calculation.

## 6. BPJS Ketenagakerjaan rates: **CORRECT** base rates; discounts not modelled
- **Base rates:**
  - JHT: 3.7% employer + 2% employee
  - JKK by risk class, employer-paid: 0.24 / 0.54 / 0.89 / 1.27 / 1.74%
  - JKM: 0.30% employer
  - JP: 2% employer + 1% employee
- **Source:** [P] BPJS Ketenagakerjaan article dated 17 Dec 2025: https://www.bpjsketenagakerjaan.go.id/artikel/18913/artikel-berapa-besaran-iuran-jht,-jkk,-jkm,-jp-dan-jkp
- **JKP rekomposisi:**
  - PP 6/2025 (signed and in force 7 Feb 2025) amends Pasal 11 of PP 37/2021 [P]: https://jdih.kemnaker.go.id/asset/data_puu/2025pp006.pdf
  - JKP contribution becomes **0.36%**: 0.22% paid by the central government plus 0.14% re-allocated from JKK. JKM is no longer re-allocated; under PP 37/2021 it had contributed 0.10%.
  - After rekomposisi the JKK *line* is 0.10 / 0.40 / 0.75 / 1.13 / 1.60%.
  - The JKP wage base is capped at Rp5,000,000.
  - **This is a re-allocation of what the employer already pays, not a new or reduced charge.** BPJS states "JKP: Tidak dikenakan tambahan iuran" (BPJS FAQ [P]: https://www.bpjsketenagakerjaan.go.id/search.html). Its worked example also shows 0.14% of wage "rekomposisi iuran JKK" funding JKP out of the 0.24%.
  - So the employer's total cost stays at the base JKK and JKM rates, and the library is right to keep 0.24–1.74% and 0.30%.
  - **UNVERIFIED nuance:** BPJS invoices may show JKK and JKP lines separately. I found no DJP ruling on whether the 0.14% JKP slice counts as "iuran JKK" for the PPh 21 gross. Common practice uses the full JKK rate.
- **Temporary discounts, PU (wage-earner) participants:**
  - **PP 7/2025** cuts JKK by 50% for labour-intensive industries in 6 sectors: food/beverage/tobacco, textiles and apparel, leather, footwear, children's toys, furniture.
    - Period: Feb–Jul 2025.
    - Discounted rates: 0.120 / 0.270 / 0.445 / 0.635 / 0.870%.
    - Sources [P]: https://www.bpjsketenagakerjaan.go.id/assets/uploads/peraturan/PP_Nomor_7_Tahun_2025.pdf and https://peraturan.bpk.go.id/Details/314624/pp-no-7-tahun-2025, with rates also in the BPJS news item https://www.bpjsketenagakerjaan.go.id/berita/29366/Optimalkan-Perlindungan-Pekerja,-Pemerintah-Terbitkan-PP-JKP-dan-JKK-BPJS-Ketenagakerjaan
  - **PP 36/2025** (set 4 Sep 2025) extends the discount, new Pasal 10A, "sampai dengan Iuran JKK bulan Januari 2026" [P]: https://jdih.kemnaker.go.id/peraturan/detail/2720 (PDF: https://peraturan.go.id/files/pp-no-36-tahun-2025.pdf). The BPJS article above notes the exception runs "mulai Februari 2025 hingga Januari 2026".
  - **After Jan 2026:** I found no regulation extending the PU JKK discount into Feb–Dec 2026. A secondary source says it ended with January 2026 [S]: https://www.ahmadweb.com/iuran-bpjs-ketenagakerjaan/. Status: **UNVERIFIED that no extension exists**. No primary source confirms the end.
  - **PP 50/2025** (22 Dec 2025) gives a 50% JKK+JKM discount only to **BPU** (non-wage) participants [P]: https://www.peraturan.go.id/files/pp-no-50-tahun-2025.pdf and https://www.bpjsketenagakerjaan.go.id/artikel/18931/artikel--diskon-50-persen-iuran-bpjs-ketenagakerjaan-ini-dia-syaratnya.bpjs. It does not affect employee payroll. A revision is planned before Jan 2027 [S, DDTC link in section 1].
  - No change to JHT, JKM or JP percentages in 2025–2026 was found.
- **Library action:**
  - Add an optional `jkk_discount` or override for eligible sectors for iuran months Feb 2025–Jan 2026.
  - Document that the JKP rekomposisi does not change employer cost.

## 7. JP wage cap: **OUTDATED / WRONG**
| Effective from | Cap (Rp/month) | Source |
|---|---|---|
| Jul 2015 | 7,000,000 | [S] Fuji Staff table https://fujistaff.co.id/en/blog/detail/batasan-premi-maksimal-jaminan-pensiun |
| Mar 2016 | 7,335,300 | [S] same |
| Mar 2017 | 7,703,500 | [S] same |
| Mar 2018 | 8,094,000 | [S] same |
| Mar 2019 | 8,512,400 | [S] same |
| Mar 2020 | 8,939,700 | [S] same |
| Mar 2021 | 8,754,600 (a **decrease**, after negative 2020 GDP growth) | [S] same; [S] copy of BPJS 2021 letter https://fr.scribd.com/document/495768581/SURAT-PEMBERITAHUAN-BATAS-UPAH-MAKSIMAL-JP-THN-2021 |
| Mar 2022 | 9,077,600 | [S] Fuji Staff; [S] https://id.scribd.com/document/878177426/Perubahan-Batasan-Upah-dan-Manfaat-Jaminan-Pensiun-Mar-2022 |
| Mar 2023 | 9,559,600 | [P] BPJS FAQ (search-result text): "terhitung sejak bulan Maret 2023 ditetapkan sebesar Rp.9.559.600" https://www.bpjsketenagakerjaan.go.id/search.html |
| Mar 2024 | 10,042,300 | [S] copy of BPJS letter B/213/022024 https://www.ptgasi.co.id/wp-content/uploads/2024/02/B-213-022024-Batasan-Besaran-Upah-Program-Jaminan-Pensiun-Tahun-2024.pdf; [S] Kumparan https://kumparan.com/berita-bisnis/batas-upah-jaminan-pensiun-bpjamsostek-2024-ini-ketentuan-terbarunya-22IsCRbgdHF |
| Mar 2025 | 10,547,400 | [S] copy of BPJS letter B/6517/032025 https://id.scribd.com/document/849015734/B-6517-032025-SOS-BATASAN-UPAH-JP-2025. The BPJS site's own article says "Rp 10.547.000", which looks like a typo [P, link in section 6]. |
| **Mar 2026** | **11,086,300** | See the sources below the table |

**Sources for the Mar 2026 cap:**
- [S] copies of BPJS letters on Scribd:
  - B/962/022026: https://id.scribd.com/document/1011142260/B-962-022026-Sosialisasi-Ketentuan-Batasan-Upah-Jaminan-Pensiun-Tahun-2026
  - B/954/022026: https://id.scribd.com/document/1036484080/b-954-022026-Ketentuan-Batas-Upah-Dan-Manfaat-Jp-2026
- [S] Radar Semarang, 17 Mar 2026, quoting the BPJS Semarang Pemuda branch head: https://radarsemarang.jawapos.com/semarang/2603170039/optimalkan-perlindungan-pekerja-bpjs-ketenagakerjaan-sosialisasikan-batasan-upah-jp
- [S] Kumparan: https://kumparan.com/berita-bisnis/aturan-baru-bpjs-ketenagakerjaan-2026-cek-batas-maksimal-upah-28IQNPoLgbR
- [S] Kencana Consulting (formula): https://kencanaconsulting.com/blog/ketentuan-jaminan-pensiun-2026-bpjs-ketenagakerjaan-jasa-perpajakan-jasa-pembukuan

**Notes:**
- Legal basis: PP 45/2015 Pasal 29(3). The cap is indexed each year by the previous year's GDP growth and takes effect for March iuran.
- Arithmetic check:
  - 10,547,400 × 1.0511 = 11,086,372, rounded down to 11,086,300.
  - 9,559,600 × 1.0505 ≈ 10,042,360, rounded down to 10,042,300.
  - 10,042,300 × 1.0503 ≈ 10,547,427, rounded down to 10,547,400.
- **The 2026 letter is not published on bpjsketenagakerjaan.go.id.** Its existence is confirmed only through letter copies and a BPJS official quoted in the press. Treat the value as reliable but secondary-sourced.
- **Library bugs:**
  1. Mar 2016–Feb 2024 resolves to 7,000,000. Use the table above.
  2. There is no Mar 2026 entry. Jan–Feb 2026 stays at 10,547,400.
- If the library currently falls back to 10,547,400 for Mar–Dec 2026, JP is understated by up to Rp538,900 × 3% = Rp16,167 per month for each employee earning ≥ 11,086,300.

## 8. BPJS Kesehatan PPU: **CORRECT**, with one gap
- **Value:**
  - Contribution: 5% of wage, 4% employer + 1% employee.
  - Cap: Rp12,000,000.
  - Floor: UMP, or UMK where one is set.
- **Sources:**
  - [P] Perpres 59/2024 Pasal 32(1)–(3): https://peraturan.bpk.go.id/Download/344279/Perpres%20Nomor%2059%20Tahun%202024.pdf
  - [P] BPJS Kesehatan guide, "5% … 4% (empat persen)…": https://web.bpjs-kesehatan.go.id/uploads/information/4bd28c6ea8f022040f6eb93cfcd6e723.pdf
  - [S] CNBC Indonesia, 24 Oct 2026: tariffs "masih mengacu pada Perpres Nomor 59 Tahun 2024", PPU 4% + 1%: https://www.cnbcindonesia.com/lifestyle/20261024005853-33-779069/cek-iuran-bpjs-kesehatan-per-24-oktober-21-layanan-ini-tak-ditanggung
- **Gap:**
  - Perpres 59/2024 Pasal 32(4)–(5): **the UMP/UMK floor does not apply to PPU at micro and small enterprises**. Their floor is to be set after an actuarial study. The library's floor rule needs an exemption flag.
  - Also missing: an optional extra 1% per additional family member (4th child onward, parents, in-laws), paid by the employee [S, CNBC above].
- **KRIS and new Perpres:**
  - The new JKN Perpres (KRIS, ID-DRG, referral reform) was still at the State Secretariat in June 2026 [S]: https://mediaasuransinews.co.id/ekonomi-bisnis/makroekonomi/perpres-jkn-baru-segera-terbit-pemerintah-siapkan-reformasi-besar-sistem-kesehatan-ri/
  - Media in Aug–Oct 2026 report contributions unchanged [S]: https://tribratanews.polri.go.id/article/pemerintah-hapus-kelas-1-2-3-bpjs-kesehatan-beralih-ke-kris-mulai-agustus-2026, plus the CNBC article above.
  - **No new PPU rate or cap in 2025–2026 found.** Whether a new JKN Perpres was signed between late Oct and 14 Nov 2026 is **UNVERIFIED**.

## 9. PPh 21 DTP (not modelled by the library)

**2025: PMK 10/2025** (promulgated 4 Feb 2025; tax periods Jan–Dec 2025)
- Employer sectors:
  - footwear (alas kaki)
  - textiles and apparel (tekstil dan pakaian jadi)
  - furniture (furnitur)
  - leather and leather goods (kulit dan barang dari kulit)
  - The employer's main KLU must be in Lampiran A.
- Source [P]: https://www.pajak.go.id/id/artikel/pmk-102025-pph-pasal-21-dtp-stimulus-untuk-industri-padat-karya
- **PMK 72/2025** (28 Oct 2025) adds **tourism** for Oct–Dec 2025 [P]: https://www.pajak.go.id/sites/default/files/2025-11/PMK%2072%20Tahun%202025%20Perluasan%20PPh%2021%20DTP.pdf and https://jdih.kemenkeu.go.id/dok/pmk-72-tahun-2025/summary

**2026: PMK 105/2025** (tax periods Jan–Dec 2026) [P]: https://fiskal.kemenkeu.go.id/files/peraturan/file/1770017671_pmk_105_tahun_2025.pdf and https://www.pajak.go.id/id/artikel/resmi-pph-21-dtp-2026-melalui-pmk-1052025-strategi-pemerintah-jaga-daya-beli-dan
- **Employer (Pasal 3):**
  - Business in footwear, textiles and apparel, furniture, leather and leather goods, or **tourism**.
  - Main KLU listed in Lampiran A, as recorded in DJP's database on 1 Jan 2026 (or at registration if later).
- **Permanent employee (Pasal 4(2)):**
  - Has an NPWP and/or a NIK integrated with DJP.
  - Fixed and regular gross income ≤ Rp10,000,000 in the **January 2026 tax period**, or in the first month of work for 2026 hires.
  - Receives no other PPh 21 DTP.
  - Eligibility is fixed at January, so a later raise above 10M keeps DTP for the year [S, DDTC]: https://news.ddtc.co.id/berita/nasional/1816424/gaji-naik-di-atas-rp10-juta-pph-pasal-21-dtp-tetap-bisa-dinikmati
- **Non-permanent employee (Pasal 4(3)):**
  - Average daily wage ≤ Rp500,000, or monthly wage ≤ Rp10,000,000.
  - Has an NPWP/NIK.
- **Scope:** DTP covers PPh 21 on **all gross income in 2026**, including irregular items. Income taxed with final PPh is excluded.

**Mechanics (PMK 105/2025 Pasal 5):**
- The DTP amount must be **paid in cash to the employee** when wages are paid, including where the employer gives a tax allowance or bears the tax (gross-up).
- The cash DTP payment is **not taxable income**.
- A bukti potong must be issued that shows the incentive.
- If the year-end recalculation shows DTP above the annual tax due, the excess is not refunded to the employee.
- An overpayment arising from DTP in SPT Masa cannot be refunded or carried forward.

**2027 (not yet law):** the government announced DTP for **all sectors** for workers earning ≤ Rp10M a month. The PMK is expected before 1 Jan 2027 [S, DDTC 26 Oct 2026; Kontan]: https://nasional.kontan.co.id/news/pemerintah-perluas-insentif-pajak-13-juta-pekerja-akan-bebas-pph-pada-2027

**How a payroll system should handle DTP:**
1. Compute PPh 21 normally (TER, or the December annual calculation).
2. Determine eligibility by year:
   - employer KLU plus a sector flag, checked against the regulation's date;
   - employee type plus NPWP/NIK status;
   - the January (or first-month) fixed regular gross ≤ 10M test, stored as a yearly snapshot.
3. If eligible, set `pph21_dtp = pph21_due`. Net pay = gross − deductions (no PPh deduction), and the DTP amount is shown as cash or a benefit line that is *excluded* from taxable gross.
4. Report the DTP in the bukti potong (BPMP/BPA1) and SPT Masa. Withheld tax payable becomes 0 for DTP employees.
5. In December, apply the no-refund rule to DTP excess.
6. Keep the rules date-versioned, because each year's PMK differs.

`gajian` could expose a `dtp: boolean` input and return `pph21_dtp`. Eligibility should stay in the HRIS.

## 10. Employer-paid JKK, JKM and BPJS Kesehatan in the PPh 21 gross: **CORRECT**
- **Source:** [P] PMK 168/2023 Pasal 5 ayat (3):
  - huruf d: "pembayaran iuran jaminan kecelakaan kerja dan iuran jaminan kematian … yang dibayarkan oleh pemberi kerja"
  - huruf e: "pembayaran iuran jaminan pemeliharaan kesehatan … yang dibayarkan oleh pemberi kerja"
  - huruf f: health, accident and life insurance premiums paid by the employer are also included.
- PMK 168 is unamended (see section 3).
- **Not** included: employer JHT and JP contributions.
- Deductible in the annual calculation: only employee JHT and JP contributions (Pasal 10(1)b). The employee's 1% BPJS Kesehatan is **not** deductible.

## 11. Other changes Jan 2025 – Nov 2026 relevant to payroll
- **Coretax:**
  - PMK 81/2024 (Coretax) applies from 1 Jan 2025 [P status]: https://peraturan.bpk.go.id/Details/306614/pmk-no-
  - Bukti potong types are BPMP (monthly, permanent employees), BP21 (others) and BPA1 (annual). Reporting follows PER-11/PJ/2025 [P]: https://pajak.go.id/sites/default/files/2026-01/Membuat%20Bukti%20Pemotongan%20PPh%20Pasal%2021%20Masa%20Pajak%20Terakhir%20bagi%20Instansi%20Pemerintah%20v20260105.pdf
  - **PER-12/PJ/2026** applies from **1 Oct 2026**. Corrections to SPT for 2025-onward periods use a "fully replace" scheme instead of a delta [P]: https://www.pajak.go.id/id/berita/pembetulan-spt-di-coretax-kini-pakai-skema-fully-replace-djp-dan-pajakku-edukasi-1054 and https://stats.pajak.go.id/index.php/id/artikel/goodbye-skema-delta-coretax-kini-terapkan-skema-replace-mulai-1-oktober-2026-12pj2026
  - These change export formats only, not the tax calculation.
- **NIK as NPWP and the non-NPWP surcharge:**
  - UU PPh Pasal 21(5a) (120% of the normal rate without an NPWP) is still law.
  - DJP has said a bukti potong cannot be generated in Coretax without a valid NIK. In practice the surcharge is not applied; the NIK is used as the NPWP [S, DDTCNews]: https://news.ddtc.co.id/berita/nasional/1800499/kring-pajak-tegaskan-tarif-pph-21-lebih-tinggi-20-persen-masih-berlaku
  - The library should collect the NIK. Do not model the 20% surcharge as the default.
- **THR 2026:** SE Menaker M/3/HK.04.00/III/2026. THR is paid in full, not in instalments, and at the latest 7 days before the holiday [P]: https://kemnaker.go.id/news/detail/menaker-thr-tak-bisa-dicicil-wajib-dibayar-penuh. Tax treatment: THR is irregular income under Pasal 5(3)b and goes through monthly TER on that month's gross.
- **Minimum wage 2026:**
  - PP 49/2025 (second amendment of PP 36/2021; alpha 0.5–0.9) [P]: https://jdih.kemnaker.go.id/peraturan/detail/2802/peraturan-pemerintah-nomor-49-tahun-2025
  - UMP DKI 2026: Rp5,729,876 [P]: https://www.jakarta.go.id/siaran-pers/6328-SP-HMS-12-2025
  - This feeds the BPJS Kesehatan floor and the 2026 DTP tests.
- **UU 27/2026 on Labour Protection:**
  - In force 28 Oct 2026. It revokes UU 13/2003 and the labour part of UU 6/2023 [P]: https://jdih.kemnaker.go.id/peraturan/detail/3126/undang-undang-nomor-27-tahun-2026
  - Reported changes [S, Bisnis/Kompas]:
    - severance: the 0.5× multiplier is removed and a severance reserve fund is mandatory
    - PKWT contracts limited to 4 years in total
    - the minimum wage will be based on KHL (from 2027)
  - Links: https://ekonomi.bisnis.com/read/20261110/12/2019788/poin-poin-penting-uu-pelindungan-ketenagakerjaan-cuti-upah-hingga-pesangon and https://nasional.kompas.com/read/2026/11/08/11140711/poin-penting-uu-pelindungan-ketenagakerjaan-ump-dari-kebutuhan-hidup-layak
  - No BPJS or PPh 21 rate change in it was found. Severance calculators must be revised; I did not verify the article text.
- **Not changed in 2025–2026 (verified above):** PTKP, TER, Pasal 17, biaya jabatan, BPJS percentages, the BPJS Kesehatan cap.

## Unverified / open
1. Whether any PU JKK discount exists after Jan 2026. No regulation was found; only a secondary source says it ended.
2. Whether a new JKN Perpres was signed between 24 Oct and 14 Nov 2026.
3. The official 2026 JP letter on bpjsketenagakerjaan.go.id. Only letter copies on Scribd and a branch head's press quote were found.
4. How DJP treats the 0.14% JKP rekomposisi slice of JKK in the PPh 21 gross.
5. The 2016–2022 JP caps come from secondary compilations, but they are consistent with each other and with the GDP indexation formula.
