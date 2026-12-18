---
name: workspace-block-windows
description: The writing box's block windows (table, calculation, checklist, code block) and the channel's "Write a note" under the document head: which PR built what, where each part's rules are, what stays
---

## What are the block windows?
- `openTable()`, `openCalc()`, `openChecklist()` and `openCode()` in `assets/js/workspace_editor.js`, opened from a writing box's tools in My Notes and in a channel; and the channel's "Write a note" (Insert › "Document", `write()` in `assets/js/workspace_channel_notes.js`).
- Owner (2026-12-18): all of them take the document head; the table window takes the Excel editor's parts with Undo, moving and pasting (`workflow/decisions-made-workspace-79.md`).

## Which PR built which part?
- #16192 (issue #16180): a changed window asks before it closes (`workspace-windows-unsaved-close.md`).
- #16235 (BW1): the frame, `modal(title, size, head)`, the main button's word (`windowMain()`), Checklist and Code block on it (`block-windows-frame.md`).
- #16252 (BW2): the Calculation window (`block-windows-calc.md`).
- #16310 (BW3): the table window in the Excel editor's bar, formula line, grid, letter and number menus, status line, phone (`block-windows-table-window.md`).
- #16355 (BW4): the table's Undo and Redo, moving a row or column, pasting cells into the grid; a title emptied in the head (`block-windows-table-history.md`).
- #16232 (BW5): the channel's "Write a note" window (`write-note-window.md`).

## What do all of them share?
- With `window.pgDocHead` loaded: the head (tile, name, meta, state, Undo and Redo where the window has a history, the main button, Close; Back on a phone), then the body. No title bar, no foot, no "Cancel".
- Without the head's script: the old frame (title bar, "Title" field, "Cancel" and the main button in the foot); the bodies are the new ones either way.
- The main button: "Add to the note" from My Notes, "Add to the message" from a writing box, "Update" for a block opened again; dim until something changed; it never asks. "Write a note" keeps its split button ("Save as a note", "Send as Word").
- The table and Calculation have the block's title as the head's name ("Untitled table", "Untitled calculation" while empty; empty stores no `::: ` line). Checklist and Code block keep their "Title" field in the body.

## What did not change?
- What a block stores: its markup, the formulas and the server's sums, 12 columns × 200 rows, how a title finds its block, the right-click menu. No schema, no new route.
- The table window keeps its own model: it uses the Excel editor's classes (`office-format`, `office-pane`, `office-sheet`, `office-head`, `office-head-menu`, `office-note office-status`), never `pgOfficeView`.
- The channel's "Add a table" window (`workspace_table_window.js`) kept its layout and took only the closing rule.

## Where is the drawing?
- Deleted at the close-out; in git at `60be553614` (`block-windows-drawing.md`).

## What checks it?
- `tests/workspace_editor_block_windows_test.php` (main button, the table history's pure functions, the wiring), `tests/workspace_windows_unsaved_test.php`.

Related: docs/memory/workspace/block-windows-frame.md, docs/memory/workspace/block-windows-table-window.md, docs/memory/workspace/write-note-window.md, docs/memory/workflow/decisions-made-workspace-79.md
