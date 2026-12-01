---
name: office-formula-conditions
description: Order of operations, ^ and percent, comparisons, truth values and IF, IFERROR, AND, OR, NOT in the simple formula engine and its twin (SC2), and where Excel is not followed
module: office_formula
---

## In which order are operators worked out?
- As Excel: comparisons last, then `+ -`, then `* /`, then `^` (left to right: `2^3^2` is 64), then a leading minus (`-2^2` is 4), then a percent sign after a value (`50%` is 0.5; `50%%` 0.005; each sign counts toward the 64 levels).
- `^`: `0^0` `#NUM!`, 0 to a negative power `#DIV/0!`, no real root (`(-8)^(1/3)`) or a result beyond a double `#NUM!`.

## How are two values compared?
- Excel's order: numbers < texts < logical values, whatever the values (`"1">5` is TRUE).
- An empty cell is 0 beside a number, `""` beside a text, FALSE beside a logical value; two empty cells are equal.
- Numbers to 15 significant digits (PHP `sprintf('%.15G')`, twin `toPrecision(15)`): `0.1+0.2=0.3` is TRUE.
- Texts without case for A to Z only, in code-point order; the twin turns UTF-16 surrogate halves into PHP's UTF-8 byte order.

## How do the condition functions work?
- A condition: a number is true unless 0, empty false, a logical value itself, a text `#VALUE!`, an error stays the error.
- IF works out only the answer it chooses and gives it as it is (a chosen cell like `=A1`); SUM, AVERAGE, MIN, MAX, COUNT read a chosen cell as a reference, so text in it is left out.
- IFERROR gives the first value, or the second when the first is an error; an empty cell becomes 0.
- AND, OR: from a cell or range its logical values and numbers, text and empty left out; a text given as a value `#VALUE!`; no value at all `#VALUE!`; the first error met is the result. NOT turns a condition.
- A comparison, AND, OR or NOT can only stand inside a function or an operator (`=IF(A1>0,1,0)`, `=NOT(A1)*1`): a formula cell's result is a number.
- Circles stay `#REF!` for each cell, untaken IF answers included: the dependency check reads every cell a formula names.

## Where is Excel not followed or not checked?
- Not followed: a thousands separator, date or currency sign in a text read as a number (`"1,000"`, `"$5"`) gives `#VALUE!`; Excel's 15-digit cancellation near zero (`=0.3-0.2-0.1` is -2.8E-17 here, 0 in Excel).
- Not checked against Excel or LibreOffice (SC2, #12584): the 15-digit comparison, SUM over a text cell IF chooses, IFERROR's empty as 0, case folding for A to Z only. PHP `pow()` and JavaScript `Math.pow()` may differ in the last bit.
- A file's formula that becomes simple (an IF, a `^`) is open and worked out again when its sheet is saved changed (`office-sheet-formula-save.md`).

## What checks it?
- `tests/office_formula_test.php` (operator, comparison and condition sheets with Excel's values), run through PHP and the twin by `tests/office_formula_twin_test.php`.
