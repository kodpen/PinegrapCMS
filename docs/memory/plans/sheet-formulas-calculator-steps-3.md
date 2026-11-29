---
name: sheet-formulas-calculator-steps-3
description: Plan sheet-formulas-calculator, SC3 (ROUND, ROUNDUP, ROUNDDOWN, ABS, SQRT, POWER, MOD, PRODUCT, MEDIAN; the list tied to the calculator's), SC4 (figures typed the site's way), SC5 (close-out)
---

## Where is the plan?
- `sheet-formulas-calculator.md`; SC1: `-steps.md`; SC2: `-steps-2.md`.

## SC3: which functions, with which results?
- ROUND, ROUNDUP, ROUNDDOWN (value; digits): half away from zero, up is away from zero, down is toward it; negative digits round left of the point.
- The rounding trap: 2.675 is held a hair low as a double, yet Excel rounds what it shows (15 significant digits), so `ROUND(2.675;2)` is 2.68. Engine and twin round the 15-digit decimal text by one written rule, never by PHP's `round()` or JavaScript's `Math.round()`, which differ.
- ABS; SQRT (a negative gives `#NUM!`); POWER (the same value as `^`: `0^0` and a negative base with a fraction give `#NUM!`).
- MOD (number; divisor): the result takes the divisor's sign (`MOD(-7;3)` is 2), a divisor of 0 gives `#DIV/0!`.
- PRODUCT and MEDIAN read a range as SUM does: its numbers only. With no number PRODUCT is 0 and MEDIAN `#NUM!`.
- Each joins the registry with its group and example; the list of board F2 is then complete.

## SC3: how is the list tied to the calculator?
- A test reads the registry's canonical names and the values of `ws_calc_functions()` (`includes/workspace/calc.php`): every function of the sheet is one the calculator has.
- What the calculator has and the sheet has not is listed in the test by name with its reason (PMT, INSTALLMENT: not in the owner's list). A function added to the calculator later fails the test until sorted: a question for the architect.

## SC3: tests
- Cases for each function in `tests/office_formula_test.php`: both signs, zero, negative digits, the trap figures, the error codes, ranges with text and empty cells.
- Where `soffice` is on the machine a workbook of the test's formulas is worked out by LibreOffice and compared to 15 digits; else the PR says it did not run.

## SC4: a figure typed the site's way
- Today a decimal takes a point only (`platform/office-formula-engine.md`): on a site whose decimal is a comma `=B2*1,5` is refused.
- Architect (2026-11-29): on such a site the typed formula is read as Excel reads it on a Turkish system and as the calculator does (`workspace/workspace-calc-numbers.md`): a comma between two digits is the decimal comma, one a figure; `;` parts arguments, and so does a comma followed by a space. The editor shows a formula that way (`=YUVARLA(B2*1,5; 2)`).
- A site whose decimal is a point reads and shows as today. The file always stores a point and commas, so a stored formula is read as today, whatever the site.
- The reading of the typed text is one pure function in the engine with its twin (text, decimal comma or not), before the tokens; the site's choice comes from where the calculator takes it (`ws_calc_decimal_comma()`), handed to the editor beside `formula_language`.
- Tests: `=B2*1,5`, `=TOPLA(1,5; 2)`, `=TOPLA(1, 5)`, a point site unchanged, the shown text of a stored `ROUND(B2*1.5,2)` on both kinds of site.
- The hint's and the list's examples follow it.

## SC5: close-out
- `platform/office-sheet-formulas.md`: the list, the rule "a result is a number", where the registry lives, how a function is added (an owner decision, then registry, engine, twin, cases). `platform/office-formula-engine.md`: what is simple now, the order of the operations, the values, the rounding rule, what is still not followed.
- `platform/office-sheet-formula-view.md`: the hint, the list, the site's figures. `platform/office-files-scope.md` and `platform/office-cell-locks.md`: which formulas stay locked.
- The drawing stays. Deleted: this plan's four files.
- The PR says in one paragraph what a person can now type in a cell, for the user documentation (`workflow/user-docs-pages.md`).

Related: docs/memory/plans/sheet-formulas-calculator.md, docs/memory/plans/sheet-formulas-calculator-steps-2.md
