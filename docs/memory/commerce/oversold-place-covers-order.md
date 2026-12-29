---
name: oversold-place-covers-order
description: An event place that comes back first goes to the orders of that date sold without one, oldest first; only the rest goes on sale and mails the waiting list; how both orders say so
module: reservation_spots, order_view
---

## Two orders took one place and one of them is cancelled: who gets the place?
- Architect (2026-12-28, #23055): a place that comes back first covers the standing lines of that date that were sold without one, oldest order first; only the rest goes on sale, and only for the rest the waiting list is mailed. Reason: the owner's of 2026-12-23, a place that never existed must not be sold; the second order holds a valid ticket, so the place is its place.
- Before: two buyers paid for the last place at once, both got a ticket (`places_taken` 1 and 0); the first one's cancel put the place on sale, a third buyer took it and the date had one guest more than places.

## Where is it done?
- Only in `pg_reservation_spots_write()`, mode `give`, under the date's lock, so every road that gives a place back has it: the cancel, a refunded return, a refund by lines, fewer pieces of a line (`event_ticket_fewer.php`), a moved date (its old date) and a raised size of the event (`pg_calendar_event_spots_follow()`). `set` (Remaining Spots typed by hand) covers nobody.
- `pg_reservation_cover_plan()` (pure) shares the places out; `pg_reservation_cover_lines()` reads the date's standing lines: placed, not cancelled orders, oldest order first.
- A line needs what its units that no refund took ask, less what it holds. A line whose `places_taken` is NULL is left as it is: nothing is guessed into it. A cover raises `places_taken`, so a later cancel or refund of that line opens the place again.
- The write returns false when everything went to orders: no date is called freed and nobody on the waiting list is mailed.
- The giving order's own line may be the oldest that lacks a place (2 asked, 1 got, 1 refunded): its other unit keeps it, and no text says so.
- A piece that takes several places and got only some is covered too: a family ticket of 4 that got 1 takes three of four places that come back, one goes on sale (`order_items.piece_places`, #23114; before, all four did). Only a line sold before that column still reads as complete; one that got none is covered.
- An event that grew names no order: "1 added when the event got more places".
- A cancelled order that is restored takes what is left then, as before; short again, it is a line sold without a place and waits for the next one. The team's bell line stays.

## Where does the team read it?
- View Order, the line's grey text of both orders: "Event places: 1 went to order #1002" and "Event places: 1 came from order #1001". Kept as lines of the audit trail on the orders (actions `place_passed` and `place_covered`, `after_json` with `order_item`, `places`, `order`, `order_number`): no column; past the Security screen's years of keeping the text goes, the places stay.
- The cancel box says before the cancel which orders the places go to (`pg_order_event_places_cover_preview()`), and "freed for others" only for the rest.

Tests: `tests/oversold_place_cover_test.php`.

Related: docs/memory/commerce/order-places-taken.md, docs/memory/commerce/reservation-spots-write.md, docs/memory/commerce/event-tickets-waiting-list.md, docs/memory/commerce/paid-order-stock-gone.md
