---
name: counter-sale-event-date
description: Create Order reserves an event's date for a kind of ticket: which products ask for a date, the window, what is refused, how two sales at once share the last places
module: counter_sale_event
---

## How does staff sell a ticket with its date?
- A product that is nothing but an event's ticket (`event-ticket-only-by-date.md`) goes on the cart without a date, its line says "No date chosen" and the window "Choose a date" opens by itself. One that is sold without a date too gets "Choose a date" on its line and no window.
- The window lists the dates of every published event that sells the product, by day from a day on, the list of `event-ticket-move.md`. A full date is shown and cannot be picked: "Full", "Sold out for this kind" (its "Most per date") or "Not enough left" with the pieces of the kind still for sale (`pg_event_ticket_move_pieces_left()`), not the places of the date.
- What the list says is left is less what the cart's other lines hold of the date, their places and the pieces of the kind (`beside` of `pg_event_ticket_move_dates()`). Before, it said "5 left" beside a refusal of "2" (#21987).
- A ticket scanned again while its line has a date starts a line of its own; the same date picked joins the two.
- The places are taken when the sale is completed, paid or not, and return when the order is cancelled (with "Tickets" on). "Sale complete" links to the tickets page, as a counter sale mails none.

## What is refused?
- `pg_counter_event_errors()` is the one check, on a picked date, a raised quantity and "Complete the sale": a date that is gone, over or not published, more tickets than it has places for or than the kind's most per date. The cart's lines of one date share its places. The line then keeps the date and the quantity it had. On a picked date the refusal says how many more fit, not how large the joined line may be.
- Only as the sale completes: a ticket without a date, and one without a place that stands alone on its date.
- "Bookings close" does not bind staff. Commerce rights are enough: the site sells the same dates to anybody.
- Still refused at the counter: a set with a ticket in it, a ticket in a pasted list, `POST /orders`: none of them can name a date.

## What keeps two sales from the same last places?
- `pg_local_order_complete()` holds the locks of all its dates (`pg_counter_event_lock()`, `reservation-spots-write.md`) from the check until the lines took their places. A checkout of the site takes the same lock, so it waits; the till that comes second is refused with what is left. Tried with three tills at once on MariaDB: one sells.
- A refusal gives the locks back with the end of the request.

## How is a line without its date written?
- `add_order_item()` refuses a ticket without a date, so `pg_counter_event_add()` hands it a date number no event has and takes the event off the new line at once. A line left with that number is refused as a date that is gone.

Tests: `tests/counter_sale_event_test.php`.

Related: docs/memory/commerce/counter-sale-overview.md, docs/memory/commerce/event-ticket-kinds.md
