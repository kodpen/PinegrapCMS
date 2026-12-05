---
name: calendar-event-max-repeats
description: A calendar event repeats at most 999 times ("Up To"); a larger count is refused, stored ones stay; the repeating room check reads each location once (#13619)
---

## How many times may a calendar event repeat?
- 1 to 999 (`PG_CALENDAR_EVENT_MAX_REPEATS` in `includes/forms/calendar_event_form.php`) on Create Calendar Event and Edit Calendar Event. The "Up To" field takes three digits (`maxlength` from `pg_calendar_event_repeat_number_maxlength()`).
- A larger whole number is refused with "A calendar event repeats at most 999 times. Please lower the repeat number." (`pg_calendar_event_repeat_number_error()` gives `too_many`); `0`, a sign or a decimal keeps the old "valid number" message.
- `PG_CALENDAR_EVENT_MAX_NUMBER` (999999999) now bounds only Number Of Initial Spots and Remaining Spots.
- Owner (2026-12-05): at most 999 repeats, a larger count refused, stored ones kept, the room check still made for every repeat (issue #13619).

## What happens to an event stored with more than 999 repeats?
- Nothing on its own: no migration, it keeps its count and still shows in the calendar.
- Its edit screen shows the count whole (the field's `maxlength` grows to the stored length, so the input mask does not cut it to three digits and save it lowered without a word) and refuses the save until it is lowered.
- The External API writes only `recurrence_number` 0 on create and no other door writes the column, so the form is the only place the limit is checked.

## Why did a large count never save?
- The form built every instance date, then called `check_calendar_event_location_availability()` once per instance and location; each call read every exception and every event of the room and expanded their repeats, so the cost grew with the count squared and 999999999 did not fit in memory: no message, the request died.

## How is a repeating event's room check made now?
- Every instance is still checked. `pg_calendar_event_form_instance_conflicts()` (pure) asks its `$bookings` callable once per location for the bookings from the first instance's start to the last one's end, sorts both lists by start and walks them once: a booking clashes when it starts before an instance ends and ends after it starts.
- `pg_calendar_event_form_location_bookings()` is that callable: two queries per location (its events but the edited one, their exceptions), each repeating event expanded only up to the last instance's day (`pg_calendar_event_recurrence_dates()`'s `$until_date`), so an old huge count costs only the days up to there.
- A non-repeating event still goes through `check_calendar_event_location_availability()`.
- Tests: `tests/calendar_event_form_test.php` (999 taken, 1000 refused, bookings read once with 999 repeats, a clash on the 999th repeat caught).

Related: docs/memory/ui/calendar-event-form-checks.md, docs/memory/ui/calendar-location-availability.md
