---
name: task-bin-hunt
description: Bug hunt of deleting a Workspace task (2026-12-21, PR #17398): nine faults fixed, what read clean, what was left
module: ws_task_bin
---

## What was fixed?
- A reminder that had gone went again after a delete and a restore: the delete cleared `reminded_at`.
- The unread notification of a deleted task kept counting on My Tasks and the bell, with no list showing it.
- A deleted sub-task that was done stayed counted in its parent's progress.
- In a channel the card of a deleted task stayed live on open screens and was an empty message after a reload; its menu had no "Delete".
- "Dependencies" named a deleted blocker "A task you cannot see", and the API's `blocked_by` / `blocks` gave its id, which the API then refused on a write. `ws_task_links_map()` leaves out a binned other end; `ws_task_link_ids()` keeps it for the writes, so a restore finds the link.
- On a phone the question "Delete this task?" stayed over the screen after a quick press: Bootstrap drops `hide()` while a dialog opens. `ask()` uses `pgUI.dialog.hide()`; true of every question of the Workspace.
- "Deleted tasks": a late answer drew over another view, the counts stood still after a restore, a row somebody else had restored stayed.
- "Deleted tasks" and `?deleted=1` read the last 500 binned tasks of everybody before asking whose they are; `ws_task_bin_mine_sql()` narrows the read itself.

## What read clean?
- Who may delete, restore and delete for good, on the panel and the API; escaping of titles; the Undo toast; a repeating task; a link to a deleted task ("That task could not be found."); two people deleting at once (one line, one webhook); the webhook payloads.

## What was left?
- `ws_task_brief()` still gives a deleted parent, so My Tasks says "Part of" its number until it is deleted for good.
- The menus on the calendar, the planning board and the timeline carry no "Delete"; the task page they open does.
- A label's count of tasks counts deleted ones, as a task field's does: a restore brings them back.

Related: docs/memory/workspace/task-bin.md, docs/memory/workspace/task-bin-screens.md
