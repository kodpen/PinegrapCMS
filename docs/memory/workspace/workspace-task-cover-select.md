---
name: workspace-task-cover-select
description: The task menu's "Select a cover…": its Add / Select menu, the cover box, "From the file manager" (the paperclip's picker), how a picture is added and chosen, the toast
---

## What does "Select a cover…" open?
- A small menu (`ctxMenu()`, a sheet on a phone) headed "Select a cover" or "Change the cover": "Add" (from this device) and "Select" (an existing picture). Select is left out only when the task has no file and the screen has no file manager picker (`PGWsTaskCover.choices()`).
- "Add" opens the device's file chooser at once (pictures only, the upload ceiling).
- "Select" reads the task (`ws_task_get`): with pictures, the box "Cover": tiles three a row, nine at most, the cover shown ringed with a tick, "From the file manager", then "No cover". No picture: the file manager's picker at once; without the picker, the toast "This task has no picture yet: Add one from this device." (`selectPlan()`).
- Owner (2026-12-12, agent channel message 1943, `workflow/decisions-made-workspace-70.md`): the row offers Add and Select, and Select includes the file manager. Before, the row only uploaded: the box had "Upload a picture" and no way to an existing file.

## Where does "From the file manager" come from?
- The paperclip's picker (`window.pgPicker`, kind `channel_file`), printed in the channels, flows and mail modes only, so My Tasks offers no file manager. Same closed folders and refused files (`ui/picker-site-lists.md`); a file that is not a picture by name is refused with "Choose a picture: jpg, png, gif, webp or avif.".

## How is the picture added and chosen?
- An upload goes as the drawer's "Add a file" (`ws_attach` with the task's tag); a picked file as the paperclip's (`ws_library_attach`, a copy posted into the task's channel; its answer carries the copy's `file_id`). Both then `ws_task_save` with only `description` (the tag appended; a clash asks as the drawer does), then `ws_task_cover`, unless the new picture already shows (a press on the cover shown would take it off). One path: `addAndCover()` in `workspace_task_cover.js`.
- "No cover" presses the cover shown again: `ws_task_cover_pressed()` stores -1. No route or column was added.

## What does the toast say?
- "Cover added to T-139", "Cover changed", "Cover removed"; while "Show covers" is off (`html.ws-covers-off`) it adds "Covers are hidden: Filter › Show covers".

## Where is it tested?
- `tests/workspace_task_cover_menu_test.php`: the Add/Select entries, what Select opens, the file manager path, the strings.

Related: docs/memory/workspace/workspace-board-card-menu.md, docs/memory/workspace/workspace-task-files-cover.md, docs/memory/workspace/workspace-file-manager-files.md
