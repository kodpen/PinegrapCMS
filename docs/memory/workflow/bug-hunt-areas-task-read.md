---
name: bug-hunt-areas-task-read
description: The task-read bug hunt (2026-11-29, #12491): workspace_task_read.js and workspace_my_tasks_board.js; what it fixed, opened and read clean
---

## What was read?
- `assets/js/workspace_task_read.js` and `assets/js/workspace_my_tasks_board.js`, with what they lean on: `taskDrawer` and `startTasks()` in `workspace.js`, `mountSource()` in `workspace_board_channel.js`, `reminderField()`, `ws_task_detail()`.

## What did it fix?
- A late save answer drew an old task over the one opened since, or an older save over a later one: `saveValue()` now draws only the latest save's answer while the drawer shows that task (`stillShown()`); ticks and items added too.
- A due time typed before a day was written into the hidden form and saved with the next value changed: it now waits in the picker and goes with the day.
- A tagged record refused said nothing: the sentence now stands in Tagged records, opened, under its search.
- Tests: `tests/workspace_task_read_test.php` runs these in Node with DOM stand-ins; where Node runs, a script that fails is a failure.

## What became an issue?
- #12493: on the Board layout an earlier, slower `ws_tasks` answer writes the count line over the latest (`drawTaskBoard()` in `workspace.js`, a file of an open PR then).

## What read clean?
- `workspace_my_tasks_board.js`: the layout control, "Move to…", the move through `ws_task_status`.
- New task's short form (`newForm()`), the status menu, the title in place, the month and its keys, Repeat and Remind boxes, the description's edit.
- Not taken as faults: a board move to Done or Doing does not ask the survey outcome or the waiting tasks as the drawer's status control does; the channel board writes the same way.
