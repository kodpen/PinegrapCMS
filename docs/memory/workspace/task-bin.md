---
name: task-bin
description: The bin of Workspace tasks (11.0.338, PR #17253): ws_tasks.deleted_at, the one gate ws_task_live_sql() every reader adds, who may delete, what a deleted task stops, the sweep, the census test
module: ws_task_bin
---

## Why is there a bin?
- A task made by mistake could not be removed anywhere, only set to "Cancelled". The owner chose a delete undone within the bin time and one column for it (`workflow/decisions-made-workspace-88.md`). Built in three PRs: #17253 the column, the gate and every reader; #17274 the screens (`task-bin-screens.md`); #17275 the API, webhooks and assistants (`workspace-api-task-bin.md`).

## Where does a deleted task go?
- Its row stays; `ws_tasks.deleted_at` (INT, Unix time, 0 for a live task) is set by `ws_task_delete()` in `includes/fn/ws_task_bin.php`. Step 11.0.338 (`upgrade_2026_11_0_ws_task_deleted_at()`) adds the column; no other column or table (`workflow/decisions-made-workspace-88.md`).
- `ws_task_restore()` sets it back to 0. Who deleted is not stored: the delete writes a system line in the task's channel (tied to the task) and a Site Log line, with the title written out.

## How does a reader leave binned tasks out?
- Every query that reads `ws_tasks` adds `ws_task_live_sql($alias)`: `(t.deleted_at = 0)`, `1 = 1` before the step has run (`ws_task_bin_ready()`). `ws_task()` takes it, so every screen, API route and flow box reading one task sees a binned one as gone; `ws_task_binned()` alone reads the bin.
- `tests/workspace_task_bin_census_test.php` reads the source: a function with `FROM`/`JOIN ws_tasks` in a string and fewer gate calls than reads fails, unless it is in `workspace_task_bin_census_allowed()` (reads the bin on purpose, with the reason) or `_shared()` (one gated condition serves its reads). A new reader takes the gate or a line there.
- A table name passed as a value is not seen by the census: the dashboard's Meetings box (`pg_dashboard_v2_pipeline_spans('ws_tasks', …)`) carries the gate by hand.

## Who may delete or restore?
- The task's maker, or whoever manages its channel (`ws_can_manage_channel()`); a personal task (no channel) its maker alone; an Undo of the change that made the task asks neither (`undo-new-task-note-event.md`); the person must see the task. `ws_task_delete_check()`, `ws_task_restore_check()`.

## What does a deleted task stop?
- Its running timers are stopped and kept before the delete; its reminder's columns stay (the run reads no binned task), so one that went does not go again after a restore, which works the moment out again (`ws_task_reminder_sync()`).
- A series whose newest copy is binned makes no copy: `ws_recurrence_run()` counts it passed; after a restore it goes on. The confirm says so (#22788).
- `ws_task_bin_settle()`, after a delete and a restore: the task's card message is touched, so open channels draw it again ("This task was deleted."); its parent's checklist is counted again; its inbox lines are marked read (`ws_inbox_task_binned()`) and stay read after a restore.
- Flows, tags, sub-task lists, blockers, the board, counts and searches all read through the gate; a tag of it reads as a record that is gone.
- A sub-task of a deleted task stays a task; its parent's line comes back with a restore (`workflow/decisions-made-workspace-88.md`).

## When is it deleted for good?
- `ws_task_bin_purge()` in `workspace_recurring_job.php`: after the Recycle Bin's days (30 unset; set on `ui/settings-recycle-bin-days.md`), 50 a run, oldest first. `ws_task_delete_final()` deletes the task, then its people, labels, links both ways, notes, `ws_refs` tags, checklist ticks, inbox lines and time not on an invoice; its sub-tasks lose their parent; a series whose last copy it was ends as `stopped`.
- A task with time on an invoice is never deleted for good: the purge skips it and it stays in the bin.

Related: docs/memory/workspace/task-bin-hunt.md, docs/memory/workflow/decisions-made-workspace-88.md, docs/memory/workspace/task-bin-screens.md, docs/memory/workspace/workspace-api-task-bin.md, docs/memory/workspace/workflow-tables-bin.md
