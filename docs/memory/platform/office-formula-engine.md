---
name: office-formula-engine
description: The simple formula reader and calculator (includes/fn/office_formula.php): what is simple, order of operations, the tree, stored text, Turkish names, values as Excel's, rounding, what is not followed
module: office_formula
---

## What does the module do?
- Pure functions: `pg_office_formula_parse($text, $language)` gives a tree or null ("not simple"); `pg_office_formula_cells()` the areas it reads; `pg_office_formula_reads()` whether it reads one cell; `pg_office_formula_text()` its text as Excel stores it; `pg_office_formula_value($tree, $cells)` its value.

## What is a simple formula?
- Numbers (`1`, `.5`, `1.5E3`), cells of the same sheet (`A1`, `$A$1`, lower case too), ranges `A1:B9` only in SUM, AVERAGE, MIN, MAX, COUNT, PRODUCT, MEDIAN, AND, OR, `+ - * / ^`, `%` after a value, `= <> < > <= >=`, brackets, a leading minus or plus, the registry's functions (arguments: `pg_office_formula_arity()`), parted by `,` or `;`. A leading `=` allowed.
- Not simple (null): a comparison, AND, OR or NOT at the top (bracketed or chosen by IF too); other functions or names, `TRUE`, text constants, another sheet, `&`, a range in a function of fixed arguments, `A:A`, `1:1`, a bare range (`=A1:B2`), an empty argument (`SUM(A1,)`, `SUM()`), an intersection (`A1 B1`), `_xlfn.`, `#REF!` in the text, a cell beyond XFD1048576.
- Order as Excel: comparisons, `+ -`, `* /`, `^`, leading minus, `%` binding closest (`office-formula-conditions.md`).
- Excel's limits: 8192 characters, 64 levels of nesting, 255 arguments. The reader takes a decimal point only; a typed comma figure is turned first (`office-formula-site-figures.md`).

## Which function names are understood?
- English always; `'tr'` adds Excel's Turkish names (registry: `office-formula-functions.md`). Case is ignored, Turkish letters fold (`mın` is MIN, `EGER` IF). A stored formula is read with `en`, where a Turkish name is not understood.
- `pg_office_formula_text($tree)` writes English names, commas, upper case, no spaces, no `=`, brackets kept; numbers through `pg_office_formula_number_text()` (below 1E+15 whole plain, else 15 digits, `1.5E-07`). `'tr'` second: Turkish names for showing; `true` third: site commas.

## What does the tree look like?
- Nodes with `type`: `number`, `cell` (row 1-based, column 0-based, absolute_row, absolute_column), `range` (from, to), `unary`, `percent` (operand), `binary` (op, left, right), `group` (inner), `function` (English name, arguments).
- `pg_office_formula_cells()` gives `[first row, first column, last row, last column]` per reference, in written order, each once (`B3:A1` is `A1:B3`).

## How is the value worked out?
- Cells are `[row => [column => value]]`: float/int, string, bool, null or `''` for empty, an error `['error' => '#N/A']`. A formula cell comes with its value.
- Arithmetic as Excel: empty is 0, TRUE 1, a text reading as a number (`" 2.5 "`, `"50%"`, `"-3e2"`) that number, other text `#VALUE!`; `x/0` `#DIV/0!`; beyond a double `#NUM!`; the first error met, left to right, is the value.
- `=A1`, `=(A1)`, `=+A1` or a cell IF chooses gives the cell as it is: text stays text (`"5"` too), TRUE stays TRUE, empty is 0.
- SUM, AVERAGE, MIN, MAX, COUNT (PRODUCT, MEDIAN: `office-formula-numbers.md`): a reference gives its numbers only (text, logical values, empty left out; an error is the result); any other argument is worked out as one number. COUNT counts past errors. No number: SUM, MIN, MAX, COUNT 0, AVERAGE `#DIV/0!`.
- ROUND and its kin round Excel's 15 shown digits, never with `round()` or `Math.round()` (`office-formula-numbers.md`).
- Circles, dependency order, `<v>`: `office-sheet-formula-save.md`.

## What do the tests compare with?
- Excel's results for the same formula on the same cells. Not followed (`"1,000"`, cancellation near zero) or not checked: `office-formula-conditions.md`, `-numbers.md`. Cases in `tests/office_formula_test.php`; LibreOffice fixtures (`erp_bank/statement.xlsx`, `sheet_read/book.xlsx`) match to 15 digits. Twin traps: `office-formula-twin-traps.md`.
