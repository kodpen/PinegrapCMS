---
name: parcel-carries-what-is-here
description: A line of 60 with 36 in the shop: its label declares 36, and every door that calls the order shipped writes 36, so the 24 go on waiting; the doors, when it is written, what is left alone
module: units_left, shipping_import, order_ship_mark
---

## What was wrong?
- A tracking number that left counts the whole line of an address with no shipped quantity typed (`units-to-send.md`). Of a line with 36 of 60 taken from stock all 60 read as sent, the 24 left the waiting lines and went on sale when they came in.

## What happens now?
- `pg_units_parcel_short()` (`includes/fn/units_left.php`) names an address's lines the shop holds a part of, with the units the next parcel carries: `stock_taken` less what was sent, a bundle as far as its scarcest component. A closed pack's count goes first (`pick-pack-parcels.md`).
- The label declares those units, and its value and weight follow. An address with nothing here at all keeps its lines: the label is made ahead of the goods.
- A line that holds nothing: sold on pre-order and not out yet (`pg_preorder_line_waits_sql()`), 0 is declared and written, it has not left. Any other (back orders on, stock at 0, a pre-order whose day came) goes whole and gets nothing written, unless its pack counted it: the stock figure says nothing about the parcel (architect, 2026-12-26, #21454).
- `pg_units_left_record()` writes them as `shipped_quantity` with `show_shipped_quantity` 1 (0 too), with an audit line of its own and a Site Log line that say the software wrote it and why.

## Why is it stored and not read?
- `stock_taken` becomes 60 when the rest comes in, and the first parcel would then read as if it had carried 60.

## When is it written?
- Once, at the door, never when the rest comes in. A quantity is never lowered.
- `pg_units_left_new()`, with the parcels that left before and after the write (`pg_units_parcels_left()`): a number saved on View Order (`update_order()` with source `panel`, so a Workspace change too), a delivery date saved on an address with a bought label, the carrier's news (`pg_shipment_tracking_apply()`).

## Which doors call the order shipped without a figure?
- "Mark as shipped", "Mark Shipped Selected", the Workspace's ship action, Import Tracking Numbers, POST /orders/{id}/shipment, ShipWorks. `pg_units_held_lines()` puts `held` on a short line, `pg_shipping_held_line()` cuts its count and adds `waits`; `update_order()` and `shipworks.php` write those lines with `pg_units_left_write()`.
- The mark is offered again, and a new number counts the rest, once it came in. While it is not in, nothing is left to mark: "order(s) wait for goods that are not in the shop yet and were skipped". The first report told again counts nothing more.
- While the rest is not in, an address whose label the carrier moved is not offered the mark.
- Said by `pg_units_waiting_text()` under the button, in the notice, in the file's result and on the Workspace card; the API answers `waiting_lines`.

## What is left alone?
- Unchanged: a marketplace's order, cash on delivery, a counter sale, an untracked product, a line with no stock record, orders already sent.

## What are its limits?
- A number typed by mistake and removed leaves the written quantity: it is cleared by emptying the Shipped box beside the line; a line of help under Tracking Numbers says so while a line has a quantity below its own.
- The address reads Partially shipped (`order-shipped-from-facts.md`).
- A shop that sends goods its stock figure does not hold reads a line it holds a part of as sent only that far until the quantity is typed.
- A pack closed short on a line whose units are all in stock is not read here.

A further parcel: `second-parcel-counts-the-rest.md`. Nothing here at all: `mark-skips-what-is-not-in.md`.

Tests: `tests/units_left_test.php`, `tests/shipped_doors_held_test.php`.

Related: docs/memory/commerce/units-to-send.md, docs/memory/commerce/arrived-goods-waiting-orders.md, docs/memory/commerce/left-the-shop-counted-once.md
