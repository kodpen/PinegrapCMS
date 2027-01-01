---
name: units-to-send
description: The one reader of what has left the shop and what is still to send, per order line: pg_units_to_send(), pg_orders_units_to_send(); what counts as sent, refunded before sending, not known
module: units_to_send
---

## How many units of an order have left, how many are still to send?
- `pg_orders_units_to_send($order_ids)` (`includes/fn/units_to_send.php`, `require_once` where needed): order id => line id => `ordered`, `refunded` (given back before sending), `sent`, `to_send`, `known`. The rule itself is the pure `pg_units_to_send($order, $lines, $now, $waiting_days)`.
- The one reader (architect, #19571): a new screen adds no rule.
- So does what orders hold on the shelf (`erp/erp-stock-count-held-units.md`).
- Callers: `includes/fn/pack_units.php` hands its answer to the pick waves, Pack, the packing slip, labels, "Mark as shipped", the tracking number file, the Site API's shipment and ShipWorks (`pick-pack-refunded.md`).
- "Has this parcel left?" has one rule too: `pg_shipment_left_shop()`, in SQL `pg_shipment_left_shop_sql()`. The Shipped pill, the quick filters, the search in the Shipping column, the Shipping Report's units and the waiting list read it.
- Part sent: `pg_units_part_sent()`, for an address `pg_ship_to_part_sent()` (`order-sent-in-parts.md`).

## What counts as sent?
- Where a shipped quantity was typed (`show_shipped_quantity`), that many, a typed 0 too. Where none was: all of the line once its address has a tracking number that left (below), less what was refunded before it did (`left-the-shop-counted-once.md`), else none.
- A counter sale (`orders.type` `local`): all; a pre-order: its marked units (`counter-sale-preorder.md`).
- `ship_date` and `delivery_date` are never read: the checkout fills them in as an estimate, staff type real days.
- A line short of stock when its first parcel leaves gets what left written as its shipped quantity (`parcel-carries-what-is-here.md`). A later number counts what came in since (`second-parcel-counts-the-rest.md`).
- `complete` says nothing. A pickup has only the shipped quantity. Several parcels: `pick-pack-parcels.md`.

## Does a bought label count as sent?
- Architect: a number whose only source is the label service (`source` `carrier`) counts once it has moved: `delivered_at` filled, or a status past `created`. A number typed by staff, from a file, the API or a marketplace counts at once.
- `shipped_at` is not read: it is filled when the label is bought.
- "Mark as shipped", the bulk mark and an API call that names the label's number leave the parcel at `created`; they write the shipped quantity, and that counts (the file: #19747).
- A label voided takes its number away: the address waits again. A delivery taken back sets `created`, so a label-only number reads as not moved until the carrier answers again.
- An address with a label that did not move waits to be packed; a second label is only for another parcel.
- The customer reads the same rule: the timeline's Shipped step (`pg_shipment_timeline_steps()`, `left` on each parcel), whether a return may be asked for (`pg_return_delivery_state()`), the ship time apps and guests see (`pg_shipment_rows_told()`).
- A customer's cancel reads it by order (`pg_order_parcels_left()`), stock by unit (`order-cancel-stock.md`).

## When is it not known?
- Nothing typed and no number that left on an order older than `PG_PICK_WAITING_DAYS` (90) days: `known` is false and `to_send` 0. A pre-order line counts from its own day or its product's later one, up to 365 days.

## What of refunds?
- The order screen's refunds by lines and refunded returns, as `pg_credit_points_orders_counted()` reads them. A return's refund keeps how many of its units never left: those count as given back before sending (`order-returns-unsent-units.md`). A return without that figure names sent units first. One not refunded yet counts for nothing (`order-returns-never-left.md`). An invoiced order's refund from before the `points-lines` marker names no lines.

Tests: `units_to_send_test.php`, `orders_units_refunded_test.php`.

Related: `order-delete.md`
