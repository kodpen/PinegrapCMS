---
name: bug-hunt-areas-workspace-recurring-job
description: Bug hunt of the Workspace repeating tasks job (2026-12-10): a copy stopped by an assignee who left, twin holiday days from overlapping reads; the setter who left (#14887)
---

## Which area was hunted?
- `workspace_recurring_job.php`: who may run it, overlap of two runs, time zones and clock changes, a missed day, a deleted assignee or channel, what it writes. Read with it: `ws_recurrence_run()` and `ws_recurrence_spawn()` (`includes/workspace/recurrence.php`, how the job hands out a copy), `ws_holiday_feeds_tick()` and `ws_holiday_feed_sync()` (`workdays.php`).
- Test: `tests/workspace_recurring_job_test.php`.

## What was fixed?
- A person on a repeating task who left the team, or whom the person who set the repeat may no longer give work to, made `ws_task_create()` refuse the copy, and the run stopped the whole series ("its next copy could not be made"). `ws_recurrence_copy_assignees()` leaves those people out, as a channel the setter can no longer post in already was.
- The scheduled read of a holiday calendar address and Read now (or two runs) that overlapped both inserted each new day (`ws_events` has no unique key on `feed_id, feed_uid`). The next read listed one row per UID, so the other was never updated nor deleted: a day the calendar dropped stayed a day off. `ws_holiday_feed_existing()` keeps the first row of each UID and the read deletes the rest.

## What read clean?
- The gate: the CLI or the dispatcher, else a signed-in team member (`ws_viewer()['member']`), before any work.
- No run lock: each series is claimed by a guarded move of `next_date` before its copy is made, so two runs, or a run and a screen's `ws_tick`, hand out a copy once (`platform/job-script-claims.md`).
- Today is the site's day (`init.php` sets the site zone for CLI and web); dates step at noon (`ws_recurrence_opens()`, `ws_recurrence_nth()`), weekly days count weeks with a half-week round, so a clock change moves no copy.
- A missed day gives one copy for the latest date that opened, not one per day; the end date closes the series after its last copy; an open newest copy passes the dates over.
- A deleted or archived channel: the copy is made without it.

## What was left, and why?
- The person who set the repeat leaving the team stops the series with only a Site Log line: who a copy is made as then, and who is told, is product behaviour (issue #14887). It waits on the architect's answer; until then the series closes with `ended_reason = 'failed'` as before.
- A screen's `ws_tick` stamps `workspace_recurring_job` as run after the copies alone, so a site without a scheduler shows the job healthy while its other parts (holiday reads, sweeps) never run. Documented in `ws_recurrence_tick()` as the run without a scheduler; not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-working-calendar.md
