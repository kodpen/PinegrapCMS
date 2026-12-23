---
name: office-sheet-early-1900-dates
description: Dates of January and February 1900 in the sheet editor (#18149): what the grid draws for the numbers 1 to 59, what a typed 1900-01-15 is stored as, day 60, 1904 workbooks
module: office_edit
---

## What was wrong?
- In the File Manager's sheet editor a number from 1 to 59 under the Date format was drawn a day early until the save: 1 as 1899-12-31.
- A date from 1900-01-01 to 1900-02-28 typed into a date cell was stored as text, and Date chosen over such a text left it text.

## How are the first days of 1900 counted now?
- As Excel counts them: 1900-01-01 is 1, 1900-02-28 is 59, 1900-03-01 is 61.
- Drawing: `dateText()` (`pg_office_view.js`) moves 1 to 59 one day on, the rule of `pg_sheet_excel_serial()`.
- Reading a typed date, a text turned by the Date format, and the date the preview sent: `parseDate()` and its PHP twin `pg_office_xlsx_parse_date()` (`office_edit.php`) take one off for those days. Both change together.
- 1899-12-31 has no number and stays text; 1899-12-30 with a time is a time alone (day 0).
- Not moved: a workbook counting from 1904, a value under one day, day 60 and later.

## What is day 60, Excel's 29 February 1900?
- Drawn as 1900-02-28, as the preview and the importers read it; a typed 1900-02-29 is no date and stays text.
- The preview sends only the drawn day, so the grid takes a file's 60 for 59: under General it draws 59 until the save. The save keeps 60.

## Which readers were looked at?
- Cell drawing, the format bar, the text count, typed dates, sorting, filtering, copy and paste go through those two functions or the drawn text. The grid's formulas read a typed date and draw a result through them too; a date cell of the file is not known there until the save (`office-sheet-live-dates.md`).

## What does it need?
- The preview reading these days as Excel does (PR #18089): without it a saved sheet opens a day early.

## Tests
- `tests/office_sheet_number_format_test.php` (both twins against PHP, a saved book), `tests/office_edit_test.php`.

Related: docs/memory/platform/office-sheet-number-text.md, docs/memory/platform/office-cell-edits.md, docs/memory/platform/sheet-read-dates-numbers.md
