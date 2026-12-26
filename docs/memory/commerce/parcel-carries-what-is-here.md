---
name: parcel-carries-what-is-here
description: A line of 60 with 36 in the shop: its label declares 36, and every door that calls the order shipped writes 36, so the 24 go on waiting; the doors, when it is written, what is left alone
module: units_left, shipping_import, order_ship_mark
---

## What was wrong?
- A tracking number that left counts the whole line of an address with no shipped quantity typed (`units-to-send.md`). Of a line with 36 of 60 taken from stock all 60 read as sent, the 24 left the waiting lines, and when they came in they went on sale instead of to the order. A pre-order's 0 of 60 the same.

## What happens now?
- `pg_units_parcel_short()` (`includes/fn/units_left.php`) names an address's lines the shop holds a part of, with the units the next parcel carries: `stock_taken` less what was sent, a bundle as far as its scarcest component. Where the pack is closed, its count of such a line.
- The label declares those units, and its value and weight follow. An address with nothing here at all keeps its lines: the label is made ahead of the goods.
- `pg_units_left_record()` writes them as `shipped_quantity` with `show_shipped_quantity` 1 (0 too), through `pg_units_left_write()`: an audit line of its own and a Site Log line say the software wrote it and why.

## Why is it stored and not read?
- `stock_taken` becomes 60 when the rest comes in, and the first parcel would then read as if it had carried 60.

## When is it written?
- Once, at the door, never when the rest comes in. A quantity is never lowered, and one typed in the same save stands.
- When the address had no parcel that left (`pg_units_address_left()`) and the write makes one leave: a number saved on View Order (`update_order()` with source `panel`, so a Workspace change of an order's tracking numbers too), a delivery date saved on an address with a bought label, the carrier's news (`pg_shipment_tracking_apply()`, job and webhook).

## Which doors call the order shipped without a figure?
- "Mark as shipped", "Mark Shipped Selected", the Workspace's ship action, Import Tracking Numbers, POST /orders/{id}/shipment, ShipWorks. `pg_units_held_lines()` puts `held` on a short line, `pg_shipping_held_line()` cuts its count and adds `waits`; `update_order()` and `shipworks.php` hand those lines to `pg_units_left_write()`. Until 2026-12-26 they counted 60.
- The mark is offered again, and a new number counts the rest, once it came in. While it is not in, nothing is left to mark: "order(s) wait for goods that are not in the shop yet and were skipped". The first report told again counts nothing more.
- Said by `pg_units_waiting_text()` under the button, in the notice, in the file's result and on the Workspace card; the API answers `waiting_lines`. ShipWorks' protocol has no place for it.

## What is left alone?
- Unchanged: a marketplace's order, cash on delivery, a counter sale, an untracked product, a line with no stock record, orders already sent.

## What are its limits?
- Architect (2026-12-26): a second number typed alone does not count the rest; "Mark as shipped" or a typed quantity does.
- A label the carrier moved first, reported by the file or the API only after the rest came in, counts the whole line: nothing stored says its box is older. While the rest is not in, such an address is not offered the mark.
- A number typed by mistake and removed leaves the written quantity: it is cleared beside the line on View Order.
- An address with a parcel reads Shipped, so the rest is not under "To ship" or "Unshipped" (`order-shipped-from-facts.md`); the pick waves offer it.
- A shop that sends goods its stock figure does not hold, or a line sold before its product was tracked (0 taken), reads 0 sent until the quantity is typed.
- A pack closed short on a line whose units are all in stock is not read here.

Tests: `tests/units_left_test.php`, `tests/shipped_doors_held_test.php`.

Related: docs/memory/commerce/units-to-send.md, docs/memory/commerce/arrived-goods-waiting-orders.md, docs/memory/commerce/left-the-shop-counted-once.md
