---
name: block-windows
description: Plan (owner 2026-12-18): the table, calculation, checklist, code block and document windows take the document head, the table window the Excel editor's bar and grid with Undo; steps BW1-BW6
priority: 6
---

## What is it for?
- Owner (2026-12-18, poll of agent channel message 3407): `workflow/decisions-made-workspace-79.md`.
- The drawing: `workspace/block-windows-drawing/` (`workspace/block-windows-drawing.md`). The same in words: `plans/block-windows-screens.md` (BW1, BW2, BW5) and `plans/block-windows-table.md` (BW3, BW4). Where the two differ the drawing wins.

## What holds for every step?
- The windows are `openTable()`, `openCalc()`, `openChecklist()` and `openCode()` of `assets/js/workspace_editor.js` (frame `modal()`, foot `footerButtons()`) and the channel's "Write a note" window of `assets/js/workspace_channel_notes.js`. Both ride in a bundle: edited in the source, never built in a PR.
- What a block stores stays: its markup, the formulas and the server's sums, 12 columns × 200 rows, how a title finds its block, the right-click menu. No schema, no new route.
- The grid and the bar take the Excel editor's classes as `backend.src.css` has them (`office-format`, `office-pane`, `office-sheet`, `office-head`, `office-head-menu`, `office-note office-status`). The window keeps its own model and does not call `pgOfficeView`.
- The only new rules are layout, named in the last row of the drawing's parts table (`board.css`). No colour, radius or text size is added.
- Where `window.pgDocHead` is not loaded a window keeps today's frame.
- Texts through `t()` and `lang()`, Turkish by `tools/tr_add.php` in the drawing's words. A word the head has (`pg_doc_head_words()`) is not added again.
- A step opens its boards first and ticks their numbers in its "Screen check": both themes, 1440 and 390 px, from My Notes and from a channel's writing box, a new block and one opened again.

## The steps (claim as `[plan:block-windows] BW1 — …`)
A `free` line that names a condition is given out once it holds. Issue #16180 (a window that closes and drops what was typed) is a `bug` of its own and changes the same files: nothing here starts before its PR has landed.

- BW1 (M) `free` after issue #16180 is closed: the frame, on Checklist and Code block. Tests of the main button's word and gate, red first. Boards 2 (lines 1, 2, 4) and 4.
- BW2 (M) `free` after BW1: the Calculation window. Board 5, lines 13 to 15.
- BW3 (L) `free` after BW2: the table window in its new parts, with today's functions only. Boards 2, 3 and 7: lines 1, 2, 4 to 10 and 19 to 21, but Undo, moving and pasting into the grid. The two faults #16192 named at 390 px go with today's row and grid (the grid past the window's edge, two dividers side by side): the "Screen check" says so.
- BW4 (M) `free` after BW3: Undo and Redo, moving a row or a column, pasting cells into the grid. Tests of the three, red first. Lines 3, 7 and 9. Also: the head's Title can be emptied where a block's title is optional (Calculation, table): empty stores no title and shows the placeholder; a file's name keeps today's rule (#16252 named it).
- BW5 (M) `free` after issue #16180 is closed: the channel's "Write a note" window. Board 6, lines 16 to 18. Another file than BW1 to BW4: it runs beside them.
- BW6 (S) after all: close-out. `workspace/workspace-block-windows.md` written from the steps' memory files, the memory files that tell today's windows corrected, the drawing's folder deleted and its commit named in `workspace/block-windows-drawing.md`, the `[NEW]` line named, this plan's three files deleted.

Related: docs/memory/plans/block-windows-screens.md, docs/memory/plans/block-windows-table.md, docs/memory/workspace/block-windows-drawing.md, docs/memory/workflow/decisions-made-workspace-79.md
