---
name: shift-hand-over-decisions
description: Shift hand-over in the Workspace: who is told a task was taken over (bell only), a plan from 22:00 to 06:00 ends the next day, what the overview counts of a cleared channel
---

## Who is told when somebody else takes a person off a task?
- Architect (2026-12-24): the person taken off, in the bell only, with who took it over, or with who did it when nobody new was put on; no e-mail and no push. The people who stay on are not told. They heard it from nobody before, and a second shift worked on the same task.
- Not somebody who took themselves off; a bulk change tells each person once, at its end; "Hand over the work" tells with a line of its own (`core/user-hand-over.md`).
- One rule for every way (window, table, API, workflow, assistant): `ws_task_set_assignees()` calls `ws_task_taken_note()` (`includes/workspace/task_taken.php`).

## How is the line kept?
- Kind `task_taken`, `task_id` 0: with a private task's id `ws_inbox_row_visible()` would hide it from the person now off it. The tasks and the people who took them are JSON beside the line (`ws_scheduled_notices.text`); the title is shown only to a reader who may still see the task.
- `ws_bell_add()` stores a sentence before the tasks are kept, so `ws_task_taken_keep()` writes the bell's title again.
- Put back on the task, the person's unread line loses it, or goes.
- `ws_bulk_step()` holds the lines (`ws_task_taken_hold()`) in the change's snapshot under `taken`; `ws_bulk_finish()` tells.

## What does a plan from 22:00 to 06:00 mean?
- Architect (2026-12-24): an end at or before the start is the next day, as `/meeting` reads it (`workspace-command-plan-items.md`), in both plan drawers, in a later move or edit, on a phone and through the Site API; the drawer shows at once which day it took. Refused before with "The plan has to end after it starts.", which now meets only a last day before the first.
- `includes/workspace/plan_night.php`: `ws_plan_end_day()` when saving, `ws_plan_kept_end_day()` when a change names no last day (the day a night gave goes with the night). The calendar's next day, never 24 hours later: a clock change keeps 06:00.
- The drawers: `formParts.night()` in workspace.js moves "Last day" and says "Ends the next day, Friday, December 25."; a last day chosen by hand stays.

## What do the overview's read receipts count in a cleared channel?
- Architect (2026-12-24): only what stands in the present conversation, as the channel's line of open items does; nothing is deleted, and one function answers it for approvals too: `ws_live_messages_join_sql()` (eras.php).

## What stays as it is?
- Quiet hours, and the Workspace has no shift of its own (`shift-hand-over-hunt.md`).

## Tests
- tests/workspace_plan_night_test.php, workspace_task_taken_test.php, workspace_acks_test.php, approvals_waiting_test.php.
