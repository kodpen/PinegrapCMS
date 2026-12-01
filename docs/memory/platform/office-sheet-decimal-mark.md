---
name: office-sheet-decimal-mark
description: The sheet grid draws numbers with the panel's decimal mark (a comma in Turkish) and reads typed numbers with it: "20,5" in Turkish (#12593), "1,234" as 1234 in English (#12629); the file keeps a point
---

## How does the grid draw a number?
- With the panel's decimal mark, `number_decimal` of `pg_office_format_view_strings()` (from `pg_number_separators()`): `27,5` in a Turkish panel, `27.5` in an English one. No thousands grouping under General, as Excel.
- `decimalText()` in `pg_office_view.js` turns a plain number with a point into the mark; a date, a time, words and text cells (`row.tx`) stay as they are.
- It is used for a file's number with no format text (`row.show`, which the server already writes the site's way), a typed number under General, and a formula result worked out in the grid (`formulaDraw()`). A view-only sheet (Quick Look) too when its strings carry the mark.
- The file, the save, a formula's stored text and the editor's opening text keep the point: a cell opened for typing shows `20.5`.

## What does a typed "20,5" do?
- In an empty or number cell under General it is the number 20.5 at once: `numberDrawn()` returns `{text, num}`, drawn `20,5` and right-aligned, and formulas count it. A text cell keeps text, as the save does (`office-cell-edits.md`).
- Before #12593 a typed number under General was drawn as typed and aligned by `isNumber()`, which read "20,5" as text until the file was saved and opened again.

## How is a typed number read in each panel language?
- `pg_office_xlsx_parse_number()` (`includes/fn/office_edit.php`) and its twin `parseNumber()` (`pg_office_view.js`) take the panel's mark: `pg_office_typed_decimal_mark()` on the server, `number_decimal` of the view's strings in the grid (`storedNumber()`, `formatTextCount()`, `sheetValue()`).
- Comma mark (Turkish): a lone comma or point is the decimal mark; grouping is not read, so "1.234,5" stays text.
- Point mark (English and the rest): a comma only groups thousands in groups of three: "1,234" is 1234, "1,234.50" is 1234.5; "20,5", "12,345,6" and "0,123" stay text.
- Before #12629 a lone comma was a decimal mark in every language, so "1,234" typed in an English panel was saved as 1.234 with no warning.
- The same rule turns a text cell's text when a Number, Money or Percent format is put on it (`pg_office_xlsx_format_value()`).
- Tests set the mark with `pg_office_typed_decimal_mark(',')` and give it back with `''`.

## What is not changed?
- A figure typed inside a formula (`=B2*1,5`) is the plan step SC4 (`plans/sheet-formulas-calculator-steps-3.md`).
- Sort, filter, find and Download as CSV read the stored values with a point.

## What checks it?
- `tests/office_sheet_number_format_test.php` (`test_office_sheet_number_format_decimal_mark`, through Node); the file window on a sandbox in Turkish at 1440 and 390 px: `20,5`, `7`, `=TOPLA(A1:A2)` drew `27,5`, `=A1/4` drew `5,125`.; `test_office_edit_numbers_point_panel` (`tests/office_edit_test.php`) and the twin check of both marks (`test_office_sheet_number_format_twins`).
