---
name: bug-hunt-areas-calendar-sync
description: Bug hunt of calendar sync (2026-12-01): tasks and plans written to a person's Google or Outlook calendar; three faults fixed, what was read clean, what was left
---

## What was the area?
- `includes/workspace/calendar_sync.php` and `includes/connect/purposes/calendar_sync.php`: tasks and plans written to a person's own Google or Outlook calendar, moves read back, a disconnected account, a deleted calendar, time zones; the card on Calendar subscription and the plans switch on My calendar (`calendar-sync` in `bug-hunt-areas-13.md`).

## What did it fix?
- Switching "Write my plans to ..." on again after the person deleted the plans calendar still wrote to the deleted one: the check that asks the account for it (`workspace/workspace-calendar-write-job.md`) read the switch after it was already set on, so it never ran. Now `ws_calsync_plans_on()` (pure, tested) reads it before.
- With the account disconnected and the plans switch just turned off, the row said "Your plans calendar in  is removed..." with no name: now named by the stored provider (`ws_calsync_plans_calendar_name()`, tested).
- At 390 px the plans switch's title was cut off mid-word (an inline `pg-list-row-title`, which never wraps): now `connections-row-name`, a block that wraps. Markup only; `backend.src.css` was held by LF4.

## What was read clean?
- Bodies: whole-day end the day after, timed Google `date('c')` with the site zone, Graph in UTC; derived ids; `ws_calsync_plan()` deletions first within the limit.
- Read back: 410 reads again once, the 30-day round, Graph links only from graph.microsoft.com; moves only when the written hash still matches; refused, skipped, done and copy moves written back; bookings never moved.
- Disconnected or reauth account: error on both cards, tried again an hour later; a deleted tasks calendar stops writing until Stop writing and on again; Stop writing keeps the plans part.

## What was left?
- No live Google or Graph call ran. Whether Outlook gives back an all-day event moved there at midnight UTC (as written) or at midnight in the person's zone is unverified; read in UTC, a zone east of UTC would put such a move a day early.
- A plans switch turned off while the account is disconnected keeps saying the calendar "is removed at the next run" until the account is connected again.

Related: docs/memory/workspace/workspace-calendar-write.md, docs/memory/workspace/workspace-calendar-write-plans.md, docs/memory/workflow/bug-hunt.md
