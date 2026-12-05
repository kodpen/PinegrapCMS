---
name: bug-hunt-areas-api-calendars
description: Bug hunt of the external API calendars and events (includes/api/resources/calendars.php, 2026-12-05, PR #13609): the three faults fixed and what read clean
---

## Which area did this hunt read?
- `includes/api/resources/calendars.php` (calendars, events, locations, reservations), its route rows in `includes/api/schema.php` and `tests/api_calendars_test.php`, `api_calendar_writes_test.php`, `api_calendar_locations_test.php`; compared with `edit_calendar_event.php`, `includes/forms/calendar_event_form.php` and the repeat expansion in `includes/fn/calendar.php`.

## What did it fix?
- A weekly repeat rule listed `days`: the calendar repeats a weekly event every seven days from its start and never reads the weekday columns for it, so a client drew it on each listed weekday. `api_calendar_event_recurrence()` gives `days` for a daily repeat only.
- `calendar_ids` sent back as GET lists them was refused (422) for a user-role owner when the event sat on a calendar hidden from that owner. `api_calendar_ids_refused()` accepts a calendar the event is on already; at least one calendar the owner may open is still required.
- An owner without the publishing right got 403 for `published: false` or `unpublish_days` as stored (45 on create). `api_calendar_publish_fields_change()` refuses only a write that publishes or changes the days.

## What read clean?
- The user-role row rule on every event route (404 outside), the dry-run stops after every check, delete parity with the event screen, room checks on a move, cancelled repeats cleared on a move (`api-calendar-event-move.md`), the cursor and count of the event and reservation lists, text limits against their columns, the reservation customer gate.

## What was left?
- The event list's cursor turns a stored time into unix and back: a start inside the spring-forward hour (a wall time the zone lacks) could skip rows at a page edge. Too rare to fix in this hunt.

Related: docs/memory/api/api-calendar-event-move.md, docs/memory/api/api-user-role-rows.md
