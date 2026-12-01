---
name: office-sheet-decimal-mark
description: The sheet grid draws numbers with the panel's decimal mark (a comma in Turkish) and takes a typed "20,5" as a number at once (#12593); the file always keeps a point
---

## How does the grid draw a number?
- With the panel's decimal mark, `number_decimal` of `pg_office_format_view_strings()` (from `pg_number_separators()`): `27,5` in a Turkish panel, `27.5` in an English one. No thousands grouping under General, as Excel.
- `decimalText()` in `pg_office_view.js` turns a plain number with a point into the mark; a date, a time, words and text cells (`row.tx`) stay as they are.
- It is used for a file's number with no format text (`row.show`, which the server already writes the site's way), a typed number under General, and a formula result worked out in the grid (`formulaDraw()`). A view-only sheet (Quick Look) too when its strings carry the mark.
- The file, the save, a formula's stored text and the editor's opening text keep the point: a cell opened for typing shows `20.5`.

## What does a typed "20,5" do?
- In an empty or number cell under General it is the number 20.5 at once: `numberDrawn()` returns `{text, num}`, drawn `20,5` and right-aligned, and formulas count it. A text cell keeps text, as the save does (`office-cell-edits.md`).
- Before #12593 a typed number under General was drawn as typed and aligned by `isNumber()`, which read "20,5" as text until the file was saved and opened again.

## What is not changed?
- A figure typed inside a formula (`=B2*1,5`) is the plan step SC4 (`plans/sheet-formulas-calculator-steps-3.md`).
- Sort, filter, find and Download as CSV read the stored values with a point.

## What checks it?
- `tests/office_sheet_number_format_test.php` (`test_office_sheet_number_format_decimal_mark`, through Node); the file window on a sandbox in Turkish at 1440 and 390 px: `20,5`, `7`, `=TOPLA(A1:A2)` drew `27,5`, `=A1/4` drew `5,125`.
