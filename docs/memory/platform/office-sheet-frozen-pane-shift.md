---
name: office-sheet-frozen-pane-shift
description: What an inserted or deleted row or column does to an .xlsx sheet's frozen pane: the frozen part grows and shrinks with a line inside it; the first scrolling cell is a scroll position
module: office_shift
---

## What does a line inserted or deleted inside the frozen part do?
- Architect (2026-12-18, agent channel message 3689), asked for the fix of issue #16426. The same for rows (`ySplit`) and columns (`xSplit`).
- An insert inside the frozen part (at a line not past the split) makes the split one larger: a row inserted at row 1 of a sheet with Freeze top row leaves two frozen rows, the new one and the header. An insert under the frozen part leaves the split.
- A delete inside the frozen part makes the split one smaller, never under 1: when the only frozen line is deleted, the next line is the frozen one. A delete never takes a pane out.
- Why: the person keeps the header frozen. A range already moves as Excel moves it (`office-sheet-rows-columns.md`), and a frozen part that grows with a line put inside it is that rule for a pane. Not tried in an Excel that day.

## What happens to the first scrolling cell?
- A frozen pane's `topLeftCell` is where the scrolling part stands, not a reference to content: it keeps its number on an insert and on a delete.
- Two corrections: a pane that was not scrolled (the cell directly past the split) is not scrolled after (directly past the new split); the cell is never inside the frozen part.
- Before: `pg_office_shift_pane()` moved it like a reference, so a row inserted at or under a frozen header saved `A3` and the file opened with a row out of sight (issue #16426).

## What follows in the grid?
- `shiftSheet()` of `pg_office_view.js` gives the same count before the save, so the rows are pinned at once. Unfreeze rows takes the whole pane off, as before (`office-sheet-sizes-grid.md`).
- Not in the code on 2026-12-18; given out with the fix of issue #16426 as one PR, red test first in `tests/office_shift_test.php`. Its PR corrects the pane line of `office-sheet-rows-columns.md` and the two lines of `office-sheet-rows-columns-hunt.md` that say the frozen row count stays, and removes this line.

Related: docs/memory/platform/office-sheet-rows-columns.md, docs/memory/platform/office-sheet-rows-columns-hunt.md, docs/memory/platform/office-sheet-sizes.md, docs/memory/platform/office-sheet-sizes-grid.md
