---
name: task-window-third-look
description: Plan (owner 2026-12-20): the task window drawn again for a phone and the desktop; a checklist row's words take the row, "Make a task" in a row menu on a phone, the writing box's buttons; step TW1
---

## Why?
- Owner (2026-12-20, agent channel message 4737, a phone's picture of a task): "görev ekranını mobil için kontrol edelim plana ekleyelim. Görev penceresi hem masaüstü hem mobil için bir kez daha cizilsin".
- The look on a sandbox (390 and 1440 px, both themes) found: a checklist row holds the words, "who · when" and "Make a task" as three columns, 75 px for the words on a phone and half the drawer on a desktop; "Save" is off the screen while the description is written on a phone; a row a finger touched keeps its gray ground.
- Asked with the drawing (poll 333), the owner chose "Evet, çizimdeki gibi" (`workflow/decisions-made-workspace-87.md`).

## TW1: the checklist row, its menu on a phone, the writing box
- Drawing: `workspace/workspace-task-window-drawing/`, boards C, D, E and G, its seven numbered lines. Its `overlay.css` holds the rules: they move into `backend.src.css` as they stand, beside "A task's own checklist in its drawer".
- Where: only a task's own list in the task window (`.ws-tr-desc-text .ws-check`); a channel message's checklist is not touched.
- The row, both widths: a grid of two columns, `minmax(0, 1fr)` and `auto`, 8 px between them, no gap between its lines. Column one: the box (20 px) and the words, the box level with the first line, 7 px above and under; under the words "who · when" (`.ws-check-who`, starting under the words, free to wrap). Column two: the end part, level with the first line.
- The end part under a pointer, from 576 px: as today, the pill "Make a task" in words on hover and focus, its width kept; an item made into a task shows its tag there.
- The end part on a screen that cannot point (`hover: none`) or under 576 px: no pill. A `.pg-icon-button` "⋯" (`bi-three-dots`, `--pg-fg-3`, labelled "Item actions") only where the pill would be.
- "⋯" opens the page's picker (`openPicker()` in `workspace_task_read.js`) anchored to it: a `.ws-tr-pick-label` with the item's words on one line, cut with an ellipsis, then one `option()` row, `bi-check2-square` and "Make a task", doing what the pill does. Esc and the scrim close it and the focus returns to "⋯". An item made into a task shows its tag under the words and no "⋯".
- The row's gray ground on hover is drawn only inside `@media (hover: hover)`.
- The description's writing box under 576 px: `.ws-tr-desc .ws-note-actions` wraps, `.ws-grow` breaks the line; the tools stay on the first line, "Cancel" and "Save" stand on the second, at the right. The drawer's body does not scroll sideways at 375 px.
- Unchanged: everything else of the window (the sheet names it).
- Files: `assets/css/backend.src.css`, `includes/workspace/render.php` (`ws_check_task_html()`), `assets/js/workspace_task_read.js`. How the pill and "⋯" share the markup is the worker's call. About 300 product lines; no schema.
- Tests: `tests/workspace_subtasks_test.php` for the row as drawn (the pill, "⋯", the tag); the new text through `tools/tr_add.php`.
- Screen check on a sandbox at 375, 390 and 1440 px, dark and light, the sheet's seven lines ticked; also a reader who may not change the task (no end part).

## Order?
- One step, one worker. Development is paused (owner, 2026-12-20, agent channel message 4734): a coordinator gives it out when work starts again.

## Close-out (with TW1)
- `workspace/workspace-task-page-under-chips.md` and `workspace-subtasks.md` say the row as built; the drawing's folder is deleted and `workspace-task-window-drawing.md` names the commit that holds it (`workflow/drawing-leaves-repo.md`); this file is deleted.

Related: docs/memory/workspace/workspace-task-window-drawing.md, docs/memory/workflow/decisions-made-workspace-87.md, docs/memory/workspace/workspace-task-page-under-chips.md, docs/memory/workspace/workspace-subtasks.md
