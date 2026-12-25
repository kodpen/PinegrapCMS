---
name: units-to-send
description: The one reader of what has left the shop and what is still to send, per order line: pg_units_to_send(), pg_orders_units_to_send(); what counts as sent, refunded before sending, not known
module: units_to_send
---

## How many units of an order have left, how many are still to send?
- `pg_orders_units_to_send($order_ids)` (`includes/fn/units_to_send.php`, `require_once` where needed): order id => line id => `ordered`, `refunded` (given back before sending), `sent`, `to_send`, `known`. The rule itself is the pure `pg_units_to_send($order, $lines, $now, $waiting_days)`. Lines saved for later are left out.
- It is the one reader (architect, 2026-12-24, #19571): a new screen that asks "has this left?" calls it and works out nothing of its own. The orders' Shipped pill reads the same rule by address (#19594).
- Callers: `includes/fn/pack_units.php` hands its answer to the pick waves, Pack, the packing slip, labels, "Mark as shipped", the tracking number file, the Site API's shipment and ShipWorks (`pick-pack-refunded.md`).
- "Has this parcel left?" has one rule too: `pg_shipment_left_shop()`, in SQL `pg_shipment_left_shop_sql()`. The Shipped pill, the quick filters, the search in the Shipping column, the Shipping Report's units, the waiting list and the stock packed boxes hold (`pg_pack_held_rows()`) read it.

- Part sent, the rest to come: `pg_units_part_sent()`, for an address `pg_ship_to_part_sent()` (`order-sent-in-parts.md`).

## What counts as sent?
- Where a shipped quantity was typed (`show_shipped_quantity`), that many, a typed 0 too. Where none was: all of the line once its address has a tracking number that left (below), else none.
- A counter sale (`orders.type` `local`): all, handed over as it was paid.
- `ship_date` and `delivery_date` are never read: the checkout fills them in as an estimate, and staff type real days into the same columns.
- `complete` says nothing: it is the status of every placed order. A pickup handed over has no record but the shipped quantity.

## Does a bought label count as sent?
- Architect (2026-12-24): a number whose only source is the label service (`source` `carrier`) counts once it has moved: `delivered_at` filled, or a status past `created`. A number typed by staff, from a file, the API or a marketplace counts at once.
- `shipped_at` is not read: `pg_shipment_record()` fills it with now when the label is bought, so it would undo the rule.
- "Mark as shipped", the bulk mark and an API call that names the label's number leave the parcel at `created`; they write the shipped quantity, and that counts (the tracking number file: #19747).
- A label voided takes its number away: the address waits again. A delivery taken back sets `created`, so a label-only number reads as not moved until the carrier answers again.
- An address with a label that did not move waits to be picked and packed, but is never offered a second label.
- The customer reads the same rule: the timeline's Shipped step (`pg_shipment_timeline_steps()`, `left` on each parcel), whether a return may be asked for (`pg_return_delivery_state()`), the ship time apps and guests see (`pg_shipment_rows_told()`).
- A cancel reads it by order (`pg_order_parcels_left()`): the customer's gate, the stock default.

## When is it not known?
- Nothing typed and no number that left on an order older than `PG_PICK_WAITING_DAYS` (90) days: `known` is false and `to_send` 0. A newer one waits: its units are still here. A line sold on pre-order counts from its own day (`order_items.preorder_date`) on an order up to 365 days old (#20527).

## What of refunds?
- The order screen's refunds by lines and refunded returns, as `pg_credit_points_lines_counted()` reads them. A returned unit had been sent, as far as so many were: a refunded return of goods still in the shop counts as given back before sending, so they are not picked after their money went back. An invoiced order's refund written before the `points-lines` marker names no lines and counts none.

Tests: `tests/units_to_send_test.php`.

Related: docs/memory/commerce/order-delete.md, docs/memory/commerce/order-mark-shipped.md
