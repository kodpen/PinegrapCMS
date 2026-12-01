---
name: bug-hunt-areas-xlsx-cell-edit
description: Bug hunt of xlsx cells edited in the file window's sheet editor and saved back (2026-12-01): what was fixed, what read clean, what was left
---

## Which area and files?
- A .xlsx opened in the sheet editor of the file window, a cell (number, date, text, formula, empty) edited and saved back to the same file: `includes/fn/office_edit.php`, `includes/fn/office_sheets.php`, the sheet parts of `assets/js/pg_office_view.js` and `office.php`. Started after #12605 (comma decimals, the panel's decimal mark, room for the grid).
- Hunted in PR #12625 `[iş] Bug hunt — xlsx-cell-edit`.

## What was fixed?
- A simple formula typed over with a value, or emptied, stayed in `xl/calcChain.xml`: Excel reports such a file as damaged and repairs it on opening. The entry now leaves the chain, the chain goes when none is left (`office-cell-edit-package.md`).
- A value typed past the sheet's last row or column was missing for pandas and openpyxl's read-only mode: the sheet's `dimension` was not widened.
- `20%` typed into a Number, Money or Percent cell was saved as text, left out of sums; it is 0.2 now, in the grid's twin too.
- A Turkish date with a two-digit year (`19.10.26`) typed into a date cell turned the cell into text; read as 2026 now (00-29 this century).
- Add sheet on an openpyxl or pandas workbook said "The file could not be saved.": the new `<sheet>` used `r:id` without the namespace those files declare per sheet element (`office-sheets.md`).

## What read clean?
- Saved books (LibreOffice- and openpyxl-written) read by openpyxl, its read-only mode and LibreOffice 24: other cells, shared strings, styles, other sheets, inline text with spaces, dates, a formula typed in another sheet, a second save of a saved book.
- Comma decimals in a Turkish panel (#12605), the version check and lock against a file saved meanwhile, the channel's save into a copy, Ctrl+S committing the open cell, sheet rename, delete and move on openpyxl books, the row splice under Excel's `x14ac` row attributes.

## What was left?
- An English panel saves `1,234` as 1.234: a lone comma is always a decimal mark; needs a decision on following the panel's separators (#12629).
