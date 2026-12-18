---
name: xlsx-export-hunt
description: Second bug hunt of the Excel (xlsx) exports (2026-12-18, PR #16228): the shared writer and its callers; six faults fixed, what read clean, what was opened in LibreOffice
module: xlsx_write
---

## Which area was hunted?
- `includes/fn/xlsx_write.php` and every caller: lists' Export to Excel and Export this view, workflow table download, ERP export and Paraşüt sheets, Orders > Export for Paraşüt, privacy centre inventory, lead sources, carrier scorecard, survey results, walk-in queue, volunteer and application reports, the .xls copy as .xlsx and New spreadsheet.
- The first hunt of the area: `platform/excel-export-hunt.md`.

## What did PR #16228 fix?
- Bytes that are no UTF-8 and U+FFFE / U+FFFF in any cell, heading or sheet name: Excel refused the file, LibreOffice opened it empty (`platform/xlsx-writer-cell-text.md`).
- A text over 32,767 characters outside the lists' export: Excel repaired the file and dropped the cell.
- NAN or INF written as a number cell (`<v>nan</v>`).
- Survey results (`messages_survey_results.php`), Comments sheet: Answered was text; now a date-and-time cell (`pg_feedback_report_sheet()` takes `array('date' => 'Y-m-d H:i')`).
- Volunteer report, Weeks sheet: the week's Monday was text; now a date cell (`pg_volunteer_report_sheets()`).
- Tests: `tests/xlsx_write_cells_test.php`.

## What was read clean?
- Formula injection: every writer puts text inline (`t="inlineStr"`), never `<f>`, so `=`, `+`, `-`, `@` stay text in Excel and LibreOffice; the lists' export takes the CSV guard's apostrophe off.
- Amounts: minor units over 100 (`round()` in Export this view, `erp_export_amount()`, lead sources), a workflow table's money over its column's decimals as digits, never cut by `(int)`.
- Dates: Export this view and the lists check the date before typing it; times are the site's wall clock (`date_default_timezone_set(TIMEZONE)` in `init.php`).
- Rows: each export sits behind its screen's gate; the ERP export, the workflow table (5,000) and Export this view are capped, the lists' Export to Excel falls back to CSV when memory is short.
- Left as recorded: the ERP Paraşüt profiles write `d.m.Y` text dates (`erp/parasut-import-sheets.md`).

## What was opened?
- The three writers' files with bad bytes, an over-long text and NAN, before and after the fix, converted by LibreOffice headless: before, empty; after, every row. Not opened in Excel.

Related: docs/memory/workflow/bug-hunt.md
