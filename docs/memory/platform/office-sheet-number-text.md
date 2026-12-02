---
name: office-sheet-number-text
description: Sheet number formats (#12542): drawn before the save, typed values and format entries turning number-like text into numbers, the text-count line, the recalculation sentence
module: office_format
---

## What does the grid draw when a number format waits?
- General / Number / Money / Percent / Date on the format bar are drawn at once: `numberDrawn()` in `pg_office_view.js` writes the number the save will store as `pg_office_xlsx_shown_number()` writes it after the save (its twin `shownNumber()`), a date as the preview shows dates (`dateText()`, twin of `pg_office_xlsx_date()`). A typed number under such a format, in the file or waiting, too. Undo draws the file's text again.
- `lookWith()` gives a waiting format the parts the save writes: Number `d` 2 `g` 1, Percent `d` 2, Money `d` 2 `g` 1 and its symbol after (the site's currency, `money_symbol`), Date none.
- The view gets the site's separators and the currency symbol in its words (`number_decimal`, `number_thousands`, `money_symbol`, `pg_office_format_view_strings()`), `date1904` on the book when the workbook counts from 1904, and each row `tx`: the columns holding text that reads like a number, `TRUE`, `FALSE` or an error code (the reader, `pg_office_xlsx_rows()`), so text "12" is told from the number 12 and text "TRUE" from a logical value.

## What does the save store?
- A value typed into a cell whose style is Number, Money or Percent (`pg_office_xlsx_style_kinds()['number']`, `pg_office_xlsx_style_format()`) is a number when `pg_office_xlsx_parse_number()` reads it, whatever the cell held; under Date a date when `pg_office_xlsx_parse_date()` reads it, a text cell keeping other text (`office-cell-edits.md`).
- A format entry of Number, Money or Percent turns the text cells of its range (shared or inline, no formula) that read as a number into numbers; Date turns text that reads as a date (`pg_office_xlsx_format_converter()`, `pg_office_xlsx_format_value()`). General and the other parts change no kind. A `@` cell given a format follows it. Merge, array, table header/totals and pivot cells keep their text.
- A value typed into a Text-formatted cell (`@`, 49) stays text in the grid too, a formula as well (`office-sheet-text-format.md`, #12770).
- When a value turned, the sheet's simple formulas are worked out again and the rest recalculated as after a typed cell (`office-sheet-format.md`).

## What does the status line say?
- After a number format is chosen: "{1} of the selected cells hold text that is not a number: this format shows on numbers." ("not a date … on dates" under Date), the count from `formatTextCount()`: text that stays text after the save, formula and locked cells left out. It goes when the selection or the format changes.
- The recalculation sentence "This sheet's other formulas are worked out again when the file is opened in a spreadsheet program." is said only while the shown sheet holds a formula the save does not work out (`edit.locked` = formula) and a waiting change reaches values (a cell, a row or column, a number format) (`recalcNote()`). Before #12542 it followed any typed cell.

## How are the twins tested?
- `tests/office_sheet_number_format_test.php`: typed values per format over a text cell, a format entry over number-like text, other text, dates, empty, `@` and table cells read back by `pg_office_read()`, `tx`, and through Node the twins (`window.pgOfficeView.sheetNumber`: `parseNumber`, `parseDate`, `dateText`, `shown`) against the PHP functions, what a cell stores, the text count and the sentence.

## Where did this come from?
- Issue #12542: Number pressed on 1234.5 showed nothing until the save; on text it never showed and a number typed later stayed text, missed by SUM while the grid counted it.
