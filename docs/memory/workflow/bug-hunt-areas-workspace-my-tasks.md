---
name: bug-hunt-areas-workspace-my-tasks
description: Hunt of the code area workspace-my-tasks (bug-hunt-areas-10, 2026-11-29, PR #12477): workspace_my_tasks.js and the task actions of includes/workspace/actions.php; what it fixed, what read clean
---

## What was the area?
- `workspace-my-tasks` of `bug-hunt-areas-10.md`: `assets/js/workspace_my_tasks.js` (the rows, the date groups, the add line), `startTasks()` where it feeds them, and the task cases of `includes/workspace/actions.php` (`ws_tasks`, `ws_task_save`, `ws_task_status`, `ws_task_move`, the notes, time, links and delegation cases). The screen hunt `bug-hunt-areas-screen-workspace-tasks.md` (#12430) came first; its finds were not hunted again.

## What did it fix? (PR #12477)
- A space typed in the search box dropped the date groups and the add line and listed only titles holding a space; "invoice " missed "Invoice 12". The search is trimmed in `startTasks()` and in `ws_tasks`, as `ws_channel_tasks` already did.
- "Urgent, due within a week" counted its seven days from the site's day while the groups, the due texts and Overdue read the reader's day (`ws_task_reader_today()`): near midnight in another zone a task stood in Today yet was left out. `ws_tasks_soon_last_day()` in `includes/workspace/tasks.php` counts from the list's `today`.
- Mark done from the keyboard redrew the list and dropped the focus to the page's start; it now goes to the row that took the done one's place (`restoreFocus()`), unless the focus moved elsewhere meanwhile.
- Enter in the add line, then Tab before the answer, opened New task with the same title: saving it made the task twice. Tab waits while the save runs.
- Test: `tests/workspace_my_tasks_hunt_test.php`.

## What read clean?
- Every task case checks `ws_can_see_task()` (or `ws_can_edit_task()` for a move) before it writes; `ws_task_status` sets a survey outcome only when one is sent (`pg_feedback_outcome_set()` ignores 0).
- The groups' fold storage, the fresh task opening its folded group, the row's nested Mark done button (the row's Enter reads only its own target), the add line's needs_confirm hand-over to the drawer.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-10.md, docs/memory/workflow/bug-hunt-areas-screen-workspace-tasks.md, docs/memory/workspace/workspace-my-tasks-screen.md, docs/memory/workspace/workspace-my-tasks-add-line.md
