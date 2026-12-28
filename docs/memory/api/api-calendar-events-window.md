---
name: api-calendar-events-window
description: GET /calendars/events with from and to finds a repeating event on each of its days in the window, with in_window on every event; the limits, the order and cursor, how read_module uses it
module: calendar_event_days
---

## How does a client ask what is on the calendar next week?
- `GET /calendars/events?from=2027-01-04&to=2027-01-10`. Every event with a date that touches the window is answered once, a repeating one that began long before it too, and an event that began before it and still runs.
- `starts_after` and `starts_before` stay as they were: the first start alone, the stored order, the same answer. Other people's programs read them. All filters sent together must hold.
- `from` is that moment and later; `to` is inclusive, a bare day counts whole (`api_param_is_end_bound()`). Both are read in the site's time zone. With one of them the other is taken 366 days away.

## What does an event say of the window?
- `in_window`, sent only when a window was asked for: `count` (its dates there; null when the stored count is too large to work out), `dates` (`number`, `start`, `end`; at most 62, the first ones) and `summary` (the sentence of a repeating event, null for the others). `number` 0 is the first date; a removed date is in none of them.
- `start`, `end` and `recurrence` stay those of the first date.

## Where are the dates worked out?
- `pg_calendar_event_days_between()` (`workspace/workspace-event-search-any-date.md`), on the calendar's own walk. The SQL that leaves out an event which cannot reach the range is shared with the assistant's search: `pg_calendar_event_repeats_sql()` and `pg_calendar_event_reaches_sql()` in `includes/fn/calendar_event_days.php`.
- `includes/api/calendar_window.php` holds the window: its bounds, the page and `in_window`.

## In what order, and how does the cursor go on?
- By the event's first date in the window, then by id. The cursor holds that wall-clock time as a number read in UTC (`api_calendar_window_key()`), so an hour a clock change repeats or skips neither loses nor repeats an event.
- It begins with `w.`: a cursor of the list without a window is 400 `invalid_cursor` here, and the other way round. The other filters and the window have to stay the same from page to page.
- The events of one date are read a page at a time in SQL; the repeating ones that can reach the window are all placed for each page.

## What are the limits?
- A window longer than 366 days, or one that ends before it starts: 422 `validation_failed` on `to`.
- More than 1,000 repeating events the owner may see that can reach the window: 422 on `from`, which says to name a calendar or a search. Nothing is left out in silence.
- A stored repeat count above 2,000 is found by its first date alone, `count` is null and `summary` says so.

- Only the dates of the page's events are kept: over a year, all of 1,000 events' dates took 175 MB more.
- Measured on a sandbox (2026-12-28): 1,500 random events, a page of a year 0.3 s, and the same events in the same order as a walk of every event without the SQL, over seven windows in five time zones. 1,000 daily events of 2,000 dates each: 2.5 s for a week, 3 to 4 s for a year.

## Who sees what?
- As before: the calendars of `api_calendar_ids_visible()` are part of both reads, before any limit, so a limit tells nothing of a calendar the owner may not open.

## How does Pinegrap AI read it?
- `read_module` with `calendar_events` sends its from and to as this window. A repeating event has `on_range` (the `summary`) in place of the list of dates, which would fill the answer; an event of one date has neither.

## What did it fix?
- The rest of PR #22420: a weekly event begun months ago was missing from "next week" over the Site API, MCP and `read_module`. Tests: `tests/api_calendar_window_test.php`.

Related: docs/memory/workspace/workspace-event-search-any-date.md, docs/memory/ui/calendar-repeat-walk.md, docs/memory/api/api-calendars-hunt.md
