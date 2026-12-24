---
name: workspace-task-parts-assistants
description: A task's parts for Pinegrap AI and Claude (PP5d): the task change kind's cover and column; the task_file kind; POST /workspace/tasks/{id}/files
module: ws_task_files
---

## Why?
- Owner (2026-12-21, to the architect), after covers were put on the tester's tasks by hand: Pinegrap AI and Claude can put a picture on a task and change it as a person can.

## Which parts does the task change kind write?
- All of them, for a new task and one that is there, several items in one change: `assistant-whole-task.md`. `cover` (a picture the task tags, 0 the first picture, -1 none) and ticks only on a task that is there.
- `column` with a `status` of another column is refused; so is one item both ticked and cleared.
- Written in one save of the fields, then the column, the ticks, the tasks it waits for and the cover; the cover already chosen writes nothing.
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
