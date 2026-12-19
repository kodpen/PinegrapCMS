---
name: office-formula-twin-traps
description: Where the formula twins (office_formula.php, pg_office_formula.js) once answered apart or the browser broke, found by the sheet-formulas hunt (#12498), and how a new case is checked
module: office_formula
---

## Which faults did the sheet-formulas hunt fix (#12498)?
- A number text with a no-break space (`"5 "` pasted from a web page): the grid showed `=A1+1` as 6, the save wrote `#VALUE!`. JavaScript's `\s` takes U+00A0 and the Unicode spaces, PHP's does not. Both patterns now list ASCII white space (`[ \t\n\x0B\f\r]`), as Excel reads such a text: `#VALUE!`.
- MIN and MAX of a large range (about 120000 numbers and more, e.g. `MIN(A1:C50000)`) threw "Maximum call stack size exceeded" in the browser: `Math.min.apply()` spread every number as an argument. A loop now; PHP's `min()` had no limit.
- `=+A1` on a text cell gave `#VALUE!` on both sides; Excel's leading plus does nothing, so it is the cell as it is (`'abc'`, TRUE, empty 0). `pg_office_formula_reference()` / `reference()` strip brackets and leading pluses before the one-reference rule. Inside arithmetic or a function's argument a plus still converts, as before.

## How is a twin difference found?
- `tests/office_formula_twin_test.php` runs fixed cases through both. The hunt also ran 40000 random formulas (atoms, operators, nested functions on a 3×3 sheet of mixed values) through both and compared tree, English and Turkish text, cells and value: only the no-break space differed. A pattern class (`\s`, `\d`, `\w`) means different things in PHP without `u` and in JavaScript: write the characters out.

## What was read and left as it is?
- The dependency order and circles (`results()` and `pg_office_xlsx_formula_results()`) agree. The twin's area scan visits only the formula rows inside each area (#16986, `office-formula-hunt.md`); the save's is still formulas × formula rows (#16987).
- `office_size.php` (widths, heights, Freeze top row) read clean; its tests pass.
