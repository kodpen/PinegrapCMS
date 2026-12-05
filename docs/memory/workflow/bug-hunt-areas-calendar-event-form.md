---
name: bug-hunt-areas-calendar-event-form
description: Bug hunt of the calendar event form (2026-12-05): two faults of the repeating event's room check fixed, what was read clean, the repeat count left as a bug issue
---

## What was the area?
- `includes/forms/calendar_event_form.php`, shared by Create Calendar Event and Edit Calendar Event: the schedule check (All Day Event or date and time, end before start), the Repeat settings, the room (location) check of every instance, the calendars list, the reservation fields, and the cards.

## What did it fix?
- A repeating overnight or multi-day event was checked against other bookings from its start time to its end time on the same start day: 22:00 to 02:00 weekly ended before it began, a two-day all-day event covered only its first day, so a room already booked then was not found and could be double-booked. Instances now take their window from `pg_calendar_occurrence_window()`, as the stored events have since #4632 (`ui/calendar-location-availability.md`).
- With two locations chosen, a clash of the first one on an instance stopped the check of that instance, so the second location's clash came up only on the next save. Each location is now checked until its own first clash, then left out of later instances.
- Both in `pg_calendar_event_form_instance_conflicts()` (pure, takes the check as a callable), tests in `tests/calendar_event_form_test.php`.

## What was read clean?
- The form's repeat dates (`pg_calendar_event_recurrence_dates()`) matched `pg_calendar_occurrence_date()` on 3,000 random events (all types, both month types, random weekdays).
- All day: both dates required and valid, end on or after start, stored as 12:00 AM / 11:59 PM; timed: end strictly after start, compared as `Y-m-d H:i` in the site's date order.
- Repeat type, month type, chosen weekdays and whole numbers (`ui/calendar-event-form-checks.md`); the location check only on a valid schedule; cancelled instances skipped on edit; a calendar the user may post to required; the month type radio keeps a stored "day of the week".

## What was left?
- A very large repeat count with a location chosen (the field takes up to 999999999) builds every instance date and runs two queries per instance and location: the save runs out of memory or time with no message. Capping it is a product choice: bug issue #13619.
- The save itself is in `add_calendar_event.php` / `edit_calendar_event.php`, outside this hunt's file.

Related: docs/memory/ui/calendar-event-shared-form.md, docs/memory/workflow/bug-hunt-areas-calendar-events.md
