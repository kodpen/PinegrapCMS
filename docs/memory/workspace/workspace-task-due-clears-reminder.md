---
name: workspace-task-due-clears-reminder
description: Clearing a Workspace task's due date clears its reminder, due time and "Remind on every repeat"; a new reminder without a date is still refused; the line the task page and the drawer show
---

## What is the rule?
- Architect (2026-12-13): clearing the due date clears the reminder and due time; a new reminder without a date is still refused.
- `ws_task_reminder_clears_with_due($data, $current, $due)` (reminders.php, pure): true when the write clears the date of a task that has one and `remind_minutes` is absent, empty or equal to the stored value.
- `ws_task_reminder_check()` (pure, called by `ws_task_reminder_validate()`) then cleans `due_time` and `remind_minutes` to null and sets `cleared` when a reminder was stored.

## What refuses still?
- A filled reminder other than the stored one, given to a task with no date or whose date the write clears: "A reminder needs a due date." on `remind_minutes`.
- A new task with a reminder and no date: the same refusal.

## How is it written?
- `ws_task_validate()` returns `reminder_cleared`; `ws_task_update()` writes the nulls, runs `ws_task_reminder_sync()` (takes `remind_at` off), turns the series' `remind_each` off with `ws_task_reminder_series_set($task['id'], false)` and returns `reminder_cleared`.
- The `ws_task_save` action skips the drawer's `remind_each` when the reminder was cleared, and answers `reminder_cleared`.
- The API and MCP (`workspace.tasks.update`) go through the same path: the answer has `due_time` and `remind_minutes` null.

## What does the person see?
- The task page and the task drawer (one view for an existing task, `workspace_task_read.js`): after the save, a quiet line under the chips, "The reminder was removed with the due date." (`remind_removed_with_due`, a bell-slash icon, `role="status"`), from `reminder_cleared` in the `ws_task_save` answer. The reminder chip is gone and its box opens empty.
- The older form in `workspace.js` (used when the read view is not loaded) puts the same sentence in its "Task saved" toast.

## Why?
- Before, clearing the date of a task with a reminder was refused with "A reminder needs a due date.": the drawer sends the stored reminder back with every save, so the person had to delete the reminder first and was not told so.

## Test
- `tests/workspace_task_reminder_due_cleared_test.php`.
