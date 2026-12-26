---
name: order-ship-marks-read-once
description: View Order reads the order once for the ship marks and "Mark as delivered" cards of all its addresses; a mark that is written reads again
module: order_ship_mark, delivery_told
---

## How often does View Order read the order for its addresses' marks?
- Once, before the addresses are drawn: `pg_orders_units_to_send()` for the order, and from it `pg_order_ship_marks_read()` and `pg_delivery_told_order_read()`. Each address gets them as `$read`; the functions below take the units as `$units`. `pg_pack_order_view_states()` takes all addresses in one call.
- Before, the units of the whole order were worked out five times an address: an order of 10 addresses took 947 statements, now 536; one address of 40 lines 428, now 404.

## May a save use what the screen read?
- No. Without `$read` / `$units` everything is read at that moment, and that is how a mark is written: `submit_mark_shipped` in `view_order.php` under the order's lock (`order-mark-shipped.md`) and `includes/workspace/change_order_ship.php`.

## What is skipped?
- `order_packs` is read only for an address that has a pack, and what is still in the box (`pg_pack_box_refunded()`) only when a unit was refunded before it was sent: without one neither sentence of `pg_pack_box_refunded_text()` can come up.

Test: `tests/order_ship_mark_test.php` (150 orders drawn at random, read once and address by address).
