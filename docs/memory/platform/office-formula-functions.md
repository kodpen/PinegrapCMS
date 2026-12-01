---
name: office-formula-functions
description: The sheet's formula function registry (pg_office_formula_functions(), SC1), the status line's formula hint and the format bar's Functions list drawn from it, the twin's names
module: office_formula
---

## Where is the list of functions?
- `pg_office_formula_functions()` in `includes/fn/office_formula.php`: English name => `names` (language => local name, Turkish as Excel's Turkish spells it), `group` (`count`, `condition`, `number`), `example` (a simple formula with `=` and English names) and `help` (one `lang()` line). Its order is the "Functions" list's order.
- `pg_office_formula_names($language)` is read from it (kept per language in a static); a language without a name of its own gets the English one. No second list of local names exists, in PHP or in the twin.
- A new function is one registry entry plus the reader's and the calculator's code in PHP and the twin (`office-sheet-formulas.md`).

## How does the browser's twin get the names?
- `pg_office_formula_view_functions($language)` gives rows `name`, `local`, `group`, `example`, `help`; `pg_office_format_view_strings()` sends them as `formula_list`, beside `formula_language`, to the file window and a channel's preview.
- `pg_office_view.js` calls `pgOfficeFormula.define(formula_list, formula_language)` once, the first time it asks for the twin. Before that the twin reads English names only (`LOCAL` is empty in `pg_office_formula.js`).
- `tests/office_formula_twin_test.php` gives the twin the Turkish rows the same way before its cases.

## What does the grid show?
- The status line, when the sheet takes typing and no message or refusal is on it: "For a formula start with =: {1}, {2}. Cells are read by their addresses." ({1} the registry's first example in the panel's names, `=TOPLA(B2:B9)`; {2} `=B2*C2`). A refusal, a lock reason or any other note takes its place; the hint returns when the note is cleared.
- The button "Functions" (an italic ƒx mark, `.office-functions`) at the format bar's end, hidden with the bar's other parts where the sheet takes no format. It opens the bar's menu (`openMenu()`, now with `heading` and `detail` items): a heading a group with functions ("Adding and counting", "Condition", "Rounding and arithmetic"), a row a function with its local name over its help line, the group's first row with its example.
- A press: with an editor open, `NAME(` goes in at its caret (a selection replaced, `=` first when the text is empty), and the editor stays open while the list is (`shown.editor.held`); with none, the chosen cell's editor opens holding `=NAME(`. A locked cell puts its lock title in the status line. The caret stands after the bracket.
- The insert is `insertFunction(text, start, end, name)`, exported on `window.pgOfficeView` and tested under Node.
- `openMenu()` shortens a menu taller than the box cutting the book (`.office-view`): at 390 px the 19 rows ran under the window's edge, MOD out of reach (#12634).

## Which functions are in it?
- Nineteen: SUM, AVERAGE, MIN, MAX, COUNT, PRODUCT, MEDIAN in `count`; IF, IFERROR, AND, OR, NOT in `condition` (SC2, #12584; examples stand in IF, as a truth value is no cell's result); ROUND, ROUNDUP, ROUNDDOWN, ABS, SQRT, POWER, MOD in `number` (SC3, #12634, `office-formula-numbers.md`). The list is complete.
- The Turkish names are Excel's (EĞER, EĞERHATA, VE, YADA, DEĞİL, ÇARPIM, KAREKÖK, …); the calculator's unaccented spellings (EGER, KAREKOK) are read too, as the name key folds `ğ ş ç ö ü`.
- "Functions" is translated "Fonksiyonlar", the key the calculator's list already uses; the drawing's "İşlevler" was not put over it.

## What checks it?
- `tests/office_formula_functions_test.php`: entries complete, examples simple, local names apart, names per language, the twin after `define()`, the insert, the view's words.
- Sandbox: the file window and a channel's preview, 1440 and 390 px, light and dark.

Related: docs/memory/platform/office-sheet-formulas.md, docs/memory/platform/office-sheet-formula-view.md, docs/memory/plans/sheet-formulas-calculator.md
