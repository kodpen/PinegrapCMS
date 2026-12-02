---
name: bug-hunt-areas-sheet-formulas-2
description: Second bug hunt of the sheet's simple formulas after the calculator-level plan SC1-SC5 (2026-12-01, PR #12760): five faults fixed, what read clean, issue #12770
---

## Which area and files?
- The sheet's simple formulas after plan sheet-formulas-calculator (SC1-SC5, closed in #12674): `includes/fn/office_formula.php`, its twin `assets/js/pg_office_formula.js`, the formula parts of `includes/fn/office_edit.php`, `includes/fn/office.php` and `assets/js/pg_office_view.js`. The first hunt of the area was #12498 (`platform/office-formula-twin-traps.md`).
- Hunted in PR #12760 `[iş] Bug hunt — sheet formulas`.

## What was fixed?
- An open formula longer than 255 characters reached the grid cut to the label: the grid worked out and opened the cut text, `B2+…+B70` read as `B2+…+B67` (`platform/office-sheet-formula-save.md`).
- A formula result worked out in the grid ignored its cell's Number, Money or Percent format: `3.900,00 ₺` became `3900` until the save (`platform/office-sheet-formula-view.md`).
- Ctrl+C copied a formula cell as its format's text (`1.234,50 ₺`), which a paste kept as text; now its stored value.
- A text cell reading `TRUE`, `FALSE` or an error code was a logical value or an error to the grid's formulas, text to the save: `=IF(A1;1;0)` drew 1, the save wrote `#VALUE!`. The reader marks such text in row `tx` (`platform/office-sheet-number-text.md`).
- A yes/no typed over a logical cell is saved as one, but the grid's formulas read it as text; `parseBool()` is the twin of `pg_office_xlsx_parse_bool()`.

## What read clean?
- 20000 random formulas (the nineteen functions in English and Turkish, comparisons, `^`, `%`, decimal-comma figures, `;` and `, `) through PHP and the twin: same `typed()`, tree, English and shown text, value; the shown text read back gives the same formula.
- Order of operations, ROUND on 15 shown digits, MOD's sign, MEDIAN, AND/OR over ranges, circles, the dependency order, the 64-level and 255-argument limits.
- On a sandbox (1440 and 390 px, light and dark): typing, the hint, the Functions button, a Money and a Number formula cell before and after Save.

## What was left?
- A formula or number typed into a Text-formatted (`@`) cell: the grid draws a value, the save keeps text; the grid does not know the format (#12770).
- A thousands point typed in a formula on a Turkish site (`=1.000*2` is 2): decided in SC4 (`platform/office-formula-site-figures.md`).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/office-sheet-formulas.md
