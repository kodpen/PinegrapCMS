---
name: reservation-spots-write
description: The one write path of a calendar event date's remaining places (pg_reservation_spots_write()): take, give, retake, set, the named lock, several rows reduced to one, the errors it fixed
module: reservation_spots
---

## How does a date's count change?
- Only with `CALENDARS`, a reservation item and `limit_reservations = 1`. `pg_order_complete_line_reservation()` calls `pg_reservation_spots_write($id, $date, 'take', $places, $initial, $had, $order_item_id)` (`includes/fn/reservation_spots.php`): the date's row less the places (pieces × the places of their kind, `event-ticket-kinds.md`), never below 0; with no row yet, one row of `number_of_initial_spots - quantity`, never below 0.
- Every other insert or update of `remaining_reservation_spots` goes through the same helper: a cancel (`give`) and a restore (`retake`) in `pg_order_event_places_move()`, a refunded return or refund by lines in `pg_event_tickets_return_places()` (`give`), Edit Event's Remaining Spots (`set`). Only deleting an event removes its rows outside it. `tests/reservation_spots_test.php` fails on any other writer.
- Architect (2026-12-13, #15309): no unique key on the table; each write of a date runs under one named lock, `GET_LOCK(pg_reservation_spots_lock_name(database, event, date), 10)`. A lock not had in 10 seconds stops nothing: the write goes on and one Site Log line says so.
- Several rows of one date found under the lock are reduced to one (see below). `get_calendar_event()` reads unchanged.
- Before that, two first reservations of one date completing at once each found no row and inserted one, and the reader took whichever came first, so sold places showed free again.
- Before PR #1082 (issue #734) the first row was written as initial − 1, so a first booking of 3 seats left 9 of 10 and the event oversold by quantity − 1.
- Before the reservations hunt (2026-12-12) the take was a plain `number_of_remaining_spots - n` on the unsigned column: a date that sold out while the payment was pending hit MySQL error 1690 and the completion stopped with "Query failed.".
- An order line named in the call keeps the places it got (`order-places-taken.md`).
- A write that turns the date full, or opens it, for a ticket kind marks the page cache (`platform/page-cache-customer-posts.md`).
- A `give` first covers the date's orders sold without a place (`oversold-place-covers-order.md`): `$order_item_id` is then the line that gives, and the return is whether places went on sale.
- `$had` is set to the places the date had before the write; an order that asked more raises the `oversold` bell (`paid-order-stock-gone.md`, #18222).

## How is a date with several rows counted?
- The smallest row with the write's places moved, but never more than the recount: Edit Event can set the places by hand and no order records that, so the lower one stays. `set` writes its value.
- `pg_reservation_spots_recount()`: the event's initial places less what the date's lines in placed, non-cancelled orders hold. A line holds the places it got (`places_taken`), every place asked when that is NULL (its pieces × their kind's places), less what its refunds opened (returns, and the order screen's refunds by lines). Edit Event's changed size (`calendar_event_changed.php`) reads the same recount.
- The write reads the initial places from the event itself; a caller need not pass them. An event that is gone has no recount: the smallest row counts.
- The status and the refund are stored before the places move, so the recount already has a cancel and a refund in it. An order taking or restored is left out of it and its places are taken after.
- Before (PR #18777): the recount took off the places asked and forgot refunds; a cancel, refund or restore passed no initial places, so such a date showed only the places just given back, or none after a restore (whose line then kept `places_taken` 0); a new order was taken off twice.

Related: docs/memory/commerce/order-completion-stock-and-spots.md, docs/memory/commerce/event-tickets-waiting-list.md
