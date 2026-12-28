---
name: task-time-subtasks-hunt
description: Bug hunt of Workspace task time logs and sub-tasks (task_time.php, subtasks.php, workspace_task_time.js), 2026-12-13, PR #15338: three faults fixed, issue #15341 opened, what read clean
---

## What did the hunt read?
- `includes/workspace/task_time.php`, `includes/workspace/subtasks.php`, `assets/js/workspace_task_time.js`, the panel actions `ws_task_time_*` and `ws_task_item_task`, the time, timer and item-task API routes, `/timer`; the task drawer and My time on a sandbox at 1,440 and 390 px, light and dark.

## What did it fix?
- Drawer, timer: a person taken off a task while their timer ran on it got no Stop there (the whole row hung on `can_log`); the timer ran on until `/timer stop` or a start elsewhere. `ws_task_time_detail()` now sends `timer_offer` (`ws_task_time_timer_offer()`: stop while the reader's timer runs here, start for one who may log, else none).
- My time: the running line said "Starting it here stops that one", the drawer's sentence, on a screen with no Start; it now reads "Your timer is running on T-n." (`tt_running_on`).
- Drawer, Add time and the edit form on a phone: three fields a third of the drawer each cut the duration's hint ("1h 30m, 90, 1:30"); now Duration and Date share a line and Note (and Whose time) take their own below md.

- Later (2026-12-16): Add time and the edit form refused "2 hours", "30 mins" and "45 minutes", words a task's estimate takes (`ws_parse_estimate_words()`); `ws_task_time_parse()` now reads hour(s), hrs, mins and minute(s) too. Days stay refused.

## What do two calls on one task at the same moment do? (#22922)
- One checklist item made a task twice at once (a double tap, two people, an assistant's parallel calls) is made once: `ws_checklist_in_turn()` (`task_work.php`) lets the writes of one list wait for each other, for `ws_subtask_create()`, `ws_checklist_item_task()` and `ws_task_item_add()`; the second is told a task was already made. Before, 12 of 15 pairs made two sub-tasks and 4 of 15 two tasks from a message.
- A repeat set twice at once on a task with no date left two running series in 19 of 30 tries, each handing out its own copies: `ws_recurrence_save()` read the task again after giving it today and compared the tie with the other call's series. It now compares with the series read at the start. A task doubled before the fix keeps its second series until that is ended.

## What was opened as an issue?
- #15341: a cancelled sub-task leaves its item on the parent unticked and locked, so the bar never reaches n/n, while `subtasks_completed` counts it closed. Which behaviour is right is a product decision.

## What read clean?
- Timer start and stop rights, one running timer per person, the server's minute count (a minute at least, `WS_TASK_TIME_MAX` at most), hand-written time for another person (staff, team members only), the edit and delete gates (own or staff, not on an invoice, not running), totals per task, per person and per week, `GET /workspace/time` ranges and cursor, the dry runs of the time routes.
- Sub-tasks: the item's words pairing, a followed item refusing a hand tick, the parent counted again on status and description changes, "Part of T-n" and the tag at both widths, the API's item-task route and its dry run.

## What was left as it is?
- The drawer's time part hides its own "spent of estimate" head; the section heading carries the total and the Estimate chip the estimate (`backend.src.css`, by design).
- A running timer keeps the day it started as `worked_on`, however long it runs; one that ran far past the working day is asked about (`task-timer-forgotten.md`).
