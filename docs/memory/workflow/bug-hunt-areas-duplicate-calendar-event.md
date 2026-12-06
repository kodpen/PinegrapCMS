---
name: bug-hunt-areas-duplicate-calendar-event
description: Bug hunt of Duplicate Calendar Event (duplicate_calendar_event.php, PR #14026): two faults fixed, what read clean
module: calendar
---

## What was the area?
- `duplicate_calendar_event.php` (the Duplicate button of Edit Calendar Event) and what it calls for the copy: the calendar access checks in `includes/fn/auth.php`, `pg_calendar_event_copy_name()` and `pg_calendar_event_copy_failed()` in `includes/fn/calendar.php`. Tests: `tests/calendar_event_duplicate_test.php`.

## What did it fix? (PR #14026)
- A non-integer id (`?id=5.9`) passed the "not found" check as 5, then the later reads used the raw value and matched no row: an administrator got an empty event named " (copy)". Every read now uses the checked integer; a row gone before it is read stops on "Record not found."
- A query that failed after the copy's row was written stopped on "Query failed." and left a half-made event (without its calendars, cancelled repeats or locations). `pg_calendar_event_copy_failed()` now removes the copy's rows first.

## What read clean?
- Access: Manage Calendars with at least one calendar, the event in a calendar the user may open, and the copy placed only in the calendars the user may open; the GET token is checked first.
- Every `calendar_events` column of the default schema is copied; the copy is unpublished (`ui/calendar-event-duplicate.md`) with new rows for its calendars, cancelled repeats and locations.
- Not copied, on purpose: remaining reservation spots (a copy without a row offers its initial spots), reservations, tickets and check-ins, waiting lists, comments.
- The reservation product stays: one product serves many events, each cart line names its event.
- A location deleted later also loses its event rows (`pg_calendar_location_delete()`), so a copy never takes a stale one.

Related: docs/memory/ui/calendar-event-duplicate.md, docs/memory/workflow/bug-hunt-areas-calendar-events.md
