---
name: pick-pack-short-count
description: Short pick's count fix (#11346): drawer switch asks the shelf figure, the location gets max(0, shelf − units held by orders not yet sent), unpaid ones and those without an address too
module: pack
---

## How is the count set down?
- Each row of a product that tracks stock (`products.inventory = 1`, `pg_pack_tracked_products()`) has the switch "Set this location's count to what was found" and a number, default 0. Help: "The units still on the shelf." and "The units of orders not yet sent are taken off."
- `pg_pack_count_fixes()` keeps only switched-on, still missing, tracked products with a whole number 0..`PG_PACK_COUNT_MAX` (the shelf figure).
- Each is `pg_stock_set()` at the order's location (`pg_pack_address()['location_id']`, 0 without locations) with reason `count`, ref the order number, note "Counted at a short pick: {shelf} on the shelf, {held} held by orders not yet sent".
- Then the sold-out mark (`pg_stock_refresh_out_of_stock()`) and `pg_product_stock_changed()` (source `count`; #18845: before, a product counted from 0 up stayed marked sold out and off the marketplaces). The audit line's `counted` holds shelf, held and count per product.

## Why is the shelf figure lowered? (#11346)
- A location's count is the shelf less the units unsent orders took at completion (`includes/fn/stock_sales.php`). Writing the shelf figure made those units sellable again. Example: shelf 3, orders B and C hold 3 → count 0, not 3.
- Architect (2026-11-24): keep asking for the shelf; write `pg_pack_count_after()` = max(0, shelf − held). Shelf below held writes 0; the short stays recorded.
- Held = `pg_pack_held_units()` over `pg_pack_held_rows()`: the stock count's read and rule (`pg_stock_count_held_read()`, `pg_stock_count_held_units()`, `erp/erp-stock-count-held-units.md`), with no condition of its own: unpaid orders and orders without a shipping address hold theirs; a counter sale and an order older than `PG_PICK_WAITING_DAYS` with nothing recorded, and not wanted for a later day, do not.
- Its own are the location (`pg_pick_location_of()`) and the pack's own address. Orders without an address share the address 0, one row a location.
- An address that sent a part holds its rest; one that sent everything holds nothing. A rest never taken from the stock (back order, pre-order), a line sold untracked and a unit refunded before sending hold nothing. A packed box that has not left is held.
- Symptom before: a parcel or one shipped unit made the whole address hold nothing. 10 ordered, 6 sent, 4 on the shelf, shelf typed 4: the count became 4 and the shop sold what it owed; now 0. A unit refunded unsent was still held: shelf 10, count 0; now 1. (confirmed 1, 2026-12-26)
- Architect (2026-12-24): units that left the stock at the sale and still stand on the shelf never go on sale again because a shelf figure was typed. Symptom: 10 units of an unpaid bank transfer order, or of a paid order without a shipping address, on the shelf, 10 typed: the count became 10; now 0.
- The short pack's own address counts only units neither scanned (in the box), in another of its boxes, nor missing.

## What does it cost?
- One read for all switched-on products of the pack, then `pg_orders_units_to_send()` for the orders found. 40,000 orders, 600 addresses, 300 unpaid orders and 300 without an address holding the product: 57 ms; with 9,100 orders without an address and no shipped quantity typed 195 ms (sandbox, 2026-12-26). EXPLAIN: `order_items` is scanned for the product, the rest by key.

## What pins it?
- `tests/pack_short_test.php` (`pg_pack_held_rows()` for unpaid orders and those without an address, `pg_pack_held_units()`, `pg_pack_count_after()`), `tests/pack_held_part_sent_test.php`.

Related: docs/memory/commerce/pick-pack-short.md, docs/memory/commerce/order-stock-taken.md
