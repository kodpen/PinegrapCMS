---
name: task-delete
description: Plan (owner 2026-12-21): a Workspace task is deleted to a bin and brought back for 30 days; steps TD1-TD3: the column and every reader, the screens, the API and the assistants
priority: 6
---

## Why?
- Owner (2026-12-21, `workflow/decisions-made-workspace-88.md`): a task made by mistake could not be removed; a task had no delete anywhere. He chose a delete that can be undone for 30 days and approved one column on `ws_tasks`.

## Which steps?
- TD1 (M) The column, the one gate and every reader.
- TD2 (M) The screens: "Delete" in the task menu, the undo, the "Deleted tasks" view.
- TD3 (S) The API, the webhooks and both assistants.

## What does TD1 change?
- A schema step of the open version: `ws_tasks.deleted_at` (date and time, empty for a live task) with the idempotent helpers, rerun twice on a dev database. No other column or table.
- `task_bin.php`: `ws_task_live_sql($alias)`, the one condition every reader of `ws_tasks` adds; `ws_task_delete_check()` (the task's maker, or who manages its channel; a personal task its maker), `ws_task_delete()`, `ws_task_restore()`, each a line of the task's history.
- A census first: every query that reads `ws_tasks` (about 94 in 70 files: lists, the board, My tasks, Today, the calendar, search, tags and `#` lists, counts, reminders, recurrences, flows, time and invoices, the digest, exports, the privacy readers, the API). Each takes the gate or is named with its reason. A test reads the source and fails on a reader without either.
- What a deleted task stops: reminders, its recurrence making the next one, its running timer, flows' triggers. A tag of it reads as a record that is gone.
- The sweep (`workspace_recurring_job.php`): after the site's bin time the task and its rows go (assignees, checklist, labels, links, notes, recurrence, time not on an invoice, file tags). A task with time on an invoice is kept with its reason.
- No screen. About 900 lines.

## What does TD2 change?
- The task menu ("⋯" of the task page and the Board card): "Delete", last, under a divider, in the danger colour, only for who may. The look's confirm dialog: "Delete this task?", "It can be brought back for 30 days.", "Delete" and "Cancel".
- After it the drawer shuts and a toast says "Task deleted" with "Undo".
- "Deleted tasks": one more view of the Tasks screen's and a channel's Tasks tab's filter, shown to who may delete: the rows with who deleted and when and the days left, "Restore" on each, "Delete for good" in the row's menu with its own confirm. Empty: "No deleted tasks."
- Copied from Design examples; screen check on a sandbox, phone and desktop, both themes. After TD1. About 700 lines.

## What does TD3 change?
- `DELETE /workspace/tasks/{id}`, `POST /workspace/tasks/{id}/restore`, `deleted=1` on the list; dry run; MCP tools. Deleting for good is a person's own, no MCP tool.
- Webhooks `task.deleted` and `task.restored`.
- Pinegrap AI: `delete_task` through the leave card, asked every time; Claude through the route, by the two-way rule of `workflow/decisions-made-product-272.md`.
- After TD1. About 500 lines.

## Order?
- TD1 first; TD2 and TD3 after it, side by side.

## Close-out (with the last step)
- `workspace/` gets a file for the bin and the reader rule; `decisions-made-workspace-88.md` "Is it built?" gets the PRs; this file is deleted.
