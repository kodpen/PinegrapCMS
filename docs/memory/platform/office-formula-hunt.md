---
name: office-formula-hunt
description: Bug hunt of the sheet formula reader, calculator and browser twin (2026-12-19, #16986): ranges read through their own rows, long chains folded in a loop, what read clean, what was left
module: office_formula
---

## What did the hunt fix (#16986)?
- A range was read by visiting every row of the sheet (`pg_office_formula_area_values()`, twin `areaValues()`), and the twin's `results()` looked through every formula row for each formula's areas. 5000 row sums (`=SUM(B1:C1)` …) took 1.2 s in the browser on each change, a running total `=D1+B2` down 5000 rows 0.7 s more, and 5000 row sums 2.4 s of PHP on a 200000-cell sheet.
- Now the rows and columns inside an area are counted through when they are fewer than the sheet's (`pg_office_formula_area_keys()`, twin `areaKeys()`); the twin counts a span under 4096 without asking the object's size, which costs a walk over its keys in JavaScript. 5000 row sums: 40 ms.
- A running total by range (`=SUM($B$1:B5000)` …) still reads n²/2 cells: 12.5 million for 5000 rows, about 2.3 s in Node. That is the formula's own cost, as in Excel.
- A long left-leaning chain (`=1+1+…+1`, 4096 terms in 8191 characters) threw "Maximum call stack size exceeded" in a fresh page past about 2700 terms: `binary()` called itself a level a term. The twin folds a chain of `+ - * / ^` in a loop from its first term, the first error met still the value. PHP keeps its recursion: its frames are not on the C stack.

## What read clean?
- 85000 random formulas (atoms, operators, nested functions, ranges, Turkish names, both separators) on a 3×3 sheet of numbers, texts with non-ASCII and emoji, logical values, empty cells and errors through both twins: tree, English and Turkish text, cells and value agree; the stored and shown text reads back to the same tree. Only `pow()` against `Math.pow()` differs in the last bit (`office-formula-conditions.md`).
- Excel's order and values checked by hand: `-2^2` 4, `2^-1` 0.5, `2*-3^2` 18, `2%^2`, `A1%`, `50%%`, `0^0`, `(-8)^(1/3)`, `1E308*10`, text against number, empty against text and logical, MEDIAN/AVERAGE/PRODUCT of nothing, MOD signs, ROUND ties on 15 digits, the 8192-character, 64-level and 255-argument limits, `XFE1`, `A1048577`, `SUM((A1,B1))`, `A1 B1`, `=A1:B2`.
- The twin's Tarjan recursion: a chain of 20000 formulas works out without a stack fault; the grid works out at most 5000 (`LIVE_FORMULAS`).

## What was left?
- The save's `pg_office_xlsx_formula_results()` (`includes/fn/office_edit.php`) still looks through every formula row for each formula's areas: 5000 row formulas cost about 0.9 s of a save. Issue #16987.
- The grid draws a formula's text result with the panel's decimal mark (`resultDrawn()` in `pg_office_view.js`): `=A1` on a text cell "2.5" draws "2,5" in a Turkish panel, the cell itself "2.5". Issue #16988.
