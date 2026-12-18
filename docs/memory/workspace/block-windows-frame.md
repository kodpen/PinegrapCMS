---
name: block-windows-frame
description: The block windows' frame (BW1): modal() with a head option draws the document head in place of the title bar and the foot; Checklist and Code block on it; windowMain() names and gates the main button
---

## What does the frame look like?
- `modal(title, size, head)` in `assets/js/workspace_editor.js`: with `head` (`{kind, name, meta, main}`, and `rename`, `nameMax`, `undo` where the window has them) and `window.pgDocHead` loaded, the dialog's first child is `pgDocHead.build()`'s root and its second `div.dialog-body`. No `dialog-header`, no `dialog-footer`, no "Cancel"; the head's Close (Back on a phone) closes it.
- Without the head's script, or without `head`, the old frame stays: title bar, Cancel and the main button in the foot.
- The window hands its main button's action to `win.onMain(fn)`; on the old frame that call draws the foot (`footerButtons(win, onSave, label)`).

## What does the main button say?
- `windowMain(isNew, insertLabel)`: the caller's word for a new block ("Add to the note" from My Notes), "Add to the message" when it passes none, "Update" for a block opened again; icon `bi-check2`; always `gate: true`, so it is dim until something changed. It never asks. Tests: `tests/workspace_editor_block_windows_test.php`.
- The table keeps its foot until BW3 but takes its word from `windowMain()` too. Calculation is on the frame since BW2 (`block-windows-calc.md`).

## How does the head know about a change?
- `win.guard(reader)` stores the opening state; `input`, `change`, `click` and `keyup` in the body compare it again: "Unsaved changes" and a lit main button while it differs, nothing once it is back to the start.
- The closing question is issue #16180's fix, PR #16192 (`modal()`'s `hide` listener): a changed window asks, an unchanged one closes at once, the main button never asks.
- `win.watch(fn)` runs after each change: the checklist redraws its item count there. `win.changed()` runs the same check for a change made outside the body (a name renamed in the head).

## What do Checklist and Code block show?
- Checklist: tile `bi-ui-checks`, `pg-tone-blue`, the name "Checklist" as text, the item count as meta ("{var:1} list items" / "{var:1} list item", `checklist_count` / `checklist_count_one`; "{var:1} items" was not used, its Turkish names products).
- Code block: tile `bi-code-slash`, `pg-tone-gray`, the name "Code block" as text, no meta.
- Neither has Undo and Redo in the head. Their bodies, the block title field included, are as before.

Related: docs/memory/plans/block-windows.md, docs/memory/plans/block-windows-screens.md, docs/memory/workspace/block-windows-drawing.md
