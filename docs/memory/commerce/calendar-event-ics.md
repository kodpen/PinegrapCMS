---
name: calendar-event-ics
description: The .ics file a calendar event view page answers with ?icalendar=true: escaping, folding, all-day dates, the zone of the times, the UID and SEQUENCE a moved event keeps.
module: calendar
---

## Who builds the file?
- `get_page.php` first answers 404 while Calendars is switched off (`pg_sw_feature_off('calendar_event_view')`, #14668, PR #14684), then checks the event (found, published, allowed on the page's calendars), reads its removed occurrences and hands the rest to the pure `pg_calendar_event_ics()` (`includes/fn/calendar.php`); `tests/calendar_event_ics_test.php`, `tests/calendar_event_repeat_test.php`.
- The calendars check is `pg_calendar_event_view_calendar_condition()`, as the page's: an event in no calendar is refused with 403. Before the site calendar hunt (2026-12-15) it gave "Query failed.".

## How are the text values written?
- SUMMARY, LOCATION and DESCRIPTION go through `pg_ics_text()` and every line through `pg_ics_fold()` (`core/ics-text-pair.md`); lines end with CRLF. Before, a line break in the short description started a new property (any `ATTACH:`/`URL:` line an editor typed was taken as one) and a comma split the value.

## How are the times written?
- A timed event without a repeat rule: UTC (`Ymd\THis\Z`), so a visitor in another time zone gets the right hour (#19092, issue #19121). Before, it had no zone and an online talk stood at the site's clock time in the visitor's own zone.
- A timed event with a repeat rule: local `Ymd\THis` without a zone (floating), on purpose: a UTC DTSTART would move a weekly RRULE by an hour across a DST change.
- DTSTAMP: the time the file is made, in UTC.
- An all-day event: `DTSTART;VALUE=DATE` on the start's day and `DTEND;VALUE=DATE` the day after the end's day (exclusive end), an end before the start taken as the start. Before, it was written with its stored clock times, so calendars showed it as a timed event (or one day short).

## Does a later file move the entry?
- Yes (#19092): the UID stays, and SEQUENCE is `last_modified_timestamp` - `created_timestamp`, so it grows with every save.
- A date taken off ("Remove", "Close this day") or put back is a save too: `pg_calendar_event_dates_changed()` (PR #22983). Before, the file had the new EXDATE under the old number, so a calendar kept the cancelled date, and the API's `updated_since` missed the event.
- The UID is the event page's (id and creation time). `tickets.php` gives the same one for an event that does not repeat; a date of a series has its own (`<id>-<occurrence>`).

## How is a repeat written?
- `pg_calendar_event_rrule()` (pure) gives the same dates as `pg_calendar_occurrence_date()`, which the event page uses for an occurrence: COUNT is the stored repeat count plus one; a daily repeat on chosen days names them (`FREQ=DAILY;BYDAY=MO,WE,FR`); a monthly repeat on the 29th to 31st is `BYMONTHDAY=d,-1;BYSETPOS=1` (the month's last day when it has no such date), 29 February yearly the same with `BYMONTH=2`; the fifth weekday of a month is `BYDAY=-1..`.
- A daily repeat whose first date is on a day it does not name (Friday the 13th, then Mondays and Wednesdays; the form allows it) names that day too, and `pg_calendar_event_rrule_extra_dates()` gives the Fridays in between as EXDATE, counted in COUNT (#22477). Before, DTSTART was outside its own rule: a calendar could drop the first date and add one after the last.
- Before the calendar events hunt every daily repeat was a bare `FREQ=DAILY` (a weekday class showed on weekends in the visitor's calendar and ended early), and a 31st monthly event skipped every shorter month.

## Is a removed occurrence left out?
- Yes: each number in `calendar_event_exceptions` inside the event's range becomes an EXDATE of the same value type as DTSTART (a date for an all-day event, the floating start time for a timed one). Before, a removed (cancelled) date stayed in the .ics.
