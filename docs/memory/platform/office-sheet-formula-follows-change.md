---
name: office-sheet-formula-follows-change
description: Sheet editor formulas after a cell changed without typing (#18414): number format, row or column inserted or deleted, undo, sort; the day counts (row.at) sent for dates and times
module: office
---

## What was wrong?
- In the File Manager's sheet editor a formula over a text that the Date or Number format turned into a value kept its stored result until a cell was typed. After a row or column insert or delete every formula kept its old result, while the save writes them empty with the ƒx mark.

## Which changes reach a formula now?
- `liveResults()` (`pg_office_view.js`) starts from the typed cells and from `turnedCells()`: file texts a waiting number format turned, by `cellHolds()`. A paste, a fill and a clear are typed cells.
- A row or column inserted or deleted: `shiftSheet()` takes the results of all the sheet's formulas out (`rowsUnworked()`) and marks them in `calc`, as `pg_office_xlsx_strip_formula_values()` does on the save. The grid, copy, find, sort and CSV read those rows.
- Undo and Redo build the workbook again from the list, so results come back. A sort or a filter changes no value; the grid drawn after it shows the same results.
- A formula's own text result is never turned by a format, as on the save.
- When the formula script arrives after the first change, the formula cells are drawn again.

## What does the preview send for dates and times?
- `at` in a row: column => the day count the cell of a date or a time holds, as the file writes it (`pg_office_xlsx_rows()`). Its text has no seconds and a time no day. A text reading like a date in a date cell has no `at` and stays not known.
- A linked value or a strict date (`locked` `value`) is not known to the grid's formulas, as the save does not read it.

## What is left?
- After a typed cell or a turned text, a formula that is not simple (VLOOKUP) keeps the file's result in the grid while the save empties it; the status line says those are worked out by a spreadsheet program. The same for the formulas of other sheets.
- Sort and filter order a formula column by the file's results, not by those worked out in the grid.

## Tests
- `tests/office_sheet_formula_view_test.php` (`…_results_leave_after_a_move`, `…_follows_a_turned_text`), `tests/office_sheet_number_format_test.php` (`…_file_day_counts`, against a saved book).

Related: docs/memory/platform/office-sheet-formula-view.md, docs/memory/platform/office-sheet-live-dates.md, docs/memory/platform/office-sheet-change-list.md
