---
name: calendar-sync-hunt
description: Bug hunts of calendar sync (2026-12-01, 2026-12-22): tasks, plans and bookings written to a person's Google or Outlook calendar, iCal addresses; what was fixed, read clean and left
---

## What was the area?
- `includes/workspace/calendar_sync.php` and `includes/connect/purposes/calendar_sync.php`: tasks and plans written to a person's own Google or Outlook calendar, moves read back, a disconnected account, a deleted calendar, time zones; the card on Calendar subscription and the plans switch on My calendar (`calendar-sync` in a hunt round (`bug-hunt.md`)).

## What did it fix?
- Switching "Write my plans to ..." on again after the person deleted the plans calendar still wrote to the deleted one: the check that asks the account for it (`workspace/workspace-calendar-write-job.md`) read the switch after it was already set on, so it never ran. Now `ws_calsync_plans_on()` (pure, tested) reads it before.
- With the account disconnected and the plans switch just turned off, the row said "Your plans calendar in  is removed..." with no name: now named by the stored provider (`ws_calsync_plans_calendar_name()`, tested).
- At 390 px the plans switch's title was cut off mid-word (an inline `pg-list-row-title`, which never wraps): now `connections-row-name`, a block that wraps. Markup only; `backend.src.css` was held by LF4.

## What did the second hunt fix (2026-12-22, #17571)?
- Eight faults: a cut iCal file deleting days, writing turned on again by a run after Stop, a disabled account still written, one refused event blocking the rest, plans stuck behind a deleted tasks calendar, a lost event after a refused move, only the first Outlook pages read, Hide undone by a read.
- Where each is written up: `workspace-calendar-write-refused.md`, `workspace-calendar-write-job.md`, `workspace-calendar-read.md`, `workspace-holiday-feed-overrides.md`, `workspace-personal-ical.md`.
- Read clean: the task's words in the hash, so a late move never goes over a newer change on the site; a repeating plan's skipped days on the writer's side; whole-day and multi-day plans across a clock change; a task's gate (an assignee always sees it); redirects and inner addresses (`api_http_request()`).

## What was read clean?
- Bodies: whole-day end the day after, timed Google `date('c')` with the site zone, Graph in UTC; derived ids; `ws_calsync_plan()` deletions first within the limit.
- Read back: 410 reads again once, the 30-day round, Graph links only from graph.microsoft.com; moves only when the written hash still matches; refused, skipped, done and copy moves written back; bookings never moved.
- Disconnected or reauth account: error on both cards, tried again an hour later; a deleted tasks calendar stops writing until Stop writing and on again; Stop writing keeps the plans part.

## What was left?
- A Google calendar with more than 2,500 changes since the last read starts the same pages again (the writer keeps at most 2,000 events).
- No live Google or Graph call ran. Whether Outlook gives back an all-day event moved there at midnight UTC (as written) or at midnight in the person's zone is unverified; read in UTC, a zone east of UTC would put such a move a day early.
- A plans switch turned off while the account is disconnected keeps saying the calendar "is removed at the next run" until the account is connected again.

Related: docs/memory/workspace/workspace-calendar-write.md, docs/memory/workspace/workspace-calendar-write-plans.md, docs/memory/workflow/bug-hunt.md
