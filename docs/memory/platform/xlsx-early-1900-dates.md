---
name: xlsx-early-1900-dates
description: Dates of January and February 1900 in a .xlsx, read by the product import and the file preview as Excel shows them (#17866); what is not moved, Excel's day 60, what is left
---

## What was wrong?
- Products > Import, the Data tables' import, a channel's bulk product drafts and the file preview read a .xlsx date from 1 January to 28 February 1900 a day early: 1900-01-01 came out as 1899-12-31. The importers' sheet reader was right since #13545.

## Who moves the days now?
- One rule, `pg_sheet_excel_serial()` (`sheet_read.php`). The import calls it in `pg_products_import_xlsx_date($serial, $date1904)`, the preview in `pg_office_xlsx_rows()`, where the number is read from the file.
- Never inside `pg_office_xlsx_date()`: `pg_office_ods_text()` hands it the sheet reader's day counts (.ods, .xls), which are already moved.
- Not moved: a workbook counting from 1904, and a time alone (under one day).

## What is day 60, Excel's 29 February 1900?
- 1900-02-28 in every reader, the same as day 59: the calendar has no such day, and `pg_sheet_excel_serial()` leaves it as it is.

## What is left?
- Products > Import's .xlsx walk does not add the 1,462 days of a 1904 workbook: its dates come out four years early. The preview and the sheet reader add them.
- In the file window's grid, a number from 1 to 59 given a date format is drawn by `dateText()` (`pg_office_view.js`) a day early until the save; the saved sheet shows it right.

## Tests
- `tests/xlsx_early_1900_dates_test.php`: both readers over the same workbook, a 1904 one and an .ods.

Related: docs/memory/platform/sheet-read-dates-numbers.md, docs/memory/platform/product-import-sheets.md, docs/memory/platform/office-xlsx-cell-values.md
