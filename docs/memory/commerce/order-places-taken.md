---
name: order-places-taken
description: order_items.places_taken: the event places an order line really got, written once under the date's lock; a cancel or a refund opens only those, the order screen says asked and free
module: reservation_spots
---

## Which places does a cancelled or refunded order give back?
- Only the places its lines got. `order_items.places_taken` (INT UNSIGNED NULL) keeps them per line; NULL = not written (a line from before the column, a line that takes no place), 0 = it got none.
- Before: a line that asked 3 on a date with 1 left took 1, and its cancel opened 3, so the date sold two places it never had (#18222).

## Who writes it?
- `pg_reservation_spots_write()` as it takes, under the date's lock: min(places left, places asked) of the line. A cart or an unfinished order writes nothing.
- A restored order takes its places again and writes the column anew with that moment's figure.

## How many places open?
- A cancel opens the places taken less those the refunds already opened.
- A refund opens the rise of min(units refunded so far in all, places taken): the units that got a place come back first, a unit that got none opens none.
- A NULL line opens every place it asked, as before.

## What does the order screen say?
- A line that got fewer places than it asked says both figures; nothing when they are equal or not recorded. The team's `oversold` bell line stays (`paid-order-stock-gone.md`).

Related: docs/memory/commerce/reservation-spots-write.md, docs/memory/commerce/order-stock-taken.md, docs/memory/commerce/event-tickets-returns.md
