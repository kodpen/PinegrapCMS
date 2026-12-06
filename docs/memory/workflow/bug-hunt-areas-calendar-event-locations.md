---
name: bug-hunt-areas-calendar-event-locations
description: Bug hunt of calendar event locations (2026-12-06, #13956): two room check faults fixed, what was read clean, the Workspace move left as bug issue #13960
module: calendar
---

## What was the area?
- `view_calendar_event_locations.php`, `add_calendar_event_location.php`, `edit_calendar_event_location.php`, `includes/forms/calendar_event_location_form.php`, the location parts of `includes/fn/calendar.php`, `includes/fn/calendar_writes.php` and `includes/api/resources/calendars.php`, the event form where it reads or saves a location, and the Unremove link (`update_calendar_event_exception.php`), which checks the room.

## What did it fix?
- Unremove of a repeating instance checked the room from the instance's start to the event's end time on the same day: an overnight instance (22:00 to 02:00) ended before it began, a multi-day one covered its first day only, so a room booked meanwhile was taken twice. Now `pg_calendar_event_exception_unremove_window()` (`pg_calendar_occurrence_date()` + `pg_calendar_occurrence_window()`); tests in `tests/calendar_event_exception_test.php`.
- The event form's repeating room check kept a removed first instance of another repeating event as a booking (only instances after the first were left out), so a new repeating event was refused for a slot the calendar shows free. Now `pg_calendar_event_form_booking_windows()` leaves out any removed instance of a repeating event and keeps a one-off event whole; tests in `tests/calendar_event_form_test.php`.

## What was read clean?
- Rights: the list refuses role > 2, create and edit refuse role 3 (`validate_calendars_access()` lets roles 0 to 2 through), every API location route answers 403 to a role 3 owner.
- Escaping: the list, the form, the Summary, the event form's checkboxes and the clash message print the name through `h()`; the event page's Location(s) line too.
- Names: trimmed by the liveform, at most 100, unique through `pg_calendar_location_name_taken()` on screens and API.
- One-off overlap (`pg_calendar_single_event_conflicts()`), the API move check (`api_calendar_event_rooms_or_fail()`), the edit screen's xref save, event delete removing its bookings.

## What was left?
- Deleting a location drops its bookings and the events stay without that room (`api/api-calendar-locations-reservations.md`); the confirm does not name the count. Long-standing behaviour, not changed.
- A Workspace change moves an event's start and end without the room check: bug issue #13960 (Workspace module, outside the area).
- A duplicated event holds its rooms before its first save (`ui/calendar-event-duplicate.md`, decided).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/calendar-location-availability.md
