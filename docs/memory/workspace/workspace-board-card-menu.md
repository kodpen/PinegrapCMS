---
name: workspace-board-card-menu
description: A task's cover and labels from the card (BE1, #15126): the Board card's "⋯", the task menu's "Add a cover…" and "Labels…", the cover box, the floating label picker, the toast
---

## What does a Board card offer?
- A "⋯" (`.ws-cb-more`, 26 px) at the right end of the card's first line, after the priority chip, for a task the reader may change (`can_edit`). It opens the menu the right mouse button opens, under the button. Hidden at rest, shown while the card is pointed at or holds the focus; its room is always kept. Under 768 px and on touch screens always shown, a 40 px target.
- Drawn in `cardNode()` (`workspace_board_channel.js`), so My Tasks' Board has it too; a workflow table's row card does not.

## Which rows does the task menu add?
- `taskMenu()` (`workspace.js`) adds after "Open the task", under a hairline, "Add a cover…" ("Change the cover…" while the card shows one, `task.cover`) and "Labels…", for `task.can_edit` (`PGWsTaskCover.rows()`). The List view, My Tasks and My Tasks' Board pass `can_edit`; places that pass none (Planning Board, calendar) show neither row.
- The task drawer's own "⋯" leaves them out (`opts.noEase`): the drawer has "Files" and "Labels".

## What does "Add a cover…" open?
- A task with `files_count` 0 opens the file chooser at once; otherwise the task is read (`ws_task_get`) and, with pictures, a box "Cover": tiles three a row, nine at most, the cover shown ringed with a tick, "Upload a picture", then "No cover". No pictures: the chooser.
- An upload goes as the drawer's "Add a file": `ws_attach` with the task's tag, then `ws_task_save` with only `description` (the tag appended; a clash asks as the drawer does), then `ws_task_cover`, unless the new picture already shows (a press on the cover shown would take it off).
- "No cover" presses the cover shown again: `ws_task_cover_pressed()` stores -1. No route or column was added.
- The toast: "Cover added to T-139", "Cover changed", "Cover removed"; while "Show covers" is off (`html.ws-covers-off`) it adds "Covers are hidden: Filter › Show covers".

## What does "Labels…" open?
- The drawer's picker (`PGWsTaskLabels.float()`, `picker()` with stand-in drawer parts) in a floating box 280 px wide under the card, over it when there is no room. A tick saves at once and the board redraws the card behind the box.

## How do the floating boxes behave?
- `PGWsTaskCover.floatBox()`: fixed, by the card the menu was opened on (`ctxSource`, set by `onContext()` and the "⋯" through `k.menuSource()`), found again by `data-ws-cb-card` after a redraw. Esc closes and gives the focus back; a press outside closes. Under 768 px a sheet from the bottom edge over a scrim.

## What does reaching them from the card never do?
- Owner (2026-12-11, `workflow/decisions-made-workspace-68.md`): add a table, a column or an API route. The cover is `ws_tasks.cover_file_id` chosen by `ws_task_cover`, a file is added as the drawer's "Add a file", labels are written by `ws_task_labels` and `ws_label_save`. No board background.
- Change what the task drawer offers, the card's parts of `workspace-board-depth-drawing.md`, "Show covers", or the task menu's other rows.

## Where is it tested?
- `tests/workspace_task_cover_menu_test.php`: the rows, the tiles, the toast's words, picture names, the strings and the places, in Node.

Related: docs/memory/workspace/workspace-task-files-cover.md, docs/memory/workspace/workspace-board-ease-drawing.md, docs/memory/workspace/workspace-board-places.md
