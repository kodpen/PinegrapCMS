---
name: event-check-in-dates-together
description: The date select of Ticket check-in reads its dates together: about ten queries however many dates hold tickets, what is read once, when a date says "Ended", the figures
module: event_check_in
---

## How does the check-in page read the dates of its list?
- `pg_check_in_picks()` (`includes/fn/event_check_in.php`): the sold dates (`pg_check_in_picks_nearest()`), then the events the person may check in (`pg_check_in_day_allowed()`), then those events with their rooms and the dates taken off (`pg_check_in_events_read()`), each in parts of 200 ids (`PG_CHECK_IN_EVENTS_PART`). `pg_check_in_picks_dated()` makes the rows without a query.
- It read each sold date on its own with `get_calendar_event()` and `pg_calendar_event_date_gone_now()`, eight queries or so a date: the page of a museum with 1,000 sold dates opened slowly (#21308).
- Never call those two, or `pg_event_ticket_series()`, in the loop over the dates.

## How are the days of a daily event counted?
- One by one, each kept, so the next goes on from the last (`pg_check_in_event_day()`). Counted from the first day each time, a long daily event costs its length again for every date.
- The start and end of a date are those of `get_calendar_event()`: the clock time stays across a change of summer time.

## When does a date in the list say "Ended"?
- From six in the morning after its last day, whatever its end time, as in the door's answers: `get_calendar_event()` returns no `show_end_time`, so `pg_check_in_date_ends()` takes every end as one not shown. `pg_check_in_events_read()` leaves the column out to say the same.
- "Entries of the day" does read the column, so its entries are late from their own end.

## What does it cost?
- Sandbox, MariaDB 10.11, 1,202 dates sold, 556 in the list (2026-12-26): 11 queries and 48 ms, before 4,406 and 1,000 ms; the whole page 73 ms, before 1,326 ms. With one date 6 queries and 2 ms, before 14 and 5 ms. Memory at its highest is the same, 1.6 MB: the sold dates themselves.
- The old and the new list were equal to the byte for five accounts (two members of staff on different calendars, a manager, an administrator, commerce rights alone) in three time zones with summer time.

Tests: `tests/event_check_in_test.php`.

Related: docs/memory/commerce/event-tickets-check-in.md, docs/memory/commerce/event-check-in-day.md, docs/memory/commerce/event-changed-notice.md
