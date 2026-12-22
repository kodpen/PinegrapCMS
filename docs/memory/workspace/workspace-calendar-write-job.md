---
name: workspace-calendar-write-job
description: When a person's tasks and plans are written to their Google or Outlook calendar (ws_calsync_tick(), ws_calsync_pick()) and what stops it: left the team, disconnected, a deleted tasks or plans calendar
---

## When does the job write a person?
- `ws_calsync_tick()` from `workspace_recurring_job.php`: one person a run, picked by `ws_calsync_pick()` (pure, tested) among the 50 entries `ws_calsync:<user id>` with the oldest `last_used_timestamp`: the first with `left` > 0 or written more than `WS_CALSYNC_JOB_EVERY` (1 h) ago. An unreadable entry is picked and deleted.
- `left` > 0: a run stopped at `WS_CALSYNC_WRITES_MAX` calls, or the plans switch was just turned off (it sets `left` to 1 so the next run removes the plan events).

## Why among 50 and not the oldest entry alone?
- Bug hunt (2026-11-29): every save moves an entry to the end of that order, so reading only the oldest one left a person with calls left, or a plans switch just turned off, waiting up to an hour behind everyone not yet due.
- A run that finds the account to be connected again sets `left` to 0: with it kept, that person would be picked at every run of the job.

## What stops writing?
- An account deleted or off the team: entry deleted, calendar left in their account (`ws_calsync_holder_step()`, pure).
- A disabled account: nothing written, the entry kept with the error "This account is disabled."; turned on again it goes on (#17571; `ws_viewer()` does not look at `user_disabled_at`, so before, its tasks and customers' bookings went on being written).
- Disconnected or `reauth`: the error "The account has to be connected again." on the card with a Connect button; tried again an hour later.
- One event refused for itself (400, 409, 413, 422) does not stop the run: `workspace-calendar-write-refused.md`.
- A tasks create answered 404: the tasks calendar was deleted; writing tasks stops until Stop writing and turning it on again make a new one; the plans go on (`ws_calsync_plans_run()`).

## What does a deleted plans calendar do?
- A plans create answered 404: the error asks to switch writing plans off and on again.
- Switching on while the job has not yet removed the old calendar (off sets `left` 1, the removal waits for a run) asks the account for it (GET `/calendars/{id}`); 404 or 410 forgets it (`ws_calsync_forget_plans_calendar()`, pure, tested: id, `plans_written`, the plan events' Outlook ids) and the write makes a new one.
- Bug hunt (2026-11-29): before, switching on again at once wrote with the deleted id and the same error came back.
- Bug hunt (2026-12-01): that check read the switch after it was set on and never ran; `ws_calsync_plans_on()` (pure, tested) now tells it from the state before the switch.

Related: `workspace-calendar-write.md`, `workspace-calendar-write-plans.md`. Test: `tests/workspace_calendar_sync_test.php`.
