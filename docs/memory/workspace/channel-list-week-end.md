---
name: channel-list-week-end
description: A channel's Board tab as My Tasks (#18236): "Due this week", date columns and drops end the week by the language; an empty filtered List offers "Clear"; one list of status icons
module: list_period
---

## On which day does a channel's week end?
- By the language, as on My Tasks: Saturday in English, Sunday in Turkish and German (`pg_list_period_week_first_day()`, `core/language-first-day.md`). Before, always on Sunday, so a task due on Sunday stood under "Later" on My Tasks and in "Due this week" on the channel.
- `ws_channel_board_date_bucket()` is `ws_task_due_group()` (tasks.php), so a task has one group on both. `ws_channel_board_week_end()` gives the same end as a date to the SQL twins, the List's read and the dropped card.
- "Today" is the reader's day on both (`workspace-channel-board-today.md`).

## Which due date does a card dropped on a date column get?
- Today: today. This week: tomorrow. Later: the first day of the next week (Sunday in English, Monday in Turkish). No due date: none.
- Overdue takes no card; "This week" takes none on the week's last day, as tomorrow is the next week.

## What else reads that end?
- The figure "Due this week" on every view and in `workspace.channels.board.get`; the Timeline view's list by week on a phone, by `first_day` of the board's answer. The Timeline's grid and the Planning Board keep their Mondays.
- "Ran n times this week" of a rule counts from Monday (`ws_board_rule_week_start()`).

## What does an empty List say?
- Narrowed by the search, a figure, "Only mine" or "Filter": "Nothing found" with "Clear" (`barEmptyFound()`), as My Tasks. "Clear" takes all four off, keeps Open / Closed / All and puts the focus in the search (`clearFilters()`, `narrowed()` in workspace_board_channel.js; `onClear` of `taskListInto()`).
- Not narrowed: "All clear - no tasks here.", as before.

## Where are the task statuses' icons?
- `ws_task_status_icons()` (channel_board.php): the Board, a channel's own columns, My Tasks' Board, the dashboard's My Tasks (doing and waiting). The scripts have no list: a column's icon comes with the board's answer.

Tests: `tests/workspace_board_test.php`, `tests/workspace_board_timeline_test.php`, `tests/workspace_channel_list_found_none_test.php`, `tests/workspace_task_status_icons_test.php`.

Related: docs/memory/workspace/tasks-merge-census-2.md, docs/memory/workspace/workspace-channel-board-look.md, docs/memory/workspace/workspace-task-row-parts.md
