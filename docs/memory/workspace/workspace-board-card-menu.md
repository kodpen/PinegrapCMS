---
name: workspace-board-card-menu
description: A task's cover and labels from the card (BE1, #15126): the Board card's "⋯", the task menu's "Select a cover…" and "Labels…", the floating label picker, the boxes
---

## What does a Board card offer?
- A "⋯" (`.ws-cb-more`, 26 px) at the right end of the card's first line, after the priority chip, for a task the reader may change (`can_edit`). It opens the menu the right mouse button opens, under the button. Hidden at rest, shown while the card is pointed at or holds the focus; its room is always kept. Under 768 px and on touch screens always shown, a 40 px target.
- Drawn in `cardNode()` (`workspace_board_channel.js`), so My Tasks' Board has it too; a workflow table's row card does not.

## Which rows does the task menu add?
- `taskMenu()` (`workspace.js`) adds after "Open the task", under a hairline, "Select a cover…" ("Change the cover…" while the card shows one, `task.cover`) and "Labels…", for `task.can_edit` (`PGWsTaskCover.rows()`). The List view, My Tasks and My Tasks' Board pass `can_edit`; places that pass none (Planning Board, calendar) show neither row.
- The task drawer's own "⋯" leaves them out (`opts.noEase`): the drawer has "Files" and "Labels".

## What does "Select a cover…" open?
- "Add" (from this device) and "Select" (the task's pictures, the file manager); the cover box, the writes and the toast: `workspace-task-cover-select.md`.

## What does "Labels…" open?
- The drawer's picker (`PGWsTaskLabels.float()`, `picker()` with stand-in drawer parts) in a floating box 280 px wide under the card, over it when there is no room. A tick saves at once and the board redraws the card behind the box.

## How do the floating boxes behave?
- `PGWsTaskCover.floatBox()`: fixed, by the card the menu was opened on (`ctxSource`, set by `onContext()` and the "⋯" through `k.menuSource()`), found again by `data-ws-cb-card` after a redraw. Esc closes and gives the focus back; a press outside closes. Under 768 px a sheet from the bottom edge over a scrim.

## What does reaching them from the card never do?
- Owner (2026-12-11, `workflow/decisions-made-workspace-68.md`): add a table, a column or an API route. The cover is `ws_tasks.cover_file_id` chosen by `ws_task_cover`, a file is added as the drawer's "Add a file" (or, since 2026-12-12, as the paperclip's "From the file manager"), labels are written by `ws_task_labels` and `ws_label_save`. No board background.
- Change what the task drawer offers, the card's parts of `workspace-board-depth-drawing.md`, "Show covers", or the task menu's other rows.

## Where is it tested?
- `tests/workspace_task_cover_menu_test.php`: the rows, the tiles, the toast's words, picture names, the strings and the places, in Node.

Related: docs/memory/workspace/workspace-task-cover-select.md, docs/memory/workspace/workspace-task-files-cover.md, docs/memory/workspace/workspace-board-ease-drawing.md, docs/memory/workspace/workspace-board-places.md
