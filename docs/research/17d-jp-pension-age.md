# JP and pension age (usia pensiun): when JP stops, and what continues

Checked 24 Nov 2026. Written for Mini HRIS review 6, which found the app still deducts JP from an employee born in 1960.

Tags:
- **[law]** = regulation text that I downloaded and read.
- **[official]** = a BPJS Ketenagakerjaan or Kemnaker page.
- **[practice]** = an HRIS vendor page, news, or a blog.

Local copies of the law (all in `C:/Users/LEGION/Documents/mini-hris-notes/law/`):
- `pp45_2015.pdf` / `.txt`: PP 45/2015 from peraturan.bpk.go.id, converted with `/mingw64/bin/pdftotext -layout`.
- `permenaker29_2015_bn.pdf` / `permenaker29_2015.txt`: Permenaker 29/2015, Berita Negara 2015 No. 1513, from peraturan.go.id. The BPJS copy is a scan with no text layer, so I saved it as `permenaker29_2015.pdf` but did not use it.
- `uu27.txt`: UU 27/2026, which was already there.

**Short answer.** JP stops once the employee reaches the JP pension age. The pension age goes up by one year every three years (59 in 2025-2027, 60 in 2028-2030). In practice the last JP month is the month of the birthday on which the employee reaches that age. There is one exception: an employee who keeps working can choose to defer the benefit. JP contributions then continue, for at most 3 more years. JHT, JKK, JKM and BPJS Kesehatan have no pension-age stop. They continue as long as the person is employed.

Someone born in 1960 reached the JP pension age (56) in 2016. Even with the longest deferral, JP had to stop by 2019. **Mini HRIS must not deduct JP for this employee in any month from 2020 on.**

---

## 1. Pension age by year (PP 45/2015 Pasal 15)

### The text [law][1]

> "Pasal 15
> (1) Untuk pertama kali Usia Pensiun ditetapkan 56 (lima puluh enam) tahun.
> (2) Mulai 1 Januari 2019, Usia Pensiun sebagaimana dimaksud pada ayat (1) menjadi 57 (lima puluh tujuh) tahun.
> (3) Usia Pensiun sebagaimana dimaksud pada ayat (2) selanjutnya bertambah 1 (satu) tahun untuk setiap 3 (tiga) tahun berikutnya sampai mencapai Usia Pensiun 65 (enam puluh lima) tahun.
> (4) Dalam hal Peserta telah memasuki Usia Pensiun tetapi yang bersangkutan tetap dipekerjakan, Peserta dapat memilih untuk menerima Manfaat Pensiun pada saat mencapai Usia Pensiun atau pada saat berhenti bekerja dengan ketentuan paling lama 3 (tiga) tahun setelah Usia Pensiun."

English gloss:
- (1) The pension age starts at 56.
- (2) From 1 January 2019 it is 57.
- (3) After that it rises by 1 year every 3 years, until it reaches 65.
- (4) A participant who reaches pension age but is still employed may choose to receive the benefit at pension age, or when they stop working. The second option can be used for at most 3 years after pension age.

The definition in Pasal 1 angka 15 [law][1]:

> "Usia Pensiun adalah usia saat peserta dapat mulai menerima manfaat pensiun."

Gloss: pension age is the age at which the participant can start receiving the pension benefit. It is a social-security age. It is not the age at which the employment ends.

Permenaker 29/2015 Pasal 6 repeats the same schedule word for word [law][2].

### Formula and table

Formula: `PA(year) = 56` before 2019. From 2019, `PA(year) = min(65, 57 + floor((year − 2019) / 3))`.

| Year | Arithmetic | Pension age |
|---|---|---|
| 2024 | 57 + floor(5/3) = 57 + 1 | **58** |
| 2025 | 57 + floor(6/3) = 57 + 2 | **59** |
| 2026 | 57 + floor(7/3) = 57 + 2 | **59** |
| 2027 | 57 + floor(8/3) = 57 + 2 | **59** |
| 2028 | 57 + floor(9/3) = 57 + 3 | **60** |
| 2029 | 57 + floor(10/3) = 57 + 3 | **60** |
| 2030 | 57 + floor(11/3) = 57 + 3 | **60** |

The steps fall on 2019 (57), 2022 (58), 2025 (59) and 2028 (60). After that come 2031 (61) and so on, up to 2043 (65).

The official sources match:
- BPJS FAQ [official][3]: "Pada bulan Januari Tahun 2022, usia pensiun bertambah menjadi 58 (lima puluh delapan) tahun dan Di Januari tahun 2025 usia pensiun adalah 59 tahun." (In January 2022 the pension age became 58; in January 2025 it is 59.)
- Kemnaker [official][5]: "2019 pensiun 57 Tahun, 2022 menjadi 58 Tahun dan pada Tahun 2025 menjadi 59 Tahun … pada tahun 2043 nantinya usia pensiun 65 tahun."

### Which year's pension age applies to a given person

The test is the person's age compared with the pension age **of the current year**. BPJS says so directly [official][3]:

> "…untuk menerima manfaat Jaminan Pensiun peserta masih harus menunggu sampai dengan Usia peserta sama dengan usia pensiun tahun berjalan."

Gloss: to receive JP, the participant must wait until their age equals the pension age of the current year.

So a person reaches pension age in the first year Y in which (Y − birth year) ≥ PA(Y). I computed this with `research/review6/pa_check.py`:

| Born | Reaches PA in | At age | Latest end of the 3-year deferral |
|---|---|---|---|
| **1960** | **2016** | 56 | 2019 |
| 1964 | 2021 | 57 | 2024 |
| 1965 | 2023 | 58 | 2026 |
| 1966 | 2024 | 58 | 2027 |
| 1967 | 2026 | 59 | 2029 |
| 1968 | 2027 | 59 | 2030 |
| 1969 | 2029 | 60 | 2032 |
| 1970 | 2030 | 60 | 2033 |

**Gap years.** Nobody newly reaches pension age in a step year (2025, 2028, 2031, …).

Example: someone born in 1967 turns 58 in 2025. But the pension age in 2025 is already 59. So they keep paying JP until their birthday month in 2026.

A naive rule such as "stop JP at age 59" gets these people wrong. So does "use the pension age of the birth year + 56". Always compare the age with the pension age of the payroll year.

### Has PP 45/2015 been amended?

**No amendment found.**
- peraturan.go.id lists PP 45/2015 with "Status: Berlaku" (in force) [7].
- The BPK page shows "STATUS PERATURAN: Belum Tersedia" (no status data) [1].
- I searched for "Perubahan atas Peraturan Pemerintah Nomor 45 Tahun 2015" and found only one hit: a regional regulation, Perbup Kapuas 28/2023 [8b]. It says PP 45/2015 was "diubah dengan Peraturan Pemerintah Nomor 49 Tahun 2023".
- That citation is a drafting error. PP 49/2023 is the "Perubahan Kedua Atas Peraturan Pemerintah Nomor 44 Tahun 2015 tentang … Jaminan Kecelakaan Kerja dan Jaminan Kematian". It amends the JKK/JKM regulation, not the JP one [8].

The implementing regulation, Permenaker 29/2015, is also listed as "Status: Berlaku" on jdih.kemnaker.go.id [2b].

---

## 2. Do JP contributions stop at pension age? Which month is the last?

### What the law says

**(a) JP membership ends at pension age** (PP 45/2015 Pasal 3(4)) [law][1]:

> "(4) Kepesertaan Jaminan Pensiun sebagaimana dimaksud pada ayat (1) berakhir pada saat Peserta: a. meninggal dunia; atau b. mencapai Usia Pensiun dan menerima akumulasi Iuran beserta hasil pengembangannya secara sekaligus."

Gloss: JP membership ends when the participant dies, or reaches pension age and takes the lump sum.

**(b) Taking the benefit while still working ends membership** (Permenaker 29/2015 Pasal 18(3)-(5)) [law][2]:

> "(3) Dalam hal Peserta telah memasuki Usia Pensiun tetapi yang bersangkutan tetap dipekerjakan, Peserta dapat memilih untuk menerima Manfaat Pensiun pada saat mencapai Usia Pensiun atau pada saat berhenti bekerja dengan ketentuan paling lama 3 (tiga) tahun setelah Usia Pensiun.
> (4) Peserta sebagaimana dimaksud pada ayat (3) memberitahukan pilihannya kepada BPJS Ketenagakerjaan paling lambat 1 (satu) bulan sebelum memasuki Usia Pensiun.
> (5) Dalam hal Peserta memasuki Usia Pensiun tetapi yang bersangkutan tetap dipekerjakan dan memilih untuk menerima Manfaat Pensiun pada saat mencapai Usia Pensiun sebagaimana dimaksud pada ayat (3), tidak dapat menjadi Peserta lagi."

Gloss:
- (3) The same choice as PP 45 Pasal 15(4).
- (4) The participant must tell BPJS which option they chose **at least 1 month before** reaching pension age.
- (5) If they keep working and take the benefit at pension age, they **can no longer be a participant**. So JP contributions stop.

**(c) The benefit starts on the 1st of the month after pension age** (PP 45/2015 Pasal 19(3); also Permenaker 29/2015 Pasal 19(2)) [law][1][2]:

> "(3) Hak atas Manfaat Pensiun hari tua diperhitungkan mulai tanggal 1 bulan berikutnya setelah Peserta mencapai Usia Pensiun."

Gloss: the right to the old-age pension is counted from the 1st of the month after the participant reaches pension age.

The lump sum, paid when the participant has fewer than 15 contribution years, also follows this timing: "dibayarkan kepada peserta pada tanggal 1 bulan berikutnya setelah Peserta mencapai Usia Pensiun" (PP 45 Pasal 24(2)) [law][1].

**(d) Contributions are monthly** (PP 45/2015 Pasal 28(1)) [law][1]: "Iuran Jaminan Pensiun wajib dibayarkan setiap bulan." So whether JP is owed is decided per month, not per day.

### What BPJS says (official FAQ) [official][3]

> "Dalam hal Peserta telah memasuki Usia Pensiun tetapi yang bersangkutan tetap dipekerjakan, Peserta dapat memilih untuk menerima Manfaat Pensiun pada saat mencapai Usia Pensiun dan berhenti kepesertaan jaminan pensiun atau pada saat berhenti bekerja dengan terus melanjutkan membayar iuran jaminan pensiun dengan ketentuan paling lama 3 (tiga) tahun setelah Usia Pensiun."

Gloss: a participant still employed at pension age either (i) takes the benefit at pension age and **their JP membership stops**, or (ii) takes it when they stop working, and **keeps paying JP contributions**, for at most 3 years after pension age.

> "Bagi peserta yang telah memasuki usia pensiun dapat melanjutkan Kepesertaan Jaminan Pensiun dengan terus membayar iuran paling lama 3 (tiga) tahun setelah usia pensiun."

Gloss: after pension age, JP membership can continue, with contributions, for at most 3 years.

> "Kepesertaan Jaminan Pensiun berakhir apabila tenaga kerja memasuki usia pensiun, meninggal dunia atau mengalami cacat total tetap. Khusus untuk tenaga kerja yang telah masuk usia pensiun, maka akan diberikan waktu maksimal 3 (tiga) tahun setelah masuk usia pensiun."

Gloss: JP membership ends at pension age, death, or total permanent disability. Workers past pension age get at most 3 more years.

BPJS's own news page says the same thing about the choice [official][4].

### Which month is the last JP month?

- **Law: not stated.** PP 45/2015 and Permenaker 29/2015 do not name the last contribution month. I searched both texts for "usia pensiun", "iuran" and "berhenti" and found none.
- **What we can infer [law]:** the benefit starts on the 1st of the month *after* the person reaches pension age (Ps 19(3)). So the birthday month is the last month still covered as an active participant.
- **Practice [practice][11]:** CATAPA says its setting follows "ketentuan pada SIPP BPJS Ketenagakerjaan" (SIPP is BPJS's employer reporting system). By default, the birthday month is the **last** JP month:

  > "Secara default, pengaturan "Hitung premi Jaminan Pensiun pada bulan pensiun" berada pada posisi "Ya", sehingga Jaminan Pensiun akan tetap terhitung sebagai iuran Jaminan Pensiun terakhir pada periode karyawan berulang tahun mencapai usia pensiun.
  > Contoh: Karyawan dengan tanggal lahir 3 Agustus 1967 akan mencapai usia 59 tahun pada Agustus 2026. Pada penggajian periode Agustus 2026, nilai Jaminan Pensiun karyawan tersebut akan tetap dihitung sebagai iuran Jaminan Pensiun terakhir."

  Gloss: by default, JP is still charged as the last JP contribution in the payroll period in which the employee's birthday makes them reach pension age. Example: born 3 Aug 1967, turns 59 in Aug 2026, so Aug 2026 is the last JP month.

  CATAPA lets the customer switch this to "Tidak", which makes the month *before* the birthday month the last one. It also has a per-employee "Bulan Akhir Jaminan Pensiun" (last JP month) field that overrides the rule.

- **Answer:** the last JP month is **the birthday month**. Granularity is the **birth month**, not the exact day: JP is monthly and the benefit starts on the 1st of the next month. So it does not matter whether the birthday falls on the 1st or the 31st. Neither the law nor BPJS gives a day-level rule. I did not find a BPJS page that names the last month explicitly; CATAPA's SIPP-based default is the only explicit source. **Keep it configurable.**

### Registration age limit (Permenaker 29/2015 Pasal 5) [law][2]

> "Pekerja yang didaftarkan oleh Pemberi Kerja mempunyai usia paling banyak 1 (satu) bulan sebelum memasuki Usia Pensiun."

Gloss: a worker the employer registers must be, at most, 1 month short of pension age.

BPJS FAQ [official][3]: "Usia maksimal pendaftaran program Jaminan Pensiun adalah 1 (satu) bulan sebelum usia pensiun yang berlaku." (The maximum age for JP registration is 1 month before the pension age in force.)

---

## 3. Can someone who joins at or near pension age be registered for JP?

- **At or past pension age: no.** Permenaker 29/2015 Pasal 5 (quoted above) sets the limit at 1 month before pension age [law][2]. The 2015 transition rule says the same: workers "yang telah memasuki Usia Pensiun pada saat dokumen pendaftaran diterima" were excluded (Pasal 40(2)a) [law][2].
- **Shortly before pension age: yes.** They can be registered up to 1 month before. They will have far fewer than 15 contribution years.
- **What they get.** A monthly pension needs at least 15 contribution years (PP 45 Ps 19(1): "Masa Iur paling singkat 15 (lima belas) tahun yang setara dengan 180 (seratus delapan puluh) bulan") [law][1]. Anyone with less gets a lump sum: "seluruh akumulasi Iurannya ditambah hasil pengembangannya" (all their contributions plus investment returns; Ps 24(1)) [law][1]. So JP is a pension (defined benefit) with a lump-sum fallback.
- **A late joiner still has the deferral option.** BPJS staff told Bisnis.com that a participant "dapat tetap melanjutkan iuran agar memenuhi masa iur 15 tahun" (can keep contributing to reach the 15 years) [official][20]. Even so, the 3-year cap after pension age still applies [3].
- **PP 45/2015 Pasal 6 is not an age rule.** The brief guessed it might be. It says that if a worker is not registered, the employer must pay the pension benefit itself [law][1]. The phrase "belum mencapai Usia Pensiun" (not yet reached pension age) appears only in the Elucidation to Pasal 10(3), which defines "sementara tidak bekerja" (temporarily not working) [law][1].

**For the 1960 employee:** if they joined the company after 2016, they could never have been registered for JP. If they were registered earlier, JP had to stop by 2016, or by 2019 at the latest with deferral.

---

## 4. JHT, JKK, JKM and BPJS Kesehatan after pension age

- **JHT continues while the person works.** BPJS FAQ [official][3]:
  > "Usia Pensiun Pada Program Jaminan Hari Tua (JHT) adalah 56 tahun. … peserta yang telah memasuki usia 56 tahun dapat mengambil manfaat JHT nya dan apabila peserta masih terus bekerja maka terus melanjutkan kepesertaan program JHT dan JP nya."

  Gloss: the JHT pension age is 56. At 56 a participant may claim JHT. If they keep working, their JHT membership (and JP, within the JP rules above) continues.

  > "Bagi tenaga kerja yang memasuki usia pensiun, diberikan pilihan untuk melanjutkan kepesertaannya dan melakukan klaim manfaat JHT saat benar-benar tidak bekerja lagi, atau melakukan klaim manfaat JHT pada usia 56 tahun dan kemudian melakukan klaim JHT kembali ketika berhenti kerja setelah usia pensiun."

  Gloss: they may claim JHT when they really stop working, or claim at 56 and claim again when they stop. Either way, JHT contributions continue while employed. No age cap was found.
- **JKK and JKM: no age stop found for wage earners.** I did not download PP 44/2015 or its amendments (PP 82/2019, PP 49/2023), so this is not checked against the full text. The only age limit I found was for *non-wage* (BPU) registration: "pekerja dengan usia belum mencapai 65 (enam puluh lima tahun) dapat mendaftar sebagai peserta Bukan Penerima Upah", citing Permenaker 1/2025, as reported in a UNS law journal [practice][18]. That limit does not apply to employees (PU). A blog also says "kepesertaan JHT, JKK, dan JKM tidak berhenti otomatis di usia 56 tahun — hanya iuran Jaminan Pensiun (JP) yang berhenti" (only JP stops) [practice][19]. Its other details are unreliable: it cites PP 45/2015 for JHT. Treat this as consistent with the rest, not as proof.
- **BPJS Kesehatan continues, with no age limit.** Perpres 82/2018 Pasal 6(1): "Setiap penduduk Indonesia wajib ikut serta dalam program Jaminan Kesehatan." (Every Indonesian resident must take part in the health insurance programme.) Contributions for wage earners (PPU) are "dibayar oleh Pemberi Kerja dan Pekerja" (paid by employer and worker) [law][9]. Perpres 59/2024 keeps Pasal 6(1) as it was [9b]. There is no pension-age carve-out for employees who are still working.
- **JKP (job-loss insurance).** Not researched in depth. Note that JKP is funded by recomposing the other contributions, not by a payslip line (UU 27/2026 Ps 160) [10]. A Talenta blog says people who leave because of "pensiun" do not get JKP benefits [practice][14].

---

## 5. Does UU 27/2026 change any of this?

**No.** I searched `uu27.txt` for "pensiun" (16 hits) and for "jaminan sosial". The relevant articles [law][10]:
- **Pasal 155(2)-(4):** "Pemberi Kerja wajib mengikutsertakan Pekerja/Buruh yang dipekerjakan dalam program jaminan sosial sesuai dengan ketentuan peraturan perundang-undangan." The programmes listed include "e. jaminan pensiun". Ayat (4) adds: "dilaksanakan sesuai dengan ketentuan peraturan perundang-undangan."
  - Gloss: the employer must enrol its workers in social security, including JP, *according to the existing regulations*. So PP 45/2015 and Permenaker 29/2015 still govern the age rules.
- **Pasal 229(c):** a worker "mencapai usia pensiun sesuai dengan Perjanjian Kerja, Peraturan Perusahaan, atau Perjanjian Kerja Bersama" (reaches the pension age set in the contract or company rules) is one reason the employment ends.
- **Pasal 231(n):** "Pekerja/Buruh memasuki usia pensiun" is a reason for dismissal (PHK).
- **Pasal 247:** PHK for pension age gives 2× severance (pesangon) + 1× long-service pay (UPMK) + compensation for other rights (uang penggantian hak).
- **Pasal 248:** contributions to an employer-paid private pension fund (dana pensiun) may count toward that severance. Ayat (5) says pension benefits do not remove the worker's right to mandatory JHT.

UU 27/2026 does not set a JP pension age, change the 3-year deferral, or change JP contributions.

Like the old law, it keeps two different "pension ages" apart:
- the **company pension age**, set in the contract (PK), company rules (PP) or collective agreement (PKB); and
- the **JP pension age** in PP 45/2015.

Kemnaker says the same [official][6]: "Usia pensiun dalam PP No. 45 Tahun 2015 dimaknai sebagai usia saat peserta mulai dapat menerima manfaat jaminan pensiun, bukan usia berhenti bekerja dari perusahaan…" (the PP 45 pension age is the age at which the participant can start receiving JP, not the age at which they leave the company).

---

## 6. How HRIS products handle it

| Product | JP age handling found | Source |
|---|---|---|
| **CATAPA** | **Automatic, using date of birth.** A company setting, "Hitung premi Jaminan Pensiun pada bulan pensiun" (charge JP in the pension month), defaults to **Ya** (the birthday month is the last JP month). A per-employee "Bulan Akhir Jaminan Pensiun" field overrides it: "Pengaturan ini hanya berlaku untuk karyawan yang Bulan Akhir Jaminan Pensiun kosong… Jika field tersebut sudah diisi, sistem akan mengikuti nilai yang tercantum." (The setting applies only when that field is empty; otherwise the field wins.) The page was published 04-09-2026. | [practice][11] |
| **Talenta (Mekari)** | **No JP age cut-off found.** Per employee it has "Jaminan Pensiun Cost" (By Company / By Employee / **Not Paid** / Default) and a "Jaminan Pensiun Date" (start date only): "Tanggal dimulainya perhitungan Jaminan Pensiun bagi karyawan". Separately, its ESS settings have a "Retirement Age" field, "pengaturan untuk menetapkan usia maksimal karyawan saat pensiun" (the maximum age at which an employee retires), which drives reminder emails 365 and 180 days before. I found no link between that field and JP. So in Talenta, stopping JP appears to be a manual switch to "Not Paid". | [practice][12][13] |
| **Gadjian** | **Not found.** Its feature and blog pages describe automatic JKK/JKM/JHT/JP calculation and the JP wage cap (Rp11,086,300 from March 2026). I found no setting for a JP age limit. | [practice][15] |
| **LinovHR** | **Not found.** Its blog only explains pension ages. | [practice][16] |
| **GajiHub** | **Not found.** Its BPJS page says it calculates JHT, JKK, JKM and JP "sesuai program yang diikuti perusahaan Anda" (for whichever programmes the company joins). Its blog says it can monitor employees' pension ages. No JP age-limit setting found. | [practice][17] |

All of the "not found" rows come from web search of public pages only. I did not log in to any product, so the product may still have such a setting.

---

## What this means for Mini HRIS

### 1. Pension age function (pure, tested)
```
pension_age(year) = 56                                   if year < 2019
                  = min(65, 57 + floor((year - 2019)/3)) otherwise
```
Expected values: 2024 → 58; 2025, 2026, 2027 → 59; 2028, 2029, 2030 → 60.

### 2. The month the employee reaches pension age (PA month)
Use the first year Y ≥ birth year in which `Y − birth_year ≥ pension_age(Y)`. The PA month is `(Y, birth_month)`. Use the birth **month** only; ignore the day.

Test cases:
- born 1960-xx → PA month = xx/2016;
- born 1966-12 → 12/2024;
- born 1967-01 → 01/2026 (not 2025: that is the gap year);
- born 1967-08-03 → 08/2026 (CATAPA's example);
- born 1969-05 → 05/2029.

### 3. Default rule: JP is due for a payroll month M only if all of these hold
- the employee is JP-registered;
- M ≤ the **last JP month**;
- by default, the last JP month = the PA month (the birthday month, same as the CATAPA/SIPP default).

From the month after, JP employer 2% = 0 and JP employee 1% = 0. Make "include the PA month" a company setting (default Yes). CATAPA offers that toggle because of the SIPP behaviour.

### 4. The employee chooses to defer
Add an effective-dated per-employee choice:
- `jp_option = take_at_pension_age | defer_until_stop_work`
- optional `jp_last_month` override, like CATAPA's "Bulan Akhir Jaminan Pensiun".

If they defer, JP continues until the earlier of:
- the month they stop working (exit date); or
- **the PA month + 36 months**, i.e. 3 years after pension age (PP 45 Ps 15(4); BPJS FAQ "paling lama 3 (tiga) tahun").

Reject any `jp_last_month` later than PA month + 36. The default must be `take_at_pension_age`, because deferring is the employee's choice.

The choice must be reported to BPJS at least 1 month before pension age (Permenaker 29 Ps 18(4)). So:
- show a warning 3 months before the PA month (BPJS itself sends notice 3 months ahead: Permenaker 29 Ps 12(1));
- lock the choice 1 month before.

### 5. Registration
If an employee's join date (or JP start date) is less than 1 month before their PA month, or after it, **JP is never due** (Permenaker 29 Ps 5). Show "Tidak memenuhi syarat JP (usia)" (not eligible for JP: age). This is the case for the 1960 employee.

### 6. What does not change
JHT (3.7% + 2%), JKK, JKM and BPJS Kesehatan (4% + 1%) **continue** regardless of age while the person is employed. Do not stop them at pension age. The PPh 21 treatment does not change either: employer JKK, JKM and Kesehatan are still added to gross. Once JP stops, there is simply no JP 1% to deduct in the December/exit recalculation.

### 7. Keep two ages apart in the data model
- The **company retirement age** (from PK/PP/PKB) drives the end of employment and the Pasal 247 severance.
- The **JP pension age** (from PP 45) drives JP only.

The two must never be merged (Kemnaker [6]; UU 27/2026 Ps 229(c)).

### 8. Payslip
- **In the months JP is charged:** show the JP lines as normal.
- **In the last JP month:** add a note: "Iuran JP terakhir — usia pensiun JP {PA} tercapai {bulan/tahun}" (last JP contribution: JP pension age {PA} reached {month/year}).
- **After that:** do not print JP lines with a zero amount. Print a one-line note instead: "JP tidak dipotong: telah melewati usia pensiun JP (PP 45/2015 Ps 15; Permenaker 29/2015 Ps 18)" (JP not deducted: past JP pension age). Show it on the employer cost summary as well.
- **When deferred:** "JP dilanjutkan atas pilihan karyawan s.d. {bulan akhir}" (JP continued at the employee's choice until {last month}).

### 9. Fixing the 1960 employee
Born 1960 → PA month = birth month 2016. With the longest deferral, JP stops in the birth month of 2019. So JP is **not due in any month in 2020-2026**. Any JP already deducted in Mini HRIS test data for them is wrong. In a real company it would have to be corrected with BPJS (refund or correction through SIPP).

---

## Not found / open points
- No regulation names the exact last JP contribution month, and no BPJS page does either. The birthday-month default comes only from CATAPA's SIPP-based help page [11].
- I could not open a BPJS SIPP manual page on the age cut-off.
- PP 44/2015 (JKK/JKM) and PP 46/2015 (JHT) were not downloaded, so "no age stop" for those programmes rests on the BPJS FAQ and on finding nothing, not on a full-text check.
- I found no JP age-limit setting for Talenta, Gadjian, LinovHR or GajiHub from public pages. I did not log in to any product.
- The BPJS FAQ quotes come from the FAQ text that the search engine indexed (faq-int.bpjsketenagakerjaan.go.id and bpjsketenagakerjaan.go.id/search.html). The pages are dynamic, and my direct extract returned only part of the text.

## Sources
1. PP 45/2015, BPK PDF: https://peraturan.bpk.go.id/Download/28931/PP%20Nomor%2045%20Tahun%202015.pdf (detail page: https://peraturan.bpk.go.id/Details/5613/pp-no-45-tahun-2015). Local copy: `law/pp45_2015.txt`.
2. Permenaker 29/2015 (BN 2015 No. 1513): https://peraturan.go.id/files/bn1513-2015.pdf. Local copy: `law/permenaker29_2015.txt`. BPJS scan: https://www.bpjsketenagakerjaan.go.id/assets/uploads/peraturan/29122015_135819_Permenaker%20Nomor%2029%20Tahun%202015.pdf
   - 2b. Status "Berlaku": https://jdih.kemnaker.go.id/peraturan/detail/1140/peraturan-menteri-nomor-29-tahun-2015
3. BPJS Ketenagakerjaan FAQ: https://faq-int.bpjsketenagakerjaan.go.id/ and https://www.bpjsketenagakerjaan.go.id/search.html
4. BPJS news, "Resmi! Usia Pensiun Pekerja Jadi 59 Tahun…": https://www.bpjsketenagakerjaan.go.id/berita/29274/Resmi!-Usia-Pensiun-Pekerja-Jadi-59-Tahun-untuk-Pencairan-JP-BPJS-Ketenagakerjaan
5. Kemnaker: https://kemnaker.go.id/news/detail/kemnaker-tegaskan-usia-pensiun-pekerja-telah-diatur-dalam-peraturan-perundang-undangan
6. Kemnaker statement reported by detik (10 Jan 2025): https://finance.detik.com/berita-ekonomi-bisnis/d-7727258/jelaskan-usia-pensiun-59-tahun-kemnaker-pastikan-tak-ada-tambahan-iuran
7. peraturan.go.id, PP 45/2015 status: https://www.peraturan.go.id/id/pp-no-45-tahun-2015
8. PP 49/2023 (amends PP 44/2015, not PP 45/2015): https://peraturan.go.id/id/pp-no-49-tahun-2023
   - 8b. Perbup Kapuas 28/2023 with the wrong citation: https://peraturan.bpk.go.id/Download/380712/PERBUP%20NO.%2028%20THN%202023%20TTG%20PPOGRAM%20JAMINAN%20SOSIAL%20KETENAGAKERJAAN%20DI%20DAERAH.pdf
9. Perpres 82/2018: https://www.peraturan.go.id/files/ps82-2018.pdf
   - 9b. Perpres 59/2024: https://ppid-dinkes.jakarta.go.id/upload/content/Perpres_Nomor_59_Tahun_2024.pdf
10. UU 27/2026, local text: `C:/Users/LEGION/Documents/mini-hris-notes/law/uu27.txt` (Ps 155, 160, 229, 231, 247, 248).
11. CATAPA help: https://help.catapa.com/articles/cara-mengatur-perhitungan-premi-jaminan-pensiun-pada-bulan-karyawan-mencapai-usia-pensiun-01a06c02-4958-74ad-b339-8f66ccfcac81
12. Talenta, Employee Payroll Info: https://help-center.talenta.co/hc/id/articles/11159908928793-Bagaimana-Cara-Mengelola-Informasi-Payroll-Karyawan-Employee-Payroll-Info
13. Talenta, ESS settings (Retirement Age): https://help-center.talenta.co/hc/id/articles/9657646377497-Bagaimana-Cara-Mengelola-Pengaturan-Tampilan-ESS-Karyawan
14. Talenta blog (JKP): https://www.talenta.co/blog/apa-itu-jkp-dan-apa-perbedaannya-dengan-jht-bpjs-ketenagakerjaan/
15. Gadjian: https://www.gadjian.com/features/perhitungan-bpjs-karyawan and https://www.gadjian.com/blog/2026/10/05/karyawan-tidak-didaftarkan-bpjs/
16. LinovHR: https://www.linovhr.com/blog/usia-pensiun-karyawan-swasta/
17. GajiHub: https://gajihub.com/bpjs/ and https://gajihub.com/blog/aturan-usia-pensiun/
18. Jurnal Hukum dan Pembangunan Ekonomi 13(1) 2025 (UNS): https://jurnal.uns.ac.id/hpe/article/download/109515/pdf
19. firstjournal.id blog (low reliability): https://firstjournal.id/blog/pekerja-lansia-pra-pensiun-umkm-bpjs-pesangon-batas-usia
20. BPJS news, reprint of a Bisnis.com article: https://www.bpjsketenagakerjaan.go.id/berita/29279/Blak-Blakan-Bos-BPJS-Ketenagakerjaan-Soal-Lonjakan-Batas-Usia-Penerima-Manfaat-Pensiun-
