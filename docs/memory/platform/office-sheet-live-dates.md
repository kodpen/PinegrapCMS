---
name: office-sheet-live-dates
description: Dates and times in the sheet editor's live formulas (#18165): a typed date read as its day count, a result drawn under the Date or a time format, looks' `t`, what stays not known before the save
module: office, office_edit
---

## What was wrong?
- In the File Manager's sheet editor `=B2+1` over a typed `19.10.2026` showed `#VALUE!` until the save, and a formula cell under the Date format a plain number (`2` for 1900-01-02). The saved file was right.
- A formula was not drawn again when the format of a cell it reads changed.

## What does a cell hold before the save?
- `cellHolds()` (`pg_office_view.js`) takes a cell's waiting formats and typed value in their order, as the save applies its list: `listBook()` puts `{typed: value}` among the cell's `sets`. A date typed under Date is a day count and stays one when the format is taken off (drawn `46314`, as saved); a format turns only what is text when it is chosen.
- A date, a date with a time and a time alone are day counts in a date or a time cell, early 1900 and 1904 workbooks included. `1900-02-29` stays text.
- `heldValue()` gives it to the formulas; `numberDrawn()` and the count of text cells a format does not show read it too. After a number format is chosen `setFormat()` draws the sheet's formulas again.

## How is a result drawn?
- `resultDrawn()` asks `momentText()` first: `dateText()` under Date, `timeText()` (twin of `pg_office_xlsx_time()`) under a time format. A typed value in such a cell is drawn the same way (`9:05` as `09:05`).
- `dateText()` looks a day up inside one 400-year round, so a day past the years a JavaScript `Date` holds, or before the year 0, is written as PHP writes it.

## How does the grid know a time format?
- Its look is `n` other with `t`, the kind of `pg_office_xlsx_format_kind()` (time, time_s, hours, hours_s, minutes, minutes_e), from `pg_office_xlsx_number_look()`. Other formats the controls do not offer have no `t`. A number format chosen on the bar takes `t` away (`lookWith()`).

## What is still not known before the save?
- A date or a time the file holds: the preview sends its text without the seconds (a time without its day), so a formula over it is drawn empty with the ƒx mark, also when another format waits on the cell (`#VALUE!` before).
- A file's formula over a text turned into a date keeps the file's result until a cell of the sheet is typed (`liveResults()`).

## Tests
- `tests/office_sheet_number_format_test.php` (`…_formula_result_dates`, `…_typed_reads`, `…_file_reads`, `…_order`: the twins against the PHP functions and a saved book).

Related: docs/memory/platform/office-sheet-formula-view.md, docs/memory/platform/office-sheet-number-text.md, docs/memory/platform/office-sheet-early-1900-dates.md
