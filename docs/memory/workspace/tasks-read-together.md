---
name: tasks-read-together
description: What a list of tasks (boards, task cards, the calendar, the API) reads once for all its tasks, what may not be done while it is held, what still reads a task at a time
---

## Which reads does a list of tasks make together?
- `ws_tasks_ahead($viewer, $rows, $assignees)` (`includes/workspace/tasks.php`) reads, one query a kind: the channels of the tasks, the discussions among them and the channels those are about, the reader's memberships, the board columns (`ws_channel_stages_read()`) and the task fields (`ws_task_fields_read()`). The list of people is read once by `ws_people()`.
- Who may see, change or delete a task is still decided a task at a time by `ws_can_see_task()`, `ws_can_edit_task()` and `ws_task_can_delete()`; they answer from the rows read.
- It is used by `ws_tasks_list()` (My tasks, the board, the guest's shared board, the API's list), `ws_task_detail()` (a list of one), the API's bin, and:
- `ws_task_cards($viewer, $rows)`: the task cards of a page of messages and of `ws_sync`'s changed cards, with the parts, the people and the covers read for all. A single card after a write is `ws_task_card_html()`.
- `ws_api_tasks_present($viewer, $ids)`: the API's task list and the due tasks of My day. `ws_api_tasks_known($viewer, $tasks)` reads all `ws_api_task_present()` needs beside the row; one task is a list of one.
- `ws_calendar()`: its tasks and the coming copies, with `$drawn` false, as it draws no column and no field.
- "Deleted tasks" (`ws_task_bin_list()`, `includes/fn/ws_task_bin.php`), `$drawn` false: who deleted each (`ws_task_bin_deleters()`, one read of the channels' system lines) and which are on an invoice (`ws_task_bin_invoiced_ids()`) for all; 200 tasks 1062 → 16 queries. `ws_task_bin_mine_sql()` reads the channels it asks about the same way.

## What must a new list of tasks do?
- Call `ws_tasks_ahead()` after the rows are read and `ws_tasks_ahead_end($before)` before anything is written. It puts back what a caller held, so lists may stand inside one another.
- Give `$assignees` (`ws_task_assignees_map()`) when the list calls something that asks for one task's people by its number, as `ws_api_task_present()` does.
- Never decide access in the reading ahead.

## Why do the two `_read` functions not use `ws_rows_ahead_ids()`?
- `channel_stages.php` and `task_fields.php` are loaded by parts that do not load `rows_ahead.php` (`flows_card`); `tests/workspace_parts_test.php` fails when they reach it.

## Which test holds it?
- `tests/workspace_tasks_read_together_test.php`, the real access functions on SQLite: 18 states of a task for six readers, listed against asked alone, the cards and the API's tasks too; the queries for 17 and 340 tasks; that nothing stays held.

## What did it cost before?
- Queries before → after, 50 / 500 / 5,000 tasks in the Workspace, MariaDB sandbox (2026-12-26). What a list shows is limited to 200 or 500 tasks, and the figure does not grow with them.
- My tasks, all, list: role 1 114 → 52, 580 → 53, 924 → 63.
- A channel's board: role 3 106 → 63, 367 → 63, 1,125 → 101 (220 → 135 ms). Guest's shared board 58 → 55, 103 → 56, 467 → 57.
- API: tasks of everybody 269 → 68, 1,154 → 68, 1,118 → 68 (147 → 60 ms); bin 54 → 48, 147 → 56, 705 → 80; My day 64 → 67, 225 → 82, 268 → 79.
- Role 3: calendar 71 → 49, 322 → 49, 2,210 → 49 (227 → 60 ms); a channel of task cards 478 → 143 at each size; the live look with 200 changed cards (50 at 50 tasks) 778 → 140, 1,775 → 141, 1,775 → 141 (239 → 71 ms).

## What still reads a task at a time?
- The API's files: a message in a direct conversation or a discussion that is no listed task's channel is asked for its channel by itself (`ws_task_files_messages()`).
