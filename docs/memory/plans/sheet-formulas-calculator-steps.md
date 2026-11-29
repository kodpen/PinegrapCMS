---
name: sheet-formulas-calculator-steps
description: Plan sheet-formulas-calculator, SC1: the function registry, the hint in the status line, the "Functions" list of the format bar, its tests and screen check
---

## Where is the plan?
- `sheet-formulas-calculator.md`; the engine today: `platform/office-formula-engine.md`; the grid: `platform/office-sheet-formula-view.md`; boards F1, F2 of `ui/sheet-formula-level-drawing.md`.

## SC1: the registry
- `pg_office_formula_functions()` in `includes/fn/office_formula.php`: canonical English name to `names` (a language to its name; `tr` as Excel's Turkish spells it), `group` (`count`, `condition`, `number`), `example` (a formula in English) and `help` (one `lang()` line). SC1 holds today's five; SC2 and SC3 add theirs.
- `pg_office_formula_names()` reads the registry: one list, no second one. The twin gets the same list from the editor's data, beside `formula_language`.

## SC1: the hint and the list (board F2)
- The status line, when it has nothing to say and the sheet can be edited: "For a formula start with =: {example 1}, {example 2}. Cells are read by their addresses.", the examples in the panel language's names. A refusal or message replaces it as today.
- The button "Functions" (the ƒx mark) at the format bar's end, built as the bar's other menus are; not drawn where the sheet cannot be edited.
- Its list: a heading a group ("Adding and counting", "Condition", "Rounding and arithmetic"; a group with no function yet is not drawn), a row a function: its name, its help line, the example on a group's first row.
- A press: with no editor open, the chosen cell's editor opens holding `=NAME(`; with an editor open, `NAME(` goes in at the caret, after a `=` when the text is empty. The caret stands after the bracket. On a locked cell the status line says why, as typing does.
- The insert is a pure function of the view (text, caret, name) so it is tested without a browser.

## SC1: tests and screen check
- Each registry entry has an English name, a group and an example the engine reads as simple; the Turkish names fold to keys of their own; `pg_office_formula_names()` gives what it gave.
- The insert: empty, after `=`, in the middle of a formula, with a selection.
- Sandbox, an .xlsx in the file window and in a channel's preview: 1,440 and 390 px, light and dark; the list opened, a press, the hint replaced by a refusal and back. Translations with `tools/tr_add.php`, the Turkish words the drawing's.

Related: docs/memory/plans/sheet-formulas-calculator.md, docs/memory/plans/sheet-formulas-calculator-steps-2.md
