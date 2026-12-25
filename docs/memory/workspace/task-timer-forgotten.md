---
name: task-timer-forgotten
description: A task timer left running (#19143, PR #19552): when it counts as forgotten, the question Stop asks, the entry kept not billable (billable = 2), who is told, the correction, what is left out
---

## When does a timer count as forgotten?
- Architect (2026-12-24): when it ran longer than one and a half times the person's hours a day (12 hours for a day of 8, and where there is no schedule), or over a whole day on which they did not work.
- `ws_task_time_limit()` holds both: it is always shorter than the shortest calendar day (23 hours, clocks going forward), so a run through a whole day off is past it without the calendar being read.
- The hours a day are `ws_capacity()`: the person's own, else the site's. They name no start and end, so a day with its lunch break (9 hours) must pass: that is why the limit is not the day itself.
- Elapsed time alone counts: a night shift over midnight and a night with a clock change are written as before.

## What does Stop ask?
- In the task drawer: "It ran for 20 days. How long did you work?" (`ws_task_time_question()`; the panel sends `ask`, then the typed `text`). Nothing is stopped until the answer; Cancel leaves the timer running; "Throw the entry away" deletes it. An answer longer than the timer ran is refused.
- Offered: until the person was last seen at work (their latest Site Log line, message or note on the task within one working day of the start, `ws_task_time_last_seen()`); where that is not known, the hours of a working day less the time already written for that day.
- `user.user_online_timestamp` is no source: it holds one moment, and the page the question stands on moves it to now.

## What where nobody can be asked?
- A start on another task, `/timer`, the API and MCP, an applied proposal, a page drawn before the question existed, a task put in the bin: the entry keeps the time it counted with `ws_task_time.billable` = 2 (`WS_TASK_TIME_KEPT`): not billable and waiting for a correction. No schema step; every reader that bills asks for `billable = 1`, and a new one must too, never `billable <> 0`.
- The person is told: an inbox line of kind `timer_kept` that opens the task, a notice in the drawer after the start, a line on top of My time, the answer of `/timer`. The line is read once the time is corrected or deleted.
- A deleted task: told when the task is restored (`ws_task_time_tell_restored()`), as in the bin its time is neither billed nor open to a correction.
- Completing or moving a task does not stop its timer; it is asked about when it is stopped.

## What makes the entry billable again?
- A corrected time (`ws_task_time_update_check()`): `minutes` sent without `billable` makes it 1, a note or day alone leaves it waiting, `billable` sent is kept as sent.

## What is left out?
- A timer forgotten for two hours is written as it ran: it cannot be told from work.
- Kept time still counts in the sums of time spent (task, person, channel, board), as any not billable time does.
- Nothing is said while the timer still runs.
- Entries written before stay as they are.

Related: docs/memory/workspace/workspace-task-timer-guards.md, docs/memory/workspace/workspace-api-task-time.md, docs/memory/workspace/hourly-consultant-hunt.md
