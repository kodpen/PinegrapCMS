---
name: office-sheet-formula-view
description: Simple formulas in the workbook grid: typed with "=", the editor shows the formula, the hint, the Functions list, the decimal comma, values drawn by the twin pg_office_formula.js, refusals
---

## What does the grid do with a formula?
- A cell typed with a leading `=` that the twin reads as simple (`office-formula-engine.md`, English names or the panel's language from `formula_language`) is a formula: the cell shows its value, its title `Worked out by a formula: =…`, its editor the formula. The text is sent as typed; the save stores it in English (`office-sheet-formula-save.md`).
- An open formula of the file opens in its editor as `=` and its text with the language's names (`=TOPLA(D2:D3)`). Typing the same formula again, in either language, is no change; any value replaces it, also one equal to its result, and Delete empties it.
- A text starting with `=` that is not simple is refused: Enter or Tab keep the editor open, leaving the cell (Esc, a click away) puts back what it held, and the status line says what is allowed (`formula_refused`, the names in the panel's language).

## When is a value worked out in the browser?
- `liveResults()`: once the sheet has a typed cell or one a format turned (`office-sheet-formula-follows-change.md`), every simple formula of the sheet goes through the twin's `results()` (the twin of `pg_office_xlsx_formula_results()`: dependency order, a circle `#REF!`).
- Only the formulas such a cell reaches, through others too, and the typed formulas are drawn again, a number in its cell's Number, Money, Percent, Date or time format (`resultDrawn()`, dates: `office-sheet-live-dates.md`), as the file shows it after the save; the others keep the file's result as drawn.
- Not known here, drawn empty with the ƒx mark: a formula reading a linked value or a strict date, a formula the file holds that is not simple (its result is stripped on save), a range past the rows of a cut preview, more than 5000 formulas. After a row or column insert or delete waiting on the sheet, the file's formulas are locked (`edit.shifted`) and drawn empty: the save moves their references, takes their results.
- Values read as the save stores them: a number text is a number, TRUE/FALSE and error codes of the file as such, other text text; a file's text cell (row `tx`, also text reading `TRUE`, `FALSE` or an error code) stays text unless a waiting number format turns it; a number typed into a text cell is a number only under Number, Money or Percent (`office-sheet-number-text.md`, #12542); a yes/no typed over a logical cell is one (`parseBool()`). The server's result is the one written.

## How is the twin loaded and tested?
- `assets/js/pg_office_formula.js` (`window.pgOfficeFormula`) is fetched by `pg_office_view.js` from its own folder and stamp (`withFormulas()`), so no screen prints a second tag. The sheet is drawn again when it comes, unless a cell was chosen.
- `tests/office_formula_twin_test.php` runs the cases of `tests/office_formula_test.php` through PHP and Node and compares them: reading, text in English and Turkish, cells, values, number text, a sheet with a chain, a circle and an unknown cell. `tests/office_sheet_formula_view_test.php`: the list of changes around a formula cell and the lock after a move.

## What else changed with it?
- Fill down (Ctrl+D) leaves every formula column as it was (no reference is moved); Ctrl+C copies a formula cell as its value, a number as stored (`1234.5`), not its format's `1.234,50 ₺`, which a paste kept as text (`copiedFormulaValue()`).

## What tells a person a formula can be typed?
- The status line's hint "For a formula start with =: =TOPLA(B2:B9), =B2*C2. Cells are read by their addresses." when nothing else is on it, and the "Functions" button (ƒx) at the format bar's end, whose list puts `=NAME(` in the editor: `office-formula-functions.md`.
- On a site whose decimal is a comma a formula is typed and shown with it (`=YUVARLA(B2*1,5; 2)`): editor, title, hint and the list's examples (`office-formula-site-figures.md`).
