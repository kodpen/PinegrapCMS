---
name: order-returns-events
description: The order.return.* webhooks (requested, approved, received, refunded): payload, where each is announced and why refunded is not from the move, what is not announced, the Workspace trigger
---

## What does an order.return.* event carry?
- `pg_return_announce()` → `pg_announce()` with `pg_return_event_payload()` (pure): `id` is the ORDER id (every `order.*` event; `ws_events_record_of()` tags and links the order by it), `order_number`, `return_id`, `ship_to_id`, `status` after the move, `source`, `reason`, `items`. Extras come after and never replace these.
- `items`: [{order_item_id, quantity, pieces, exchange_product_id, parts}]. `pieces`: the numbers of the pieces named, null while not said. `parts`: a set's products with the units kept ([[order-returns-set-kept-told]]).
- `tests/returns_events_test.php` gives the order, the delivery, the person and the lines different ids, so a field read from the wrong column fails.

## Where is each one announced?
- `order.return.requested`: `pg_return_create()` after COMMIT and RELEASE_LOCK, never on a repeat. Any source announces (My Account, the API, the panel's `add_return.php`).
- `order.return.approved` / `.received`: `pg_return_staff_move()` (one screen, each request of a bulk approval) once it has let go of the order's lock, and only when `pg_return_move()`'s conditional UPDATE took the row, so the losing side of two moves announces nothing. It passes `announce => false`; `pg_return_move()` announces itself only for a caller that does not.
- `order.return.refunded`: `pg_return_refund()` after its lock, with `amount`, `refund_method` (driver, manual) and `unclear`, the values the return keeps too (order-returns-refund-columns.md). Not from `pg_return_move()`: the refund moves to refunded before the service is asked and reverts on a refusal.
- An unclear answer announces nothing until its attempt is settled as paid, so `unclear` is always false (commerce/order-refund-attempts.md); a refusal announces nothing. A refund that came back later is told by `order.refunded` alone (`api/order-refunded-event.md`), which is sent for the return's refund too.
- Rejected, shipped, closed and a withdrawal are not announced; the catalogue lines (`api_webhook_events()`) say so.

## What does the Workspace get?
- `order.return.requested` is in `pg_event_workspace_events()` and `ws_events_catalog()` (shop block, record order, right ecommerce, no filter): a scheduled action can start on it; the placeholders are the order's. Not in `ws_events_watched()` (its docblock says so): watching channels are not told, and `ws_watch_line()` has no line for it.
- `order.return.approved`, `.received` and `.refunded` are kept too (#7261): a flow can start on them, `.refunded` with `refund_method` as an output (workspace/workspace-flows-webhook-start-events.md).

## Routes?
- commerce/order-returns-api.md.
