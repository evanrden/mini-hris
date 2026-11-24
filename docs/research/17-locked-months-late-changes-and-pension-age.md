# 17. Locked months, late changes, starting mid-year and the JP pension age

Review 6 found five gaps in payroll (late overtime, late leaving dates, mid-year starts, locking
too early, JP after pension age). This page holds the rules for fixing them. Sources: `17b`
(how Talenta, CATAPA, Gadjian, LinovHR and GajiHub do it), `17c` (the law, with quotes) and
`17d` (the JP pension age). Tags: (law) = the regulation's text, (official) = DJP or BPJS
guidance, (practice) = products or practitioners, (ours) = a choice for this app.

## 1. A locked or paid month stays as it was paid

- Products pay late changes in a later run, labelled with the month they belong to (Talenta
  backpay, CATAPA retroactive, Gadjian "adjustment"). CATAPA can also lock attendance once a
  month's payroll is processed. (practice)
- Mini HRIS: inside a locked or paid month, leave, attendance imports and holidays can't change,
  and overtime already paid can't be cancelled. To change a locked month, an admin unlocks it;
  a paid month is corrected with an item in the next month. (ours, built in f498cc8)

## 2. Overtime approved after its month was locked

- PPh 21 is due when the income is paid or falls due, whichever comes first (PMK 168 Ps 19(1)a).
  Overtime paid in November is November's income. (law)
- No rule says when overtime must be paid. It is part of the wage, so it is due on the agreed
  payday (PP 36 Ps 55). Paying it later is late pay: from the 4th day after the payday, the fine is
  5% a day, then +1% a day, up to 50% (PP 36 Ps 61(1)), and the wage itself is still owed
  (Ps 61(2)). (law)
- Mini HRIS: it is paid in the first open month as "Overtime from October 2026", and the payslip
  warns that it was paid after its payday and a Pasal 61 fine may be due. The app doesn't add the
  fine, because it doesn't know the agreed payday. (ours)

## 3. A leaving date entered after its month was locked or paid

- The last tax period is the month the employee stops working (PMK 168 Ps 1 angka 18, Ps 15(1)).
  It doesn't move to the month HR records the exit or pays the settlement. In the Lampiran
  example, someone who stops on 1 September has August as his last tax period. (law)
- Coretax won't accept a BPA1 for a month that already has a BPMP: "Mohon batalkan BPMP terlebih
  dahulu". So the fix is to cancel that month's BPMP, issue the BPA1 for January to the exit
  month and file a corrected SPT Masa (pembetulan). (official, through DDTC)
- An overpaid refund must go back to the employee by the end of the month after the last tax
  period (PMK 168 Ps 21(1)). A late exit has usually missed that already; PMK 168 sets no penalty.
  (law)
- The leave payout stays final tax under PP 68/2009 if it is paid within two calendar years
  (Ps 2(2)). (law)
- Salary paid for days after the leaving date is "kelebihan pembayaran Upah". It may be deducted
  from wages without consent, within the 50% limit (PP 36 Ps 63(4), 65). The law is silent on
  taking it from the leave payout, which isn't a wage. (law)
- CATAPA refuses a leaving date in a processed month until that payroll is undone. For a paid
  month it runs a zero-salary final month. Talenta pays exit items "this period or next period".
  (practice)

**Mini HRIS:**
1. If the exit month is locked but not paid, the page asks an admin to unlock it. (ours)
2. If the exit month is paid, the next open month gets a **settlement payslip** for the leaver:
   - the yearly tax for January to the exit month, worked out as it should have been in the exit
     month, with the difference shown as "PPh 21 correction for September 2026";
   - the unused annual leave payout, with its final tax;
   - no salary and no BPJS.
3. The settlement tells HR to cancel that month's BPMP, issue the BPA1 and correct the SPT Masa.
   The month's BPMP file leaves the person out with the same reason.
4. Salary paid after the leaving date is shown as a warning. It isn't deducted automatically,
   because the leave payout isn't a wage.
5. A leaving date before a later month that was already paid to them is refused, because the
   app can't undo a paid month. (ours)

## 4. A company that starts using Mini HRIS mid-year

- December's yearly tax covers the whole year at the same NPWP. Biaya jabatan is capped at
  500,000 a month worked there (PMK 168 Ps 8(5), 10, 15(1)b). So the months paid before
  Mini HRIS count. (law)
- Income from a previous employer (another NPWP) is added only when the employee brings that
  employer's bukti potong (Lampiran, Tuan D). This is not in this version. (law)
- CATAPA keeps the two cases apart. For the company's own earlier months it takes gross pay,
  employer JKK, JKM and Kesehatan, employee JHT and JP, and PPh 21. A previous employer gets
  only net pay and tax paid. Gadjian's "PPh 21/26 Awal" takes a month range with gross, JHT 2%,
  JP 1% and PPh 21 paid. Talenta's single "Beginning Netto" mixes the two cases. (practice)

**Mini HRIS:** a "tax before Mini HRIS" record per person and year, like Gadjian's:
- the months it covers;
- the tax gross (pay plus employer JKK, JKM and Kesehatan);
- the employee's JHT + JP;
- the PPh 21 withheld.

December and the exit month add it to the payslips here. If months of employment are still
missing, the tax still shows, but no refund is paid: the warning says what to enter. (ours)

## 5. When a month can be locked

- The products allow locking before the month ends: payday on the 25th to 28th, with an
  attendance cut-off around the 20th; attendance after the cut-off goes into the next month.
  (practice)
- Mini HRIS has no attendance cut-off: a month's pay uses that month's attendance (doc 16 §10).
  So a month is locked from the day after its last working day (built in 1e49139). A cut-off
  setting for paydays before the month ends is listed as later work. (ours)

## 6. BPJS in the join month

- Cover starts once the employee is registered and the first contribution is paid (PP 44 Ps 6,
  PP 46 Ps 7, PP 45 Ps 3). There is no daily pro-rating. BPJS Kesehatan bills by the headcount at
  the end of the previous month (Perdir 67/2021). (law/official)
- Mini HRIS: someone who joins after the month's last working day gets no payslip, and so no BPJS,
  that month (built in 1e49139). (ours)

## 7. JP after the pension age

- The pension age is 56, 57 from 2019, then one year more every 3 years, up to 65 (PP 45/2015
  Ps 15(1)-(3)). That gives 58 in 2022-2024, 59 in 2025-2027 and 60 in 2028-2030. (law)
- A participant who takes the pension while still working can't be a participant again
  (Permenaker 29/2015 Ps 18(5)). Someone who keeps working may choose to start the benefit when
  they stop work, at most 3 years after pension age (PP 45 Ps 15(4)). (law)
- Nobody can be registered for JP less than a month before pension age (Permenaker 29 Ps 5).
  (law)
- No regulation names the last contribution month. CATAPA, following the BPJS SIPP system, uses
  the birthday month in the year pension age is reached, by default. (practice)
- JHT, JKK, JKM and BPJS Kesehatan carry on at any age while the person is employed. (official)
- The company retirement age (UU 27/2026 Ps 229) is a separate thing: it ends employment, while
  the JP pension age only ends JP. (law)

**Mini HRIS:**
1. JP is charged up to and including the birthday month of the year the person reaches the JP
   pension age, and not after.
2. An employee who chooses to defer keeps paying JP until they leave, for at most 36 more months:
   a switch on the employee record.
3. Someone who joins less than a month before reaching pension age, or after it, never pays JP.
4. The payslip says why there is no JP line.
