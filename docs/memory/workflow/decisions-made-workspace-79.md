---
name: decisions-made-workspace-79
description: Decisions made, workspace part 79 (2026-12-18): the block windows take the document head, the table window the Excel editor's parts with Undo, moving and pasting; a changed window asks first
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-78.md`.

## How are the windows that add a table, a calculation or a document drawn, and how do they close? (owner, 2026-12-18, poll of agent channel message 3407)
- Before: each window had a plain title bar, a "Title" field, a tool row of its own and a foot with "Cancel"; the table window's grid was its own and had no Undo. The close button, Escape, "Cancel" and a press outside closed without asking and dropped what was typed (issue #16180).
- Asked with the drawing `workspace/block-windows-drawing/` (seven boards; in git at `60be553614`). Offered: all of it; the table window only, with Calculation and "Write a note" kept as they are but for the closing rule. Owner: "Evet, böyle yapılsın".
- So: the table window takes the document head, the Excel editor's bar, grid and letter and number menus, and gains Undo and Redo, moving a row or a column and pasting copied cells into the grid. All it does today stays: rows and columns, alignment, the ready formulas, the total row, copying a formula down, the formula line, the right-click menu, 12 columns × 200 rows.
- Calculation and the channel's "Write a note" take the same head: the name is written in place, the main button stands in the head, the foot goes. Checklist and Code block take the head too.
- A changed window asks before it closes by the close button, Escape or a press outside: "Close without saving?", with "Cancel" back to the window and "Discard the changes". Unchanged, it closes at once; the main button never asks. This part is a `bug` of its own and waits for nothing.
- What a note or a message stores does not change. No schema.
- The architect's, not his: the steps and their order (plan block-windows, closed: `workspace/workspace-block-windows.md`), the Checklist and Code block tiles, what a paste does at the table's limits, a move that does not rewrite a formula.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/workspace-block-windows.md, docs/memory/workspace/block-windows-drawing.md
