---
name: units-to-send
description: The one reader of what has left the shop and what is still to send, per order line: pg_units_to_send(), pg_orders_units_to_send(); what counts as sent, refunded before sending, not known
module: units_to_send
---

## How many units of an order have left, how many are still to send?
- `pg_orders_units_to_send($order_ids)` (`includes/fn/units_to_send.php`, `require_once` where needed): order id => line id => `ordered`, `refunded` (given back before sending), `sent`, `to_send`, `known`. The rule itself is the pure `pg_units_to_send($order, $lines, $now, $waiting_days)`. Lines saved for later are left out.
- It is the one reader (architect, 2026-12-24, #19571): a new screen that asks "has this left?" calls it and works out nothing of its own. The orders' Shipped pill reads the same rule by address (#19594).
- Callers: `includes/fn/pack_units.php` hands its answer to the pick waves, Pack, the packing slip, labels, "Mark as shipped", the tracking number file, the Site API's shipment and ShipWorks (`pick-pack-refunded.md`).

## What counts as sent?
- Where a shipped quantity was typed (`show_shipped_quantity`), that many, a typed 0 too. Where none was: all of the line once its address has a tracking number, else none.
- A counter sale (`orders.type` `local`): all, handed over as it was paid.
- `ship_date` and `delivery_date` are never read: the checkout fills them in as an estimate, and staff type real days into the same columns.
- `complete` says nothing: it is the status of every placed order. A pickup handed over has no record but the shipped quantity.

## When is it not known?
- Nothing typed and no tracking number on an order older than `PG_PICK_WAITING_DAYS` (90) days: `known` is false and `to_send` 0. A newer one waits: its units are still here.

## What of refunds?
- The order screen's refunds by lines and refunded returns, as `pg_credit_points_lines_counted()` reads them. A returned unit had been sent; the others were given back before sending as long as an unsent one is there. An invoiced order's refund written before the `points-lines` marker names no lines and counts none.

Tests: `tests/units_to_send_test.php`.

Related: docs/memory/commerce/order-delete.md, docs/memory/commerce/order-mark-shipped.md
