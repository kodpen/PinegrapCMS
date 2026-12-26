---
name: tasks-read-together
description: What a list of tasks (My tasks, a channel's board, one task, the bin, My day, the API) reads once for all its tasks, what may not be done while it is held, and which lists still read a task at a time
---

## Which reads does a list of tasks make together?
- `ws_tasks_ahead($viewer, $rows, $assignees)` (`includes/workspace/tasks.php`) reads, one query a kind: the channels of the tasks, the discussions among them and the channels those are about, the reader's memberships, the board columns (`ws_channel_stages_read()`) and the task fields (`ws_task_fields_read()`). The list of people is read once by `ws_people()`.
- Who may see, change or delete a task is still decided a task at a time by `ws_can_see_task()`, `ws_can_edit_task()` and `ws_task_can_delete()`; they answer from the rows read.
- It is used by `ws_tasks_list()` (My tasks, the board, the guest's shared board, the API's list), `ws_task_detail()` (a list of one), the API's bin and the due tasks of My day in the API.

## What must a new list of tasks do?
- Call `ws_tasks_ahead()` after the rows are read and `ws_tasks_ahead_end($before)` before anything is written. It puts back what a caller held, so lists may stand inside one another.
- Give `$assignees` (`ws_task_assignees_map()`) when the list calls something that asks for one task's people by its number, as `ws_api_task_present()` does.
- Never decide access in the reading ahead.

## Why do the two `_read` functions not use `ws_rows_ahead_ids()`?
- `channel_stages.php` and `task_fields.php` are loaded by parts that do not load `rows_ahead.php` (`flows_card`); `tests/workspace_parts_test.php` fails when they reach it.

## Which test holds it?
- `tests/workspace_tasks_read_together_test.php`, the real access functions on SQLite: 18 states of a task for six readers, listed against asked alone; the queries for 17 and 340 tasks; that nothing stays held.

## What did it cost before?
- Queries before → after, 50 / 500 / 5,000 tasks in the Workspace, MariaDB sandbox (2026-12-26). What a list shows is limited to 200 or 500 tasks, and the figure does not grow with them.
- My tasks, all, list: administrator 108 → 52, 376 → 52, 511 → 60; role 1 114 → 52, 580 → 53, 924 → 63.
- A channel's board: administrator 93 → 60, 272 → 60, 855 → 98 (198 → 126 ms); role 3 106 → 63, 367 → 63, 1,125 → 101 (220 → 135 ms). Guest's shared board 58 → 55, 103 → 56, 467 → 57.
- API: a channel's board as the board, bin 54 → 50, 147 → 95, 705 → 362; My day 64 → 68, 225 → 131, 268 → 144. One task 67 → 61.

## What still reads a task at a time?
- The API's task list (1,347 → 1,118 queries for 200 tasks): it reads each task again, its people, records and files (`api_resources.php`).
- Task cards in messages: `ws_task_card_html()` for each message (about 500 queries for a channel of cards, 1,800 for the live look).
- The calendar's tasks and the bin's check of who may bring a task back.
