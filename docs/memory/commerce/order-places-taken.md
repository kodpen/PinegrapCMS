---
name: order-places-taken
description: order_items.places_taken: the event places an order line has got so far, written under the date's lock; a cancel or a refund opens only those, View Order says "Event places: 3 asked, 1 free"
module: reservation_spots, order_view
---

## Which places does a cancelled or refunded order give back?
- Only the places its lines got. `order_items.places_taken` (INT UNSIGNED NULL, `upgrade_2026_11_0_places_taken()`) keeps them per line; NULL = not recorded (a line from before the column, a line that takes no place), 0 = it got none.
- Before: a line that asked 3 on a date with 1 left took 1, and its cancel opened 3, so the date sold two places it never had (#18222, PR #18664).
- Owner (2026-12-23): the places got are kept in a column and only those come back, because a place that never existed must not be sold; the upgrade fills no row and the team's bell line stays.

## Who writes it?
- `pg_reservation_spots_write()`, under the date's lock (`pg_order_places_taken_record()`): min(places left, places asked) of the line, raised when a place that came back covers it. A cart or an unfinished order writes nothing.
- A `take` of a line that has the figure already takes nothing again, so a completion run twice takes once.
- A restore (`retake`) goes line by line and writes the column anew: the places got now plus the units refunded before. It counts the places got so far, those refunds gave back included. A date with no row takes nothing and keeps the old figure.
- A restore with tickets off after a cancel that gave the places back takes none: `pg_order_event_places_none_held()` writes the refunded units' places alone (`event-places-restore-note.md`).

## How many places does one piece of the line take?
- `order_items.piece_places` (INT UNSIGNED NULL, #23114): the places a piece took at the sale, written in the same UPDATE as `places_taken`. Before it was guessed, so a family ticket with 1 of 4 places read as complete, and a changed kind changed sold tickets.
- A move to another date writes the new date's size; a restore, a cover and a return leave it. NULL = a line from before the column: guessed as before.
- Read by returns, covers, the recount, the door ("Admits 4 people"), Visitors by kind and the events' place counts. In a row `sold_places` is this column and `piece_places` what the kind takes now. Readers check `pg_schema_has()`, so a site without the column works as before.

## How many places open?
- `pg_reservation_places_to_open($taken, $asked, $before, $units)` (pure): the rise of min(units given back so far, places taken). A cancel passes the units no refund took. The units that got a place come back first, a unit that got none opens none; over all refunds and the cancel exactly the places taken open.
- An opened place goes first to the date's orders sold without one, which raises their figure; only the rest goes on sale (`oversold-place-covers-order.md`).
- A NULL line opens every place it asked, as before.
- Two lines of one order on one date: figured per line, then summed per date (`pg_order_event_places()`). A date that opens none, or whose places all went to orders, mails nobody on its waiting list.

## What does the order screen say?
- View Order, the line's grey text: "Event places: 3 asked, 1 free; tickets issued: 3" (`pg_order_view_line_places()`, one read per order); nothing when equal or not recorded, no ticket part with tickets off.
- Architect (2026-12-23): tickets stay as many as asked, because the order completes as submitted (`workflow/decisions-made-product-292.md`).

## Who copies the column?
- Neither: carts, the counter sale, renewals and marketplace orders insert lines by column name, so a new line starts NULL. The personal data export reads the whole row and carries it; the orders CSV and the API do not name it.

Tests: `tests/order_places_taken_test.php`, `tests/order_piece_places_test.php`.

Related: docs/memory/commerce/reservation-spots-write.md, docs/memory/commerce/paid-order-stock-gone.md, docs/memory/commerce/event-tickets-returns.md, docs/memory/commerce/order-stock-taken.md
