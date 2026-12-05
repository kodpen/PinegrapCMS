---
name: bug-hunt-areas-workspace-calc
description: Bug hunt of the Workspace formulas (includes/workspace/calc.php, 2026-12-05, PR #13602): four faults fixed, what read clean, issue #13604 for the flow canvas twin
---

## Which area and files?
- The Workspace formulas: table cells starting with `=`, hesap blocks, lines ending in `=` and the plain text of all three, in `includes/workspace/calc.php`. Hunted in PR #13602 `[iş] Bug hunt: Workspace formulas`.
- Earlier hunts that touched it: `bug-hunt-areas-13.md` (conversation sums), `bug-hunt-areas-german-panel.md` (#12773, the decimal comma). The sheet's own formulas are another engine (`bug-hunt-areas-sheet-formulas-2.md`).

## What was fixed?
- A figure whose first group starts with nought or has more than three digits grouped thousands: Turkish `0.250` read 250 and `1234.567` 1234567, English `0,250` 250, also inside formulas (`=0.250*4` 1000). `ws_calc_number()` and `ws_calc_figure_at()` now group only after `[1-9][0-9]{0,2}`, as `ws_flow_typed_number()` already did (`workspace/workspace-calc-numbers.md`).
- A bare hesap line with a comparison in brackets, `IF(2 = 1; 5; 6)`, was split at that `=` into the name `IF(2` and a syntax error. `ws_calc_assignment_at()` and its twin `calcAssignmentAt()` in `workspace_editor.js` skip an `=` inside brackets.
- A line using a name whose line failed showed `#REF!` ("a name that is not there"): under `A = 1/0`, `B = A + 1` read `#REF!`. The block keeps the failed line's error code by slot and hands it on in its scope (`error`), so the later lines, blocks and tables show `#DIV/0!` as a table cell would. IFERROR still steps around it.
- A range of several cells used as one number took its only figure when words filled the other cells: `=A2:A3*2` gave 2 with A3 `x`, `#VALUE!` with A3 a figure. `ws_calc_evaluate()` marks a range of more than one cell (`cells` key), `ws_calc_scalar()` answers `#VALUE!` for it, functions read its numbers as before.

## What read clean?
- Order of operations (unary minus before `^` as in Excel: `-2^2` 4), comparisons with the 1e-9 tolerance, leading and trailing `%`, signs before currency marks, IF/IFERROR stepping around errors, ROUND/ROUNDUP/ROUNDDOWN including negative places, PMT and INSTALLMENT against Excel's formula, MEDIAN, AND/OR, cycles of two and three cells, a range holding its own cell, the 200-row and 26-column limits.
- Every template of the calculation window in English and Turkish works out without an error; `ws_calc_inline()` on the Turkish and English samples of `workspace-calc-numbers.md`.

## What was left, and why?
- The flow canvas's `siteNumber()` (`workspace_flow.js`) still groups `0.125` as 125, held by open PRs: issue #13604.
- `2^3^2` is 512 (right to left); Excel reads it left to right (64). Not changed: no user report, and a change of operator order is a behaviour question.
- `MOD(0.3; 0.1)` shows 0.10, the floating remainder; the sheet engine's `fmod()` gives the same. Left with the sheet's.
- A list item right after a code fence or a list followed at once by a quote is no item in plain text; that follows `ws_text_blocks()` (render.php), as the screen draws it.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-calc-numbers.md
