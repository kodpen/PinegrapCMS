---
name: erp-fiscal-year-numbers
description: "Yearly document numbers (PGF-2026-0001) follow \"Fiscal year starts on\": the year printed, the counter row that goes on when the start changes in the middle of a year, GİB and continuous numbers"
---

## Which year does a yearly number count in?
- The shape `year` (PGF-2026-0001) counts in the fiscal year the document's date is in and prints the calendar year that fiscal year began in. With a start of 1 April, an invoice of 31 March 2027 is PGF-2026-…, one of 1 April 2027 starts PGF-2027-0001.
- A document dated back into the last fiscal year takes the next number of that year.
- The GİB shape keeps the calendar year of the date, whatever the setting, and a continuous number has no year. A firm on 1 January numbers as before.
- `erp_number_years($style, $date, $start)` alone answers it, through `erp_fiscal_year_of()`. So `erp_next_number()` takes the document's date, not a year: a year alone does not say which side of the start a day is on.

## Which row goes on when the start is changed in the middle of a year?
- The `erp_document_series` row of the calendar year the fiscal year began in; its count is never reset. The year printed is always the row's year, so a number of one row is printed once, whatever the setting was when it was taken.
- 1 January to 1 April, changed in November 2026: row 2026 goes on until 31 March 2027, then row 2027 starts at 1.
- The same change in February 2027, after 50 invoices in 2027: today is now in the year that began in April 2026, so row 2026 goes on after its last number. On 1 April 2027 row 2027 goes on at 51, not at 1: 1 to 50 are printed already.
- Changed back, the same rule holds. No document is renumbered.

## What does "Next invoice number" show?
- The counter of the current fiscal year; a locked box names that year ("2026-27"). A start changed in the same save counts at once: the typed number goes to the row of the year as it is being saved.
- A number typed but not used yet stays in its own year's row too: 148 typed for 2027, then the start moved to April in February 2027, and row 2027 begins at 148 on 1 April. Numbers are skipped, none is repeated.
- Only Site Settings carries a typed number to the new row, because the box and the start are saved together there. A start changed in ERP Settings does not; the box then shows the next number of the new row.

## May an unsent invoice be moved to today?
- Only inside its number's year: the fiscal year for a number in the `year` shape, the calendar year for one in the GİB shape (`erp_edoc_invoice_redate_allowed()`).

Tests: `tests/erp_fiscal_year_numbers_test.php`. Related: docs/memory/erp/erp-fiscal-year-setting.md, docs/memory/erp/erp-document-numbering.md, docs/memory/erp/erp-next-number-typed.md
