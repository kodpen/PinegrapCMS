---
name: event-visitors-by-kind
description: The report Visitors by kind (Calendars): pieces sold, refunded and people checked in by kind for a month of visits, which month a piece counts in, a series, the rights, CSV and API
module: event_visitors
---

## What does Visitors by kind show?
- `event_visitors.php` (Calendars menu, while Tickets is on): a month, all events or one, a row a kind with "Pieces sold", "Refunded", "People checked in". "Export" gives the same by event and kind as CSV. Before, the door's list gave one date at a time and no kind.
- The API and MCP: `GET /calendars/visitors` (`month`, `event_id`; scope `orders:read`, as an event's tickets). One function reads both: `pg_event_visitors_read()`.

## Which month does a piece count in?
- The month of the date it was sold for, never of its order; the page says so.
- A series whose dates share their places is sold as a whole: its pieces stand in the month of its first date, its people in the month they came.

## What counts as sold, refunded, come?
- Sold: the pieces of placed orders that are not cancelled, refunded ones among them; a date taken off the calendar still counts while its orders stand.
- Refunded: what the returns and refunds by lines say (`pg_calendar_event_returned_sql()`), never the order's status.
- People: tickets checked in times the places a piece of the kind takes now, one person where it takes none, as the door says.

## Whose events?
- Those this person may check in (`pg_check_in_day_allowed()`): all for roles 0-2, else the calendars they manage.

## How many queries?
- One each for the events, the sold pieces, the check-ins and the kinds, whatever the number of events; an order with a refund by lines adds the read of its note.

## How are two events of one name told apart?
- `pg_event_visitors_labels()`: a name that repeats gets the hour the event starts at, then its first date where the hour is the same, then its number; one that stands alone stays as it is. In the event picker and the CSV; the API keeps `event_name` plain beside `event_id`.
- A repeating event has one hour a day, so a film shown twice a day is two events with one name; before (#22781) the picker and the CSV showed two equal rows.

Tests: `tests/event_visitors_test.php`.

Related: docs/memory/commerce/event-ticket-kinds.md, docs/memory/commerce/event-refunded-places-read.md, docs/memory/commerce/event-tickets-api.md
