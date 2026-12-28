---
name: workspace-event-search-any-date
description: search_records by a range of days finds a repeating calendar event by any date it takes place on, tells those dates in on_range, orders by them; its limits and what a huge repeat count does
module: calendar_event_days
---

## When does search_records find a repeating calendar event by from and to?
- When any date it takes place on touches the range. A removed date (`calendar_event_exceptions`) does not count. An event of several days counts for each day it covers, on each of its dates; one that ends at midnight is over the day before, as in the Workspace calendar.
- An event of one date is found as before: it ends on or after the range's start and starts before its end.
- The hit has `on_range` beside `repeats`: "On the days asked for it takes place on 2027-01-04 (Monday), 2027-01-11 (Monday). ..."; the day stands there because a model given the date alone named it wrong (#22518). Over 12 dates it gives the number, the first and the last. An event of one date has none.
- The order is by the first date on the range, not by the event's first date.

## How is it worked out?
- `ws_search_ai_event_days()` (`includes/workspace/search_ai.php`) reads two lists: the events of one date (`ws_search_ai_dated_sql()`) and the repeating ones that can reach the range (`ws_search_ai_repeating_sql()`), places them together and gives the ids in order. `ws_search_ai_records()` then goes through that list a page at a time for what the asker may see, so no event comes twice.
- The dates are the calendar's own walk (`ui/calendar-repeat-walk.md`), through `pg_calendar_event_days_between()` in `includes/fn/calendar_event_days.php`. It stops at the range's end.
- The SQL works out no date. It leaves out an event that starts after the range, and one whose latest possible end (its count times the longest step of its rule) is before it.

## What are the limits?
- A stored count above 2,000 (`PG_CALENDAR_EVENT_DAYS_WALKED`; the form takes 999) is not walked: the event is found by its first date alone, unless that date is removed, and `on_range` then says that its other dates are not known.
- At most 1,000 repeating events that can reach the range are worked out (`WS_SEARCH_AI_REPEATING_MAX`), those that began last first. With more, the answer never says that it holds every event ("Cut: ...", `assistant-search-counts.md`).
- The answer itself is as for the other kinds: 20 records, read from the first 600 in the order (`WS_SEARCH_AI_RECORDS_SCAN`).
- Measured on a sandbox (2026-12-28): 4,000 random events, half of them repeating, 3 to 41 ms a range, and the same events in the same order as a walk of every date without the SQL's cut, over seven ranges. 4,000 daily events of 1,000 dates each: 1.2 s for a week, 3.8 s with no `to`.

## Who may see such an event?
- As before: the ids go through `ws_refs_resolve()` for the person who asked; a role 3 user gets the events of their own calendars.

## How do the other reads by a range find one?
- `GET /calendars/events` (Site API, MCP) and `read_module` with `calendar_events`: by any of its dates, through from and to: `api/api-calendar-events-window.md`. `starts_after` and `starts_before` stay the first start.
- The SQL that leaves out what cannot reach the range is shared: `pg_calendar_event_repeats_sql()`, `pg_calendar_event_reaches_sql()`.

## What did it fix?
- PR #22420: a weekly event that began in November was not found for "what is on next week?", so the assistant said that nothing was on. Tests: `tests/calendar_event_days_test.php`, `tests/workspace_ai_search_tools_test.php`.

Related: docs/memory/workspace/workspace-event-repeat-told.md, docs/memory/workspace/workspace-ai-search-messages.md
