---
name: event-places-resized
description: An event made smaller, larger, or with its limit switched off and on after tickets were sold: which orders have a place then, what a cancel opens, what View Order says, who is told
module: calendar_event_places
---

## What happens when an event gets fewer places than it has sold?
- The tickets stay valid. The newest lines of the date lose their place on paper: their `order_items.places_taken` goes down (`pg_calendar_event_places_settle()`, `includes/fn/calendar_event_places.php`, called by Edit Event after its other writes), as an order sold beyond the places has it.
- So a place that comes back covers them first and goes on sale only after them (`oversold-place-covers-order.md`). Before (#24275): 8 sold of 10, the event made 5 places small, one cancel put a place on sale though 7 tickets were out.
- View Order says of such a line "Event places: 1 asked, 0 free".
- `order_items.piece_places` is written with it: a line that holds a part and has no size of a piece is guessed wrong.
- Only a date with no place left is short. A number typed for Remaining Spots stands, and places added by hand make no order short: never more is taken off than the save took beyond the free places.

## And when it gets more places?
- Its orders without a place come first, the rest goes on sale; also where Remaining Spots was typed in the same save.

## What when the limit was off for a while?
- While "Limit Reservations" is off no sale takes a place and no cancel gives one back. Switched on again, every date is counted from its orders: the event's places less what they hold. More sold than it has: the newest are without a place, as above.
- The date whose Remaining Spots was typed in that save keeps the number. Places held back by hand before the limit went off are not remembered.

## Who is told?
- Those waiting for a date that has places again, also when the limit is switched off (`pg_calendar_event_places_unlimited()`).

Tests: `tests/event_places_resized_test.php`.

Related: docs/memory/commerce/event-changed-after-sale-hunt.md, docs/memory/commerce/reservation-spots-write.md, docs/memory/commerce/order-places-taken.md
