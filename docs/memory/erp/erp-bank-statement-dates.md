---
name: erp-bank-statement-dates
description: Which dates an ERP bank statement may be written in: with separators, 20260923, a month's name long or short in 19 languages; why Croatian names are left out
---

## Which dates are read? (`erp_bank_date()`, PR #21375)
- 23.09.2026, 23/09/2026, 2026-09-23, 20260923, and a month's name, long or short, with or without a dot (23 Sep 2026, 23-Eyl-26, Sept. 23, 2026) in 19 languages (`includes/erp/bank_dates.php`, loaded only for a cell that may be one). Before, a file with the last two was refused at the upload.
- 20260923 is a date only where the row has no other date. Croatian names are left out: listopad is October there and November in Polish and Czech, as which it is read.

- 2026年9月23日 and 2026년 9월 23일; a date or an amount in Arabic, Persian or full-width digits (`erp_bank_plain_cell()`, which leaves every other text as written) (PR #22500).

## What of a year of another calendar? (PR #22500)
- Only 1970 to 2100 is a year of a statement (`erp_bank_year_fits()`). A file dated 1405, 1446, 2569 or 115/09/23 is refused at the upload with the year named; nothing is converted.

## What decides day, month or year first?
- The whole column, and what holds dates with points: [[erp-bank-statement-column-guess]].

Tests: `tests/erp_bank_side_test.php`.

Related: docs/memory/erp/erp-bank-statements.md
