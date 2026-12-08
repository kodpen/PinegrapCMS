---
name: bug-hunt-areas-conversation-sums
description: Bug hunt of the sums worked out over a conversation (includes/workspace/calc.php, 2026-12-08, PR #14285): four faults fixed, what read clean, what was left
---

## Which area and files?
- `conversation-sums` of `bug-hunt-areas-13.md`: `includes/workspace/calc.php` with `tests/workspace_calc_test.php` and `tests/workspace_calc_numbers_test.php`. The earlier hunt of the same file: `bug-hunt-areas-workspace-calc.md` (PR #13602).

## What was fixed (PR #14285)?
- A cell named alone in SUM, AVERAGE, MIN, MAX, COUNT, PRODUCT, MEDIAN, AND or OR counted an empty cell as nought and words as `#VALUE!`: `=AVERAGE(A2; A3)` with A3 empty halved A2, while `A2:A3` left it out.
- Now `ws_calc_evaluate()` now reads such a cell as a range of that cell (a range token with `true` as its fourth item), as the sheet's engine does (`platform/office-formula-engine.md`); the formula's own cell stays `#CYCLE!`, a cell past the limits `#REF!`. Outside these functions an empty cell is still nought.
- A name in a hesap block matched case only by PCRE's rules, which keep İ from i and ı from I: `indirim` or `İNDİRİM` for `İndirim` was `#REF!`, and a later `indirim` line did not replace `İndirim`. Names are keyed by `ws_calc_name_key()` and `ws_calc_bind_spans()` reads I, ı, İ and i as one letter, as `ws_calc_fold()` already folds workflow-table column names.
- A line ending in "=" kept the brackets of the words it took out: `Rent (monthly) 15000 + 750 =` showed `#ERROR!`. `ws_calc_inline()` drops a bracket pair left empty.
- A figure inside a word was read as a figure: `Q4 sales 100 + 200 =` showed `#ERROR!`, `Room B12: 40 * 3 =` divided 12 by 40. A word now takes the figures written in it, and a colon right after such a word is the word's. `3x450` and `3 x450` still multiply.

## What read clean?
- Figures in both languages, signs and shares, the operator order, comparisons, IF/IFERROR, the rounding functions, PMT and INSTALLMENT, groups and their functions, hidden lines and groups, the fence settings and units, names passed to later blocks and tables, `ws_calc_live()`, the plain text of blocks, tables and code, cycles, the 200-row and 26-column limits, every template in English and Turkish.
- A bracket nesting of 100,000 levels works out without a crash on PHP 8.3.

## What was left, and why?
- A colon between two figures divides (`Day 2: 150 + 200 =` is 200.01): the written rule of `ws_calc_inline()` ("12:30" too); telling a label's colon from a division is a behaviour question.
- COUNT passes an error on (`=COUNT(A2:A3)` with A3 `#DIV/0!`), where Excel and the sheet's engine count past it: rare, and the range resolver gives the first error for the whole range.
- `2^3^2` stays 512 (`bug-hunt-areas-workspace-calc.md`).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-workspace-calc.md, docs/memory/workspace/workspace-calc-numbers.md
