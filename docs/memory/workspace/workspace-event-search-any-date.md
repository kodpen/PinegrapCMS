---
name: workspace-event-search-any-date
description: search_records by a range of days finds a repeating calendar event by any date it takes place on, tells those dates in on_range, orders by them; its limits and what a huge repeat count does
module: calendar_event_days
---

## When does search_records find a repeating calendar event by from and to?
- When any date it takes place on touches the range. A removed date (`calendar_event_exceptions`) does not count. An event of several days counts for each day it covers, on each of its dates; one that ends at midnight is over the day before, as in the Workspace calendar.
- An event of one date is found as before: it ends on or after the range's start and starts before its end.
- The hit has `on_range` beside `repeats`: "Takes place on the days asked for on 2027-01-04, 2027-01-11. ..." Over 12 dates it gives the number, the first and the last. An event of one date has none.
- The order is by the first date on the range, not by the event's first date.

## How is it worked out?
- `ws_search_ai_event_days()` (`includes/workspace/search_ai.php`) reads two lists: the events of one date (`ws_search_ai_dated_sql()`) and the repeating ones that can reach the range (`ws_search_ai_repeating_sql()`), places them together and gives the ids in order. `ws_search_ai_records()` then goes through that list a page at a time for what the asker may see, so no event comes twice.
- The dates are the calendar's own walk (`ui/calendar-repeat-walk.md`), through `pg_calendar_event_days_between()` in `includes/fn/calendar_event_days.php`. It stops at the range's end.
- The SQL works out no date. It leaves out an event that starts after the range, and one whose latest possible end (its count times the longest step of its rule) is before it.
