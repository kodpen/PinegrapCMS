---
name: calendar-repeat-walk
description: One walk gives a repeating site event's dates, pg_calendar_event_recurrence_dates() in fn/calendar.php: who calls it, the RSS feed's copy left in get_page.php, the function for one date
module: calendar
---

## Where are a repeating event's dates worked out?
- `pg_calendar_event_recurrence_dates($start_date, $n, $type, $days, $month_type, $until_date = null)` in `includes/fn/calendar.php`: pure, occurrence number => 'Y-m-d', stops after `$until_date`.
- `pg_calendar_event_dates($event, $start_date, $until_date)` calls it for a stored row (repeat count through `pg_calendar_repeat_count()`, weekdays through `pg_calendar_event_repeat_days()`). Removed dates are in the list: the caller leaves them out, or draws them struck in the panel.
- Callers: `get_calendar()` (every view, the calendar widget, the dashboard card), `check_calendar_event_location_availability()`, the event form's repeating room check, `pg_calendar_event_days_facts()` (what an assistant, the API and a change card say of the dates), `pg_calendar_event_days_between()` (the dates on a range, for the assistant's search and the Site API's list by a window).

## Which copy of the rule is left?
- The RSS feed's, in `get_page.php` (`case 'calendar view'`). It gives the same dates; it stayed because another PR held the file. It can take `pg_calendar_event_dates($calendar_event, $event_start_date)` in place of its loop's date part.
- `pg_calendar_occurrence_date()` is not a copy of the walk: it gives one date by its number, for the event page, the cart, the .ics file and the Unremove link. A test holds the two to the same dates.

## Why was it changed?
- `get_calendar()` and the room check each carried about 140 lines of the same loop, so a change of the rule had to be made in each. Plan step CL1 of `plans/features-merged-3.md`; no date changed.
- Checked old against new: `tests/calendar_one_repeat_walk_test.php` keeps the old loop as the measure (leap day, 29th to 31st, fifth weekday, clock changes, an end day). On a sandbox 400 random events gave the same 588 views and 2,700 room answers in three time zones.

Related: docs/memory/ui/calendar-event-shared-form.md, docs/memory/ui/calendar-location-availability.md, docs/memory/commerce/calendar-reserve-occurrence.md
