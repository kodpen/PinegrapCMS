---
name: workspace-task-parts-assistants
description: A task's parts for Pinegrap AI and Claude (PP5d): the task change kind's due time, estimate, labels, column, checklist and cover; the task_file kind; POST /workspace/tasks/{id}/files
module: ws_task_files
---

## Why?
- Owner (2026-12-21, to the architect), after covers were put on the tester's tasks by hand: Pinegrap AI and Claude can put a picture on a task and change it as a person can.

## Which parts does the task change kind write?
- On an update only, beside title, status, dates and people (`pinegrap-ai-workspace-writes.md`): `due_time` HH:MM, `estimate_minutes`, `labels` (the whole set of label ids, `ids` of kind `label`, table `ws_labels`), `column` (a column id of its channel's board), `checklist_add` (one item's words), `item_checked` / `item_cleared` (an item counted from 0), `cover` (a picture the task tags, 0 the first picture, -1 none).
- A create sending a part is refused, naming it: `ws_task_create()` writes none of them (`ws_ai_ws_task_parts()`).
- Each is checked as its route checks it (`ws_ai_ws_task_parts_check()`): due time, estimate and labels by `ws_task_update_check()`; column `ws_task_set_stage_check()`; item added `ws_task_item_add_check()`; tick `ws_task_check_set_check()`; cover `ws_task_cover_check()`.
- Refused together: `column` with `status`; a checklist part with `description`; one item both ticked and cleared (`ws_ai_ws_task_parts_clash()`, pure).
- Written after the fields, in that order, each on the task as it is by then (`ws_ai_ws_task_parts_write()`); the cover already chosen writes nothing.
- A tick alone is a change, and one approved late is out of date: `workspace-change-moves.md`.
- The card shows labels by name (`ws_change_label_names()`); the record carries `__labels` and `__due_time` (`ws_change_record()`).

## How does a file get on a task?
- `POST /workspace/tasks/{id}/files` (tasks:write, dry run, an MCP tool): a form part `file`, `content_base64` with `name` (1 MB through MCP), or `file_id`, a file of the site the owner may open (a channel's or the file manager's, not in the Recycle Bin; `ws_task_file_source()` asks `ws_refs_resolve()`), posted as a copy. `cover` true chooses it. Answers 201 with the task.
- Written as the drawer's "Add a file": posted in the task's channel with `<#task:N>` for words, then `<#file:N>` on its own line at the description's end (`ws_task_file_tagged()`, pure), then the cover (`ws_task_file_add()`, `ws_task_file_add_check()` in `includes/fn/ws_task_files.php`).
- Refused: a task in no channel (422 on id), a channel the owner may not post in or a task they may not change (403), the upload checks, a description with no room for the tag, cover on a file that is no picture (422 on cover).

## What does Pinegrap AI use?
- Change kind `task_file` (create, tasks:write, under a leave "may"): `task_id`, `file_id` (an attachment of the conversation, a canvas saved as a picture), `cover`. Applied by the person through `ws_task_file_add()`; the change points at the task. The decision reads "A file was added to T-N on Claude's proposal."
- Not here: drawing the picture (`change_canvas`).

## Where is it tested?
- `tests/workspace_task_parts_test.php`.
