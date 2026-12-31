---
name: event-places-restore-note
description: How a restored order knows whether its cancel gave the event places back (note event_places_back_<order id>), orders without it, a date's bound, and what the Restore Order question says
module: reservation_spots, order_view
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

## What does the Restore Order question say of the places?
- Architect (2026-12-31): it names event places as it names stock, how many the order asks for and how many are free, by event date when there are several. Before, a family ticket of 4 with 1 place free only asked "Are you sure", and the shortage was read on the order afterwards.
- All free: "4 event places are taken again, as far as they are free.", the stock sentence's way. Short: "Event places: 4 asked, 1 free now."; with several dates each short one by the event's name and date. Tickets off, or a cancel that kept the places: nothing, for nothing is taken.
- One reading: `pg_order_event_places_restore_takes()` gives the restore its lines and the question its figures (`pg_order_event_places_restore_preview()`).
- View Order alone asks a question; the API restores without a sentence.

## What is said after the restore when places are missing?

- Architect (2026-12-31): View Order's notice and the Workspace's answer name the shortage too, from the question's builder (`pg_order_view_restore_places_text()`), so the wording cannot part. Before, both took the order back without a word.
- It tells what happened: "Event places: 4 asked, 1 free at the restore."; with several dates each short one by name. All free: nothing.
- `pg_order_view_restore_places()` is read BEFORE `pg_order_restore_cancelled()`, in the same request: afterwards the order's own places are taken. View Order shows it as a warning, the Workspace in its notice, both after the pre-order limit's sentence.

Tests: `tests/event_places_restore_test.php` (the eight switches, twice in a row, on `tests/helpers/event_places_restore_run.php`).

Related: docs/memory/commerce/event-tickets-waiting-list.md, docs/memory/commerce/order-places-taken.md, docs/memory/commerce/order-restore.md
