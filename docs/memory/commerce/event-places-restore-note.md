---
name: event-places-restore-note
description: How a restored order knows whether its cancel gave the event places back: the config_text note event_places_back_<order id>, older orders without it, and the bound on a date's free places
module: reservation_spots
---

## How does a restore know which places to take again?
- The cancel notes it: `pg_order_event_places_back_note()` writes the `config_text` row `event_places_back_<order id>`, a JSON of order item id => units whose places it gave back, `{}` when it kept them (tickets or the calendars off). Only an order with a line on an event that limits its places gets the row.
- `pg_order_event_places_restored()` takes places for those units and removes the row; deleting the order removes it too.
- Before (#23231): the units came from the tickets the restore brought back. An order sold with tickets off has none, so its restore took nothing though the cancel had given its places back, and each further cancel and restore put the places on sale once more.

## And an order cancelled before the note was kept?
- Units whose ticket came back, as before; with no such ticket, as many as the date has places left beyond what its standing orders leave (`pg_reservation_spots_over()`, the recount of `reservation-spots-write.md`).
- A cancel with tickets off kept the places, so nothing is beyond and nothing is taken.

## What when tickets are off at the restore?
- Nothing is taken: the places given back stay on sale. Each such line gets `places_taken` for its refunded units alone (0 for most), so View Order says "Event places: 2 asked, 0 free", the next cancel opens nothing, and a place that comes back may cover it (`oversold-place-covers-order.md`).

## Can a date have more places left than its event has?
- Not by a place given back (cancel, refund, a moved or smaller ticket): `pg_reservation_spots_given()` stops at Initial Spots. An event with 0 there has no bound. A number typed on Edit Event stays as typed.
- A stop means the count was too high before, so a Site Log line names the event, the date, the order and the numbers. The note keeps all the units, so a restore takes them off again and the count is right after it.

Tests: `tests/event_places_restore_test.php` (the eight switches, twice in a row, on `tests/helpers/event_places_restore_run.php`).

Related: docs/memory/commerce/event-tickets-waiting-list.md, docs/memory/commerce/order-places-taken.md, docs/memory/commerce/order-restore.md
