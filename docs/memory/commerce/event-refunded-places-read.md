---
name: event-refunded-places-read
description: One read of the units of an event's order lines that refunds took (pg_calendar_event_returned_sql()): returns and the order screen's refunds by lines, who reads it, which refunds free no place
module: reservation_spots, calendar_event_changed
---

## Which units of a reservation line are nobody's any more?
- Those of refunded returns and those View Order's refund by lines noted on `order_refunds.notes`; a unit both name counts once. `pg_calendar_event_returned_sql($of)` (`includes/fn/reservation_spots.php`, loaded on every request: the checkout's recount asks it too) answers them as an SQL expression over `order_items`; `$of` is a condition that names the lines the caller asks about.
- SQL cannot read the notes, so `pg_calendar_event_noted_units($of)` finds the orders with such a note, asks `pg_event_tickets_refunded_units()` for each and the expression carries the figures as a `CASE` on the line's id. Every other line sums its refunded returns.
- A caller passes its own event or line; without `$of` (the notice) every noted reservation line of the site is read: right, only slower.
- Before (#19289): it summed refunded returns only, so after a refund by lines the place was free again while "Places reserved here" still counted it and "Manage Reservations Separately" stayed locked.

## Who reads it?
- `pg_calendar_event_places_reserved()`: "Places reserved here" on Edit Event (Delete, a save that moves the event) and on Remove and Unremove of one date.
- `pg_calendar_event_places_sold()`: the lock of "Manage Reservations Separately" (`calendar-separate-places-locked.md`).
- `pg_calendar_event_notice_holders()`: who is mailed by "Notify the people who reserved".
- `pg_calendar_event_messages_unreserved_sql()`: a waiting reminder of a reservation refunded whole is cancelled.
- `pg_calendar_event_reservation_over()`: a flow writes no more to somebody who gave the place back.
- `pg_reservation_spots_recount()`: the places the orders leave free (`reservation-spots-write.md`).
- A new question about who still holds a place uses it too, never its own sum of returns.

## Which refunds free no place?
- An amount refunded without lines: nothing says which place it was for, so every screen still counts all of them.
- With "Tickets" off no refund and no cancel opens a place by itself (`event-tickets-waiting-list.md`): the units are nobody's here, Remaining Spots is set by hand.

Tests: `tests/calendar_event_refunded_places_test.php`.

Related: docs/memory/commerce/event-tickets-returns.md, docs/memory/commerce/calendar-separate-places-locked.md, docs/memory/commerce/reservation-spots-write.md
