---
name: workspace-recurring-job-hunt
description: Bug hunt of the Workspace repeating tasks job (2026-12-10): a copy stopped by an assignee who left, twin holiday days from overlapping reads; a copy made as an assignee once the setter left (#14887)
---

## Which area was hunted?
- `workspace_recurring_job.php`: who may run it, overlap of two runs, time zones and clock changes, a missed day, a deleted assignee or channel, what it writes. Read with it: `ws_recurrence_run()` and `ws_recurrence_spawn()` (`includes/workspace/recurrence.php`, how the job hands out a copy), `ws_holiday_feeds_tick()` and `ws_holiday_feed_sync()` (`workdays.php`).
- Test: `tests/workspace_recurring_job_test.php`.

## What was fixed?
- A person on a repeating task who left the team, or whom the person who set the repeat may no longer give work to, made `ws_task_create()` refuse the copy, and the run stopped the whole series ("its next copy could not be made"). `ws_recurrence_copy_assignees()` leaves those people out.
- The scheduled read of a holiday calendar address and Read now (or two runs) that overlapped both inserted each new day (`ws_events` has no unique key on `feed_id, feed_uid`). The next read listed one row per UID, so the other was never updated nor deleted: a day the calendar dropped stayed a day off. `ws_holiday_feed_existing()` keeps the first row of each UID and the read deletes the rest.

## Who is a copy made as once the setter left? (#14887, PR #14939, #18898)
- `ws_recurrence_actor()` picks with the pure `ws_recurrence_actor_id()`: the person who set the repeat while on the team and able to write in the task's channel; else the newest copy's first assignee who is and can; else nobody. A repeated task stays in its channel; an archived one is asked as if open (`ws_channel_unarchived()`).
- A setter who may give work to nobody on the newest copy any more (they led their department) gives way to its first assignee too, and the note says so (`ws_recurrence_actor_note()`, #19051); a copy with nobody on it stays the setter's.
- Never an administrator. Nothing is stored: the pick is made for each copy, so series that stopped before the fix only for this reason are not revived, active ones carry on.
- The first copy made in the new name gets a note from that person: "The person who set this repeat has left the team, so the repeat now runs in the name of …" ("… no longer writes in its channel …" while still on the team). A later copy made as the same person (the newest copy's creator) adds none.
- Nobody left: the series ends as `failed` (Site Log line as before) and `ws_recurrence_tell_stopped()` writes a system line in the task's channel (not an archived one): "The repeat of task T-… stopped: …".
- Tests: `test_recurring_job_actor_after_the_setter_left`, `test_recurring_job_actor_writes_in_the_channel` in `tests/workspace_recurring_job_test.php`.

## What read clean?
- The gate: the CLI or the dispatcher, else a signed-in team member (`ws_viewer()['member']`), before any work.
- No run lock: each series is claimed by a guarded move of `next_date` before its copy is made, so two runs, or a run and a screen's `ws_tick`, hand out a copy once (`platform/job-script-claims.md`).
- Today is the site's day (`init.php` sets the site zone for CLI and web); dates step at noon (`ws_recurrence_opens()`, `ws_recurrence_nth()`), weekly days count weeks with a half-week round, so a clock change moves no copy.
- A missed day gives one copy for the latest date that opened, not one per day; the end date closes the series after its last copy; an open newest copy passes the dates over.

## What was left, and why?
- A screen's `ws_tick` stamps `workspace_recurring_job` as run after the copies alone, so a site without a scheduler shows the job healthy while its other parts (holiday reads, sweeps) never run. Documented in `ws_recurrence_tick()` as the run without a scheduler; not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/working-calendar-hunt.md
