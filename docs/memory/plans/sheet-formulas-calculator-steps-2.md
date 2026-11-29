---
name: sheet-formulas-calculator-steps-2
description: Plan sheet-formulas-calculator, SC2: truth values, comparisons, ^, percent, IF, IFERROR, AND, OR, NOT in the formula engine and its twin; what stays not simple; values as Excel gives them
---

## Where is the plan?
- `sheet-formulas-calculator.md`; SC1: `-steps.md`; SC3 to SC5: `-steps-3.md`. The engine today: `platform/office-formula-engine.md`.

## SC2: what does the reader take?
- The comparisons `= <> < > <= >=` (lowest of all), then `+ -`, `* /`, `^`, the leading minus, a `%` after a value. As Excel: `^` reads left to right (`2^3^2` is 64), the minus binds closer than it (`-2^2` is 4), `50%` is 0.5.
- IF with three arguments, IFERROR with two, AND and OR with one or more, NOT with one.
- Not simple, so locked as before: a comparison, AND, OR or NOT at the formula's top; IF with two arguments; `TRUE`, `FALSE` and a text in quotes.
- `pg_office_formula_text()` writes all of it as Excel stores it.

## SC2: how is the value worked out?
- A comparison gives a truth value. Excel's order: numbers before text before truth values; texts without case; an empty cell is 0 beside a number and the empty text beside a text.
- Where a number is wanted a truth value is 1 or 0 (`=(B2>100)*10`). A condition that is a number is true unless 0; one that is a text is `#VALUE!`.
- IF works out only the answer chosen, so `=IF(C2=0;0;B2/C2)` meets no division. An answer that is one cell gives the cell as it is, as `=A1` does.
- IFERROR gives its second argument when the first is an error value. A circle stays `#REF!` for each of its cells.
- AND, OR: a range gives its truth values and numbers, text and empty left out; none at all is `#VALUE!`; an error is the result.
- A file's formula that is now simple becomes open: worked out again on the save of a changed sheet, as the five are (`platform/office-sheet-formula-save.md`). The PR names this.

## SC2: tests
- Cases in `tests/office_formula_test.php` (the twin test runs each through both): order and brackets, each comparison over number, text, empty and truth value, the percent, IF's untaken answer holding an error, IFERROR over each error code, AND and OR over ranges, every "not simple" above.
- Expected values are Excel's; one the step could not check against Excel or LibreOffice is named in the PR.
- The registry gains the five functions with their examples; the list draws the "Condition" group.

Related: docs/memory/plans/sheet-formulas-calculator.md, docs/memory/plans/sheet-formulas-calculator-steps-3.md
