---
name: import-cell-reader
description: The one reader of a file's cells (pg_import_cell_date(), _time(), _number()) behind the Data tables' file import and Import Submitted Forms: the site's date order, thousands marks, what each side adds
module: import_cell
---

## Who reads a cell of an imported file?
- `includes/fn/import_cell.php`: `pg_import_cell_date($text)`, `pg_import_cell_time($text)`, `pg_import_cell_number($text, $thousands)`. Before, Data tables and Submitted Forms each had their own (step FD1 of `plans/features-merged.md`).
- Data tables: `ws_wtable_import_date()` and `ws_wtable_import_number()` only call it, so the guess of a new column's type, the rows, a note's table and the change of a text column into a date read alike.
- Submitted Forms: `pg_submitted_form_import_value()` (date, date and time, time) and `pg_submitted_form_import_number()` (a collection's number field), both in `submitted_form_import.php`.
- The formula guard was one already: `pg_csv_formula_unguard()`.
- Products, contacts, key codes, shipping and ERP imports keep their own readers.

## In which order is 05/04/2026 read?
- By the site's date order (Settings, `DATE_FORMAT`) in both imports. Data tables read it day first on every site before: on a month-first site 05/04/2026 came in as 5 April.
- On a month-first site 29.10.2026 is refused, dots too: there is no month 29. A new table's column holding one is guessed text, a date column refuses the cell. It is not read the other way round: in one file 05.10.2026 would then be May and 29.10.2026 October.
- Year first (2026-10-29, 2026/10/29) reads the same on every site; a workbook's own date cells arrive that way, the 1904 count settled by the sheet reader.

## What else does the reader take?
- Dates with `/`, `-`, `,` or `.` between, a 24-hour or a 12-hour time after a space or a T, the zone an export writes after a 12-hour time. "5:00 PM - 6:00 PM" is no time (its second half was dropped).
- A workbook's time without a day arrives as `17:05:00`, an elapsed time of a day or more (`[h]:mm:ss`, an .ods duration) with all its hours, `26:10:03` (`pg_sheet_import_cell_text()`, `sheet_read.php`). Before, a text field kept `1899-12-30 01:59:07`. The product import still reads `pg_sheet_cell_text()`; `pg_import_cell_time()` takes both.
- A form's date field takes a midnight after the date (00:00), a date and time field needs a time.

## Why does a form's number keep 1.234 on a comma site?
- Its export and a workbook's number cell write the stored 1.234 with a point, and the form's import cannot tell such a file from a typed one: a lone point is always the decimal mark (`$thousands` is ''). A Data table's download writes `1.2340` instead (`workspace/workflow-table-round-trip.md`), so there 1.234 is 1234 on a comma site.
- A lone comma before three digits groups thousands on a point site: 1,250 is 1250 in both (a form stored 1.250). Figures with both marks (1.234,50) are read by a form too, where they were refused.
- Dropped as thousands marks: a space, no-break (U+00A0), thin (U+2009) and narrow no-break (U+202F, French systems) spaces, `'` and the typographic `’` a phone types (Swiss figures), as the money reader does. A form refused the last three and a list's `?min=` found nothing. Twin: `typedNumber()` in `pg_form_rules.js`.

## Tests
- `tests/import_cell_test.php` keeps the two old readers and runs them against the new one over some 14,000 dates and times in both date orders, and over the numbers; every difference is named there.

Related: docs/memory/workspace/workflow-table-import.md, docs/memory/ui/submitted-form-import-export.md, docs/memory/workspace/workflow-tables-numbers.md
