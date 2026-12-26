---
name: calendar-large-site
description: The site's calendar and every page that carries the calendar widget with thousands of events: what each event cost, how the calendars of the events are read now, the figures on MariaDB and MySQL
module: calendar
---

## Why were pages with a calendar slow on a site with many events?
- `get_calendar()` works out every event of its calendars, also for a list of the next three. Two things cost more with each event:
  - It asked the calendars of every event to come with a query of its own, though the list prints only the first few: 2,500 of a page's 2,681 queries with 10,000 events.
  - It kept the ids already met in a list and searched it from the start for each row.
- The starter layouts have the widget in a shared part, so every page paid it, a page that is not found too.

## How is it read now?
- The events are sorted first and an upcoming list with a number is cut there. `pg_calendar_ids_of_events()` then reads the calendars of the events left, a thousand ids a query.
- That query has no ORDER BY: an event's calendars stand in the order they were ticked, the order of the classes `calendar_7 calendar_3` the site prints.
- The ids met and the removed occurrences are kept by event id.

## What did it change?
- Seconds of the page before and after, median of five (confirmed 1, 2026-12-26):

| Page | Events | MariaDB | MySQL |
|---|---|---|---|
| An article with the widget | 50 | 0.14 / 0.14 | 0.14 / 0.14 |
| | 1,200 | 0.23 / 0.16 | 0.19 / 0.15 |
| | 10,000 | 0.74 / 0.28 | 0.76 / 0.29 |
| Calendar, a month | 10,000 | 2.04 / 0.47 | 2.09 / 0.48 |
| Calendar, a week | 10,000 | 1.96 / 0.38 | 2.01 / 0.40 |

- With the database on another machine the saved queries count more: each is a trip.

## What is left?
- All events of the calendars are still read and their ends worked out in PHP, about 0.15 s with 10,000.
- A panel user with the User role asks the calendars of each event with a query (`validate_calendar_event_access()`).

Tests: `tests/calendar_classic_page_days_test.php`.

Related: docs/memory/ui/site-calendar-view-hunt.md, docs/memory/ui/calendar-upcoming-running-events.md, docs/memory/ui/record-screens-measured-large.md
