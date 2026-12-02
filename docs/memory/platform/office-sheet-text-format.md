---
name: office-sheet-text-format
description: A Text-formatted sheet cell (@, built-in 49) in the grid: look n "text", a typed formula or number stays text on screen as in the save and Excel (#12770), the twin typedFormulaTree()
module: office
---

## Which cells are Text-formatted?
- Built-in format 49, or a format with `@` in its first section (`pg_office_xlsx_text_format()`): the same rule for the save (`pg_office_xlsx_style_kinds()['text']`) and the reader's look (`pg_office_xlsx_number_look()` gives `{n: 'text'}`). Accounting formats (`…;_-@_-`) and Excel's `d/m/yy;@` dates are not Text.
- A format chosen on the format bar replaces `n`, so a Text cell given Number or General follows it, as the save (`office-sheet-number-text.md`).

## What does the grid draw for a value typed there?
- What was typed, as text, left aligned: `=A1*2` is not worked out, a typed `12` is not a number, `TRUE` is not a logical value. The save keeps the same text (`pg_office_xlsx_typed_formula()` returns null, `pg_office_xlsx_typed()` gives a string), as Excel does.
- A text starting with `=` that is not a simple formula is not refused there: any text is taken.
- The file's text that reads like a number (row `tx`, `0555`, `12` in any cell) is drawn left aligned as text, in the editor (`numberDrawn()`) and in a sheet only looked at (Quick Look); before #12770 it sat on the right like a number.
- In `pg_office_view.js`: `typedFormulaTree(api, value, look, comma, language)` is the twin of `pg_office_xlsx_typed_formula()`, used by `formulaTree()`, `liveResults()`, `listValue()` and `refusedFormula()`; `storedNumber()` stores no number under `text`; `liveTypedValue()` reads text; `numberDrawn()` returns `kept`, and `drawnAsNumber()` draws it unaligned.

## How is it tested?
- `tests/office_sheet_text_format_test.php`: the looks, and through Node the twin against the PHP function for General and Text cells (English and Turkish names, the decimal comma), what is stored and how it is aligned.

## Where did this come from?
- Issue #12770: before, the look of a Text cell was `{n: 'other'}`, so `=A1*2` typed into it was drawn as `10` (title "Worked out by a formula") while the save kept the text `=A1*2`.
