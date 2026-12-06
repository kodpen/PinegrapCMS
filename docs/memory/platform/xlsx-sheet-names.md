---
name: xlsx-sheet-names
description: The sheet names the shared xlsx writer gives (pg_xlsx_sheet_title()): what Excel refuses and how each is changed, PR #13277
module: xlsx_write
---

## Which names does the writer change?
- `pg_xlsx_sheet_title()` (`includes/fn/xlsx_write.php`), used by `pg_xlsx_write_plain()`, `pg_xlsx_write_book()` and `pg_xlsx_write_layout()`: `[ ] * ? / \ :` and control characters become a space; apostrophes at either end are trimmed, before and after the cut to 31 characters; `History` in any case gets ` (1)`; nothing left gives `Sheet1`.
- `pg_xlsx_write_book()` then keeps names apart without case with ` (2)`, ` (3)`.

## Why?
- Excel calls a workbook damaged when a sheet name starts or ends with an apostrophe, is `History` or holds a control character. Before PR #13277 a workflow table named `'26 budget` or an `.xls` sheet saved as a copy downloaded as a file Excel would not open.
- The same names are refused when typed in the Excel editor (`pg_office_sheet_name_error()`, `office-sheets.md`); the writer changes them instead, since its names come from a table, a list or a copied file.

## Where is it pinned?
- `tests/xlsx_sheet_title_test.php`.

Related: docs/memory/platform/list-excel-export.md, docs/memory/platform/office-sheets.md
