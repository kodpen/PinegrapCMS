---
name: office-sheet-formulas
description: Start file for simple formulas in the Excel editor (SUM, IF, ROUND, + - * / ^, %, TOPLA, EĞER): decisions, the nineteen functions, "a result is a number", which file holds what, adding a function
---

## What is it?
- A workbook cell typed with a leading `=` in the file window or a channel's preview is a formula when it is simple; the cell shows its value, its editor the formula. The save writes it as Excel does (`<f>` in English with its `<v>`) and works out every simple formula of a changed sheet again.
- Owner (2026-11-26, agent channel poll 235, "Tablo: basit formüller"): simple formulas are built with the product's own code; every other formula stays locked and loses its stored result as before (`workflow/decisions-made-product-115.md`). It changed the 2026-11-19 scope that built no engine (`office-files-scope.md`).
- Owner (2026-11-29, poll 276, "Hesap makinesi düzeyi"): the list rises to the calculator's level and becomes visible (`workflow/decisions-made-product-126.md`, drawing `ui/sheet-formula-level-drawing.md`). Built in SC1 to SC4 (#12564, #12584, #12634, #12664).
- Architect (2026-11-29): each result equals Excel's, and where Excel and the calculator differ the sheet follows Excel. Why: the file is opened in Excel again and must show the figure the editor showed.

## What is a simple formula?
- Numbers, references and ranges of the same sheet, `+ - * / ^`, a percent sign after a value, comparisons, brackets, a leading minus, and the nineteen functions: SUM, AVERAGE, MIN, MAX, COUNT, PRODUCT, MEDIAN, IF, IFERROR, AND, OR, NOT, ROUND, ROUNDUP, ROUNDDOWN, ABS, SQRT, POWER, MOD. English or the panel's language (Excel's Turkish TOPLA, EĞER, YUVARLA; also EGER, KAREKOK), arguments parted by `,` or `;`; a decimal comma site types `=B2*1,5` (`office-formula-site-figures.md`).
- A formula's result is a number. One whose result would be a truth value or a text (a comparison, AND, OR or NOT at its top, IF without both answers, `TRUE`, a text in quotes) is not simple and stays locked as every other formula does; inside a function or an operator they are allowed (`=IF(A1>0;1;0)`).
- Text and empty cells count as Excel counts them; a division by zero, a text operand or a circle gives the cell `#DIV/0!`, `#VALUE!` or `#REF!`, never a refusal of the save.

## Which file holds what?
- Reader and calculator, pure functions in `includes/fn/office_formula.php`: `office-formula-engine.md`; order, comparisons, IF and the rest: `office-formula-conditions.md`; number functions and the rounding rule: `office-formula-numbers.md`; twin traps: `office-formula-twin-traps.md`.
- The registry `pg_office_formula_functions()`, the status line's hint and the "Functions" list: `office-formula-functions.md`.
- The save (typed formulas, open cells, dependency order, circles, what loses its result): `office-sheet-formula-save.md`. The grid and the twin `assets/js/pg_office_formula.js`: `office-sheet-formula-view.md`.
- Locks of the other formula kinds: `office-cell-locks.md`; results stripped elsewhere: `office-cell-edit-package.md`, `office-sheet-rows-columns.md`.

## What is never built?
- Functions past the nineteen (PMT and INSTALLMENT stay the calculator's), other sheets' references, names, array formulas, moving references on fill down or paste, lookup, text and date functions, charts, pivot tables, page layout (`office-files-scope.md`).
- `includes/workspace/calc.php` is not changed by the sheet: the calculator, the data table's formula column and the note's calculation keep their own results.

## How is a new function added?
- Only by a new owner decision; the nineteen are the limit. `tests/office_formula_calculator_test.php` ties the list to the calculator's (`office-formula-numbers.md`).
- Then: a registry entry (names, group, example, help), the reader and value rule in `office_formula.php`, the same in the twin, cases in `tests/office_formula_test.php` (run through both by `office_formula_twin_test.php`).
