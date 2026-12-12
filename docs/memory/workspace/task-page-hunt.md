---
name: task-page-hunt
description: Bug hunt of the Workspace task page and New task form (#15288): the five faults fixed, the two left (a reminder blocks clearing the due date, the Due picker's foot below its scroll), what read clean
---

## What did the hunt of the task page fix?
- Esc on an opened task did nothing the first time on a desktop: the title takes the focus as the drawer opens and swallowed it. Unchanged, it now closes the drawer.
- "Clear" or "No date" on Due left the due time in the store with no date. Both are emptied now (`workspace-task-read-saves.md`).
- The date picker sent a save for the day it held already, so a clash asked "Save it anyway?" for no change. It now just closes.
- "Use as cover" refused after another task was opened drew the old task over it (`setCover()`): now only while that task is shown, as every other save of the page.
- Remind from a chip or "Add" opened on the due time, whose time picker covered the reminder number. It opens on the number now.
- Tests: `tests/workspace_task_read_test.php` (`title_esc_closes_unchanged`, `no_due_date_no_due_time`, `same_day_saves_nothing`, `refused_cover_draws_nothing_elsewhere`, `box_opens_on_its_choice`).

## What was left?
- A task with a reminder: "Clear" or "No date" on Due is refused ("A reminder needs a due date."). The reminder has to be emptied first. Whether clearing the date also clears the reminder is a product question, given to the coordinator.
- On a desktop the Due picker stops at 360 px and hides "Due time" and "Clear" below its own scroll (issue #15295, `backend.src.css`).

## What read clean?
- Saves and late answers (`saveValue()`, ticks, items, notes), the status pill and its column rows, the people picker kept open, quick dates, the "⋯" menu as a list and as a sheet, "Add to the task" on a task and on New task.
- New task from My tasks and from a board column's "New task in this column": chips, "Post the card in", Ctrl+Enter, the clash question; the column's task is made in that column's status.
- A column's menu at 1,440 and 390 px (name, colour, work limit, moves, delete); the cancelled task's page and sheet.

## What was not checked?
- A reader's page: the sandbox's second user was a site member, who has no Workspace. A real phone's touch focus.

Related: docs/memory/workspace/workspace-task-read-page.md, docs/memory/workspace/workspace-task-new-form.md, docs/memory/workspace/workspace-task-read-saves.md
