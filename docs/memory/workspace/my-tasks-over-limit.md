---
name: my-tasks-over-limit
description: My Tasks of a person with more than 500 tasks - the List in batches with "Show more", whole counts of the Board's columns and the date groups, my_tasks_over_limit.php (#18073)
---

## What does a person with more than 500 tasks see on My Tasks?
- The List ends with "500 of 900 tasks" and "Show more", 500 a press. Its date groups (Overdue, Today, ...) count every task, read or not.
- A Board column counts every task and says "499 of 840 tasks" at its foot with "Show more", 200 cards a press. One whose tasks all lie past the first 500 shows its first 50.
- Symptom before #18073: both layouts ended at 500 without a word; the "Waiting" column said 0 while 60 tasks waited.

## How is it read?
- It is the channel's way (`workspace-channel-board-over-limit.md`), in `includes/workspace/my_tasks_over_limit.php` (loaded by the `ws_tasks` action, not by `bootstrap.php`), with that board's parts (`ws_channel_board_tally()`, `ws_channel_board_column_ids()`, `ws_channel_board_merge_briefs()`). A person with fewer tasks asks no extra query.
- `ws_tasks` answers `total` (the view's own count), `after` (the List's next batch, '' at the end; sent back as `after`) and `due_counts` (date group => count, only while more follows). With `layout=board` it takes `rows` (status => cards) and each column carries `total`.
- `ws_my_tasks_page()` steps over a batch of which the reader may see nothing, so an empty batch is always the end.
- "Mine" orders a column by the reader's own places (`ws_my_tasks_mine_ids()`); the other views as a channel's board without places.

## What must stay the same in two places?
- `ws_my_tasks_where()` is `ws_tasks_list()`'s conditions without a join, and `ws_my_tasks_visible_sql()` is `ws_can_see_task()` in SQL. A changed rule of who sees a task goes into both, and into `ws_tasks_view_counts_tally()`.
- `ws_my_tasks_due_counts()` is the twin of `ws_task_due_group()`; the week's last day is asked of that function.

## What does the screen keep?
- `startTasks()` (`assets/js/workspace.js`) keeps how far "Show more" went (`listOpen.batches`, `boardOpen.rows`) for the filters it was pressed on: a task marked done or saved reads as much again, another filter starts anew.
- The Board's foot is the channel board's own (`partNode()`): `mountSource()` takes the source's `rows` object and fills it.

## Tests
- `tests/workspace_my_tasks_over_limit_test.php`: 900 own tasks and 1,205 of a department, 600 of them in a channel the reader is not in, on an in-memory SQLite copy.

Related: docs/memory/workspace/workspace-channel-board-over-limit.md, docs/memory/workspace/workspace-my-tasks-board.md, docs/memory/workspace/workspace-my-tasks-screen.md
