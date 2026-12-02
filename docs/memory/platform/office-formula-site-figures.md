---
name: office-formula-site-figures
description: Sheet formulas typed and shown with the site's figures (SC4): "=B2*1,5" where the decimal is a comma, ";" and ", " part arguments, pg_office_formula_typed() and its twin
module: office_formula
---

## How is a typed formula read on a site whose decimal is a comma?
- As Excel reads it on a Turkish system and as the calculator does (`workspace/workspace-calc-numbers.md`): a comma between two digits of a figure is its decimal comma, one a figure. `=B2*1,5` is `B2*1.5`, `=TOPLA(1,5; 2)` is `SUM(1.5,2)`, `=TOPLA(1,2,3)` is `SUM(1.2,3)`.
- `;` parts arguments, and so does any other comma: one followed by a space (`=TOPLA(1, 5)` is `SUM(1,5)`), one after a cell (`SUM(A1,2)`, `SUM($A$1,5)`), one after a figure that already has its decimal.
- A point stays a decimal point (`=1.5*2`), as before.
- Architect (2026-11-29), in the plan's SC4.

## And on a site whose decimal is a point, or a stored formula?
- Read as before: `1,5` is two arguments. The file always stores a point and commas (`pg_office_formula_text($tree)`), so a stored formula is read with no site rule.

## Which function does it?
- `pg_office_formula_typed($text, $decimal_comma)` (`includes/fn/office_formula.php`) turns the typed text into the reader's before the tokens; the twin `typed(text, decimalComma)` in `pg_office_formula.js`. A digit starts a figure only when the character before it is no letter, digit, `_`, `.`, `$` or non-ASCII letter.
- Shown text: `pg_office_formula_text($tree, $language, true)` / `text(tree, language, true)`: decimal commas and `; ` between arguments (`=YUVARLA(B2*1,5; 2)`), which `typed()` reads back as the same formula.

## Where does the site's choice come from?
- The same mark a typed number of the sheet is read with (`office-sheet-decimal-mark.md`): `pg_office_typed_decimal_mark()` in the save (`pg_office_xlsx_typed_formula()`), `number_decimal` of the view's strings in the grid (`formulaComma` in `pg_office_view.js`). Both come from `pg_number_separators()`.
- Not `ws_calc_decimal_comma()`, which the plan named: `includes/workspace/calc.php` is loaded only by the Workspace, not by the File Manager's file window, and a cell's "1,5" and "=1,5" must be read by one mark. Both follow `pg_number_separators()` (#12773), so they agree on every site.

## What in the grid follows it?
- A typed formula (`typedFormula()`), the editor's opening text of a file formula, a formula cell's title, the status line's hint and the "Functions" list's examples (`formulaExample()`: `=YUVARLA(B2; 2)`).

## What checks it?
- `tests/office_formula_typed_test.php`: the cases on both kinds of site, the shown text read back, the save's `pg_office_xlsx_typed_formula()`, the twin through Node.

Related: docs/memory/platform/office-formula-engine.md, docs/memory/platform/office-sheet-decimal-mark.md, docs/memory/platform/office-formula-functions.md
