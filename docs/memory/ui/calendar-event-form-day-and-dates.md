---
name: calendar-event-form-day-and-dates
description: The calendar event form's day from the grid (?date), its default times, the required calendar list and its error, the width of the date cards, the notes label
---

## Which day and times does Create Event open with?
- `pg_calendar_event_form_default_times($requested_day, $now)` (pure, `tests/calendar_day_add_test.php`): 09:00 to 10:00 on the day add_calendar_event.php got as `?date=YYYY-MM-DD` from a day of the calendar grid (`calendar-grid-day-link.md`), a past day too.
- Today, no day or a wrong one (`pg_calendar_event_form_requested_day()` answers '' for anything but a real ISO day): the next half hour and one hour later, as before.
- The screen passes `$_GET['date']` as `pg_calendar_event_form_cards()`'s 6th argument; after a refused save the typed times win (the liveform's value).

## How does the form show a missing calendar?
- "Post to any of my Calendars" carries the required mark. A save with no calendar ticked marks the pseudo field `calendars` (`mark_error('calendars', …)`): the alert at the top, a red border on the list, its message under the list (`field_feedback('calendars', 'calendars-feedback')`), named by the list's `role="group"` through `aria-describedby`. Before, the error had no field and only the top alert said it.

## How wide are the date cards?
- Start and End each take half the schedule row from md up (`md:col-6`). At a third (`md:col-4`) the date box, whose `min-width` is 13rem (`assets/css/pg_datetime.css`), ran out of its card between about 1100 and 1250 px.
- The notes box is labelled "Notes shown on the event's page" (was "Special Event Notes for display on any Calendar Event Pages").

Related: docs/memory/ui/calendar-event-shared-form.md, docs/memory/ui/calendar-grid-day-link.md, docs/memory/ui/event-form-without-calendar.md
