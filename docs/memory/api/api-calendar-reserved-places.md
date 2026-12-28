---
name: api-calendar-reserved-places
description: External API, reserved_places: how many places of a calendar event are reserved, answered by its deletes and by a change that moves it, dry runs too
module: calendar_event_changed
---

## How does an API client hear that a deleted event had people on it?
- By `reserved_places` in the answer of `DELETE /calendars/events/{id}` and `POST …/delete`, sent whether or not `notify_reserved` is; 0 when nobody holds a place. A dry run gives it in `detail`, so an assistant can tell the person before it deletes (PR #21596).
- Before, the count came only as `reserved_told`, with `notify_reserved` true: a client that did not send it deleted an event with people on it and never heard of them. `reserved_told` is as it was.

## And a change?
- `POST /calendars/events/{id}` answers it when the start, the end, all day or the location becomes another (`api_calendar_event_moved_by()`), counted before the write. A new name, or the same times sent again, does not carry the field.

## What is counted?
- The event screen's number, `pg_calendar_event_places_reserved()`: places, not people, on dates still to come, of placed orders not cancelled and units not refunded; a ticket kind counts the places one piece takes.
- Null while the shop is off: orders are not read then. No name, address or number is answered. Whoever may write the event gets the count, as the event screen shows it to them.

## What does it cost?
- 7 queries, for a series of any length: the function reads the event and its removed dates once and works the dates out (`pg_calendar_event_date_to_come()`). Before, it read each held date by itself: about 2,550 queries for a daily series of 365 dates, on Edit Event too (sandbox).
- The two ways gave the same number on 147 of 150 random events. The three others were series with shared places whose last date was taken off the calendar and whose dates left were over: they counted as to come, now as over, as the notice sees them.
- The count of one date (Remove, "Close a day") still reads that date.

Tests: `tests/api_calendar_reserved_places_test.php`.

Related: docs/memory/commerce/event-changed-notice.md, docs/memory/api/api-calendar-event-move.md, docs/memory/workspace/workspace-change-event-reserved.md
