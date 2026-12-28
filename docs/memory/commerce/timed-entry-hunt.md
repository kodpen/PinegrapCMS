---
name: timed-entry-hunt
description: Bug hunt of timed-entry tickets (2026-12-28, #22438), from the day and hour to the door: an oversold kind without a bell, a return that listed tickets a reservation had lost, what was read clean
module: event_ticket_kinds, event_ticket_form, event_ticket_move, event_ticket_fewer
---

## What was the area?
- The plan of `timed-entry-tickets.md` (TT1 to TT9) as people meet it: kinds of ticket and their places, the cart, a move, fewer pieces, a closed day, Create Order, the API, the door, the month's figures.
- Tried on a sandbox: four daily events, three kinds (an adult, a family that takes four places, a free baby that takes none), one event without a limit of places. The site stood in Europe/Berlin, screens at 390 px in Turkish and German.

## What was fixed (#22438)?
- Two buyers who pay for the last pieces of a kind at the same moment pass the check together, and the bell names the order. It stayed silent where the event does not limit its places, so a guided visit with "Most per date" was oversold and nobody knew. `pg_order_complete_places_short()` asks for every order that holds a reservation.
- After "Fewer pieces" the return screens still listed the tickets the line had lost: "Ticket 2 · Voided" under a line of one ticket, as if it had been returned. `pg_return_tickets_lines()` reads the tickets still on the line.

## What was tried and is clean?
- The last places: the second buyer is refused on the reserve form or at the checkout, a baby left alone on its date goes with the adult, nothing is charged.
- A family moved to another hour, then refunded: its four places come back on the new date alone, the other tickets of the order stay valid.
- Fewer pieces, then "Payment Received": the new total, one void ticket, one place back.
- "Close this day" with two orders on it: the dates go, the result names whom to call, the buyer's page reads "Not on the calendar", the ticket can still be moved.
- The door on "Today, all entries": valid, early, used, another date, made smaller and returned each say so. "Visitors by kind" gives the same numbers.
- Create Order with a family and a baby on one date.

## What was only read?
- The API's move and reduce, reminders after a move, the waiting list by kind, a series that shares its places.
- The clock change: an entry from 02:30 to 03:00 on the spring night has no length, as that hour does not exist; daytime entries keep their hours.
- Another time zone: a date alone and the door's hours are drawn in the site's zone, whatever the person's own is.

## What was left?
- "Bookings close" counts hours, so "1 day" before an entry on the day after a clock change ends an hour earlier or later by the clock.
- German wording of the newest texts is missing until the pack is topped up at the version cut (`version-cut-language-packs.md`).

Tests: `tests/event_ticket_kinds_test.php`, `tests/event_ticket_fewer_test.php`.

Related: docs/memory/commerce/timed-entry-tickets.md, docs/memory/commerce/event-ticket-kinds.md, docs/memory/commerce/event-ticket-fewer-pieces.md
