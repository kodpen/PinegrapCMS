---
name: erp-bank-statements-hunt-files
description: Bug hunt of bank statement files of several countries (2026-12-28, PR #22500): eight faults in quotes, signs, currency, calendar, digits and rows; what read clean, what was left
---

## Which files of a bank read wrong? (PR #22500)
- A CSV text ending in a backslash, or written over several lines, or holding a stray quote: the amount behind it was lost or the line cut in two. `erp_bank_csv_cells()` splits the lines now, not `str_getcsv()`; a quoted text over several lines is joined by a space.
- A payment taken back in a Money out column (-20.00 among plain debits) was booked as money out: [[erp-bank-statement-money-side]].
- Amounts naming another currency (1.250,00 USD in a TRY account) were taken one to one; refused now: [[erp-bank-statement-letters]].
- Years of another calendar were stored as written, and Arabic, Persian and full-width digits refused: [[erp-bank-statement-dates]].
- 1,23,456.00 was not known as an amount: no column of an Indian statement was found.
- Rows behind the 3000th were left out without a word; the file is refused now.
- An opening row of 0,00 under the heading was taken for the heading: no column was found.

## What changes for a statement taken in before?
- A description that was cut at its line break has its whole text now, so its `line_hash` is another: such a line in a second file overlapping the first is added again.

## What read clean?
- Swiss apostrophes, yen without decimals (the decimal mark is asked, by decision), debits all with a minus, brackets, texts as in MT940, one-line statements, balance down and up the page.
- The till's account number, bank code and SWIFT code in the form, the payment step, the order, the e-mails and the API; an accountant who may only read is refused every POST by `validate_erp_access()`.

## What is left?
- A Currency column of its own is not read (issue #22510).
- Two accounts in one file, one block under the other, are read as one statement. The running balance refuses it where it has a balance column.

Tests: `tests/erp_bank_statement_files_test.php`.

Related: docs/memory/erp/erp-bank-overview.md, docs/memory/erp/erp-bank-statements-hunt.md
