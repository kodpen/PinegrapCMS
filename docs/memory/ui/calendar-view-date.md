---
name: calendar-view-date
description: The date a calendar view is asked for (?date=, kept in the session): format, check and why it is written with two-digit month and day
module: calendar
---

## What date does a calendar view take?
- `get_calendar()` (`includes/fn/calendar.php`) takes `MM-DD-YYYY`, the format its ‹ › links and the calendar system widget build. It arrives from the query string of the calendar view page or the Calendars screen and is kept in the session.
- `pg_calendar_view_date($date)` checks it first: not text, not three digit-only parts, not a real date (checkdate) or a year outside 1000 to 9999 gives `''`, the current month or week. A good one comes back as `sprintf('%02d-%02d-%04d')`.

## Why is the year kept to 1000 to 9999?
- `mktime()` reads years 0 to 100 as 1970 to 2069: `?date=01-01-0005` drew January 2005 while its events were looked for in the year 5, an empty month. A five-digit year left every event outside the text range. Event dates are DATETIME (1000 to 9999). Fixed in #14663.

## Which view does a calendar view page draw?
- `pg_calendar_view_kind()` (`includes/fn/calendar.php`): an Upcoming page always the upcoming list; otherwise `?view=` (`monthly`, `weekly` or empty), then the week on a phone, then the view kept in the session, then the page's default.
- A month or week page never takes `upcoming` from the address or the session: the list draws no view picker, so a visitor was held in it with no way back (#14663).

## Why is the date padded?
- The views compare each event's `YYYY-MM-DD` with the range start and end as text. Before #4646 a typed `?date=3-1-2026` passed the check unpadded, the range became `2026-3-01`…`2026-3-31` and every event fell outside it: the month showed empty.
- Tests: `tests/calendar_view_date_test.php`; `tests/calendar_session_params_test.php` checks that `get_calendar()` runs the date through the helper before splitting it.
