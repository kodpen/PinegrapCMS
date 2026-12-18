---
name: block-windows-drawing
description: The drawing of the block windows (workspace/block-windows-drawing/): which board shows which window, how a step uses it, what was not drawn, where it is once the plan has closed
---

## Where is it?
- `docs/memory/workspace/block-windows-drawing/`: the sheet `block-windows.html` (seven boards, their numbered change lists, the parts table), `block-windows-dark.jpg` and `block-windows-light.jpg`. Labels and lists are Turkish.
- Each board is a page of its own in the folder (`today.html`, `new-table.html`, `new-menu.html`, `new-close.html`, `new-calc.html`, `new-note.html`, `new-phone.html`), drawn with the product's stylesheets by relative path and `board.css`; `?theme=dark` or `?theme=light` picks the theme.
- Owner (2026-12-18): yes to the whole drawing (`workflow/decisions-made-workspace-79.md`). The plan: `plans/block-windows.md`.

## Which board shows what?
- 1: today's table window, for the difference (pins A to E).
- 2: the new table window: head, state, Undo and Redo, the main button, the bar, the formula line, the grid, the status line (lines 1 to 8).
- 3: a column's letter pressed and its menu; a formula cell chosen (lines 9, 10).
- 4: the closing question (lines 11, 12), the rule of issue #16180.
- 5: the Calculation window (lines 13 to 15). 6: the channel's "Write a note" window (lines 16 to 18). 7: the table window on a phone (lines 19 to 21).
- The table under the boards: each part's classes, measures and states, what does not change, the layout rules `board.css` adds.

## Which step builds which line?
- BW1: lines 1, 2 and 4 as the frame, on Checklist and Code block. Lines 11 and 12 are issue #16180.
- BW2: 13 to 15. BW5: 16 to 18.
- BW3: 1, 2, 4 to 10 and 19 to 21, without Undo, the moves and the paste. BW4: 3, the paste of line 7, the moves of line 9.

## How does a step use it?
- It opens the picture first (`Read` shows a JPEG) and builds its boards' parts in the drawing's order and words (`workflow/screen-follows-drawing.md`). Its "Screen check" ticks each number of its lines: built, or why not.
- The look's classes are the product's. `board.css` holds layout only; a step moves the rules of its part into `backend.src.css`.

## What was not drawn?
- The Checklist and Code block windows: the same head and closing rule (`plans/block-windows-screens.md`).
- The channel's "Add a table" window: it keeps its layout and takes only the closing rule.
- Undo's dim ends, a menu's shut rows, a paste that does not fit: in words in `plans/block-windows-table.md`.

## Where is it once the plan has closed?
- The close-out step deletes the folder and names here the commit that still holds it (`workflow/drawing-leaves-repo.md`).

Related: docs/memory/plans/block-windows.md, docs/memory/workflow/drawing-is-real.md, docs/memory/workflow/screen-follows-drawing.md
