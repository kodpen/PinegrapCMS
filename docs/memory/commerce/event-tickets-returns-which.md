---
name: event-tickets-returns-which
description: Which tickets of a line a refund voids (#20508): the pieces the return names, else unchecked first and highest unit first; the refund by lines, a recorded return after it, a restore
module: event_tickets
---

## Which tickets does a refunded return void?
- The ones the return names (`order_return_items.pieces`: a piece's number is the ticket's `unit`), checked in or not (#20508). Before, the highest unit became void whatever was named.
- `pg_event_tickets_return_pick()` (pure) fills what is not named from the line's tickets that are not void: first those not checked in (`valid`), highest unit first, then a checked-in (`used`) one. Tickets another open return names come last. More returned than tickets voids all there are.
- `pg_event_tickets_lines_refunded()` writes them: one `UPDATE … SET state = 'void'` per line on the picked ids, `state <> 'void'` kept in the WHERE.

## And the refund by lines on View Order?
- A refund by lines on View Order names nothing itself: it takes the tickets the order's open returns name first (goods received before the others). A return recorded for units it already gave back ends the tickets it names and gives as many unnamed ones back: one unit stays one ticket and one place.

## And a cancel and a restore?
- A cancel voids every ticket; the restore gives them back and voids again the ones refunded returns name, then as many more as the refunds took (`pg_event_tickets_returns_reapply()`).

Test: `tests/event_tickets_returns_test.php`.

Related: docs/memory/commerce/event-tickets-returns.md, docs/memory/commerce/order-returns-pieces.md, docs/memory/commerce/order-returns-without-delivery.md
