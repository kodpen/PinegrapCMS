---
name: parcel-carries-what-is-here
description: A line of 60 with 36 in the shop: its label declares 36, and when the first parcel leaves 36 is written as shipped, so the 24 go on waiting; which doors do it, what is left alone
module: units_left
---

## What was wrong?
- A tracking number that left counts the whole line of an address with no shipped quantity typed (`units-to-send.md`). Of a line with 36 of 60 taken from stock all 60 read as sent, the 24 left the waiting lines, and when they came in they went on sale instead of to the order. A pre-order's 0 of 60 the same. Tried on a database, 2026-12-26.

## What happens now?
- `pg_units_parcel_short()` (`includes/fn/units_left.php`) names an address's lines the shop holds a part of, with the units the next parcel carries: `stock_taken` less what was sent, a bundle as far as its scarcest component. Where the pack is closed, its count of such a line.
- The label declares those units, and its value and weight follow. An address with nothing here at all keeps its lines: the label is made ahead of the goods.
- A line that holds nothing: sold on pre-order and not out yet (`pg_preorder_line_waits_sql()`), 0 is declared and written, it has not left. Any other (back orders on, stock at 0, a pre-order whose day came) goes whole and gets nothing written, unless its pack counted it: the stock figure says nothing about the parcel (architect, 2026-12-26, #21454).
- `pg_units_left_record()` writes them as `shipped_quantity` with `show_shipped_quantity` 1 (0 too), with an audit line of its own and a Site Log line that say the software wrote it and why.

## Why is it stored and not read?
- `stock_taken` becomes 60 when the rest comes in, and the first parcel would then read as if it had carried 60.

## When is it written?
- Once: when the address had no parcel that left (`pg_units_address_left()`) and this write makes one leave. A typed quantity is never overwritten.
- Doors: a number saved on View Order (`update_order()` with source `panel`, so a Workspace change of an order's tracking numbers too), a delivery date saved on an address with a bought label, the carrier's news (`pg_shipment_tracking_apply()`, job and webhook).

## Which doors do not?
- The tracking number file, "Mark as shipped", "Mark Shipped Selected", the Workspace's ship action, the API and ShipWorks count every line in full, by the owner's words (`decisions-made-product-123.md`, `decisions-made-product-164.md`). A poll to him is open; one call of `pg_units_left_record()` or `pg_units_parcel_short()` each would do it.
- Unchanged: a marketplace's order, cash on delivery, a counter sale, an untracked product, a line with no stock record, orders already sent.

## What are its limits?
- Architect (2026-12-26): a second number typed alone does not count the rest; "Mark as shipped" or a typed quantity does.
- A number typed by mistake and removed leaves the written quantity: it is cleared by emptying the Shipped box beside the line; a line of help under Tracking Numbers says so while a line has a quantity below its own.
- The address reads Partially shipped (`order-shipped-from-facts.md`).
- A shop that sends goods its stock figure does not hold reads a line it holds a part of as sent only that far until the quantity is typed.
- A pack closed short on a line whose units are all in stock is not read here.

Tests: `tests/units_left_test.php`.

Related: docs/memory/commerce/units-to-send.md, docs/memory/commerce/arrived-goods-waiting-orders.md, docs/memory/commerce/left-the-shop-counted-once.md
