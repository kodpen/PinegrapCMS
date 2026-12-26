---
name: event-check-in-dates-together
description: The date select of Ticket check-in reads its dates together: a fixed number of queries however many dates hold tickets, what is read once, what stays as it was
module: event_check_in
---

## How does the check-in page read the dates of its list?
- `pg_check_in_picks()` (`includes/fn/event_check_in.php`) reads the events, the dates taken off, the counts and a member of staff's calendars together, in parts of ids. It read each sold date on its own: some 3,600 queries and 0.45 s with 1,000 dates.
- The list is unchanged: the same dates in the same order, with the same counts, for the same people.

Related: docs/memory/commerce/event-tickets-check-in.md, docs/memory/commerce/event-check-in-day.md
