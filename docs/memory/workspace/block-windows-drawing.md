---
name: block-windows-drawing
description: The drawing of the block windows (deleted at the close-out, in git at 60be553614): which board showed which window, which step built which line, what was not drawn
---

## Where is it?
- Deleted with the plan's close-out (`workflow/drawing-leaves-repo.md`); in git at `60be553614` as `docs/memory/workspace/block-windows-drawing/`: the sheet `block-windows.html` (seven boards, their numbered change lists, the parts table), `block-windows-dark.jpg`, `block-windows-light.jpg`, one page per board (`today.html`, `new-table.html`, `new-menu.html`, `new-close.html`, `new-calc.html`, `new-note.html`, `new-phone.html`) and `board.css`. Labels and lists are Turkish.
- Read it with `git show 60be553614:docs/memory/workspace/block-windows-drawing/block-windows-light.jpg > /tmp/x.jpg`.
- Owner (2026-12-18): yes to the whole drawing (`workflow/decisions-made-workspace-79.md`). What was built: `workspace-block-windows.md`; the built windows are the reference now.

## Which board showed what?
- 1: the old table window, for the difference (pins A to E).
- 2: the new table window: head, state, Undo and Redo, the main button, the bar, the formula line, the grid, the status line (lines 1 to 8).
- 3: a column's letter pressed and its menu; a formula cell chosen (lines 9, 10).
- 4: the closing question (lines 11, 12), the rule of issue #16180.
- 5: the Calculation window (lines 13 to 15). 6: the channel's "Write a note" window (lines 16 to 18). 7: the table window on a phone (lines 19 to 21).

## Which step built which line?
- BW1 (#16235): lines 1, 2 and 4 as the frame, on Checklist and Code block. Lines 11 and 12: issue #16180, PR #16192.
- BW2 (#16252): 13 to 15. BW5 (#16232): 16 to 18.
- BW3 (#16310): 1, 2, 4 to 10 and 19 to 21, without Undo, the moves and the paste. BW4 (#16355): 3, the paste of line 7, the moves of line 9.

## What was not drawn?
- The Checklist and Code block windows: the same head and closing rule, their bodies unchanged (`block-windows-frame.md`).
- The channel's "Add a table" window: it kept its layout and took only the closing rule.
- Undo's dim ends, a menu's shut rows, a paste that does not fit: decided in words (`block-windows-table-history.md`, `block-windows-table-window.md`).

Related: docs/memory/workspace/workspace-block-windows.md, docs/memory/workflow/drawing-leaves-repo.md, docs/memory/workflow/decisions-made-workspace-79.md
