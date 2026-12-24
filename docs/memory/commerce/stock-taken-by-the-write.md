---
name: stock-taken-by-the-write
description: Two orders for the last piece in the same moment (#19232): what a sale took is answered by the statement that lowers the stock, one function for every seller, the second order records 0
module: stock_sales
---

## How does a sale know what it took from the stock? (#19232, PR #20063)
- From the write itself: `pg_stock_order_take($product_id, $units, $location_id, $reason, $ref)` (`includes/fn/stock_sales.php`) answers `taken`, `before` (the stock it found) and `location`.
- Without stock locations it runs one UPDATE (`pg_stock_order_take_sql()`): `LAST_INSERT_ID(inventory_quantity) - LEAST(inventory_quantity, units)` on a tracked product with stock. `mysqli_insert_id()` then gives the stock it found, kept per connection. No row changed = nothing taken.
- With locations `pg_stock_sale_take()` takes from the location's row under its lock.
- Before, each seller read the stock, lowered it in a second statement and recorded what it took from the figure read first. Two orders for the last piece both recorded 1 (87 of 100 tries, site and marketplace), and two cancels gave back 2.

## Which sellers use it?
- All: `pg_order_complete_line_stock()` (checkout, payment service's message, subscription renewal, counter sale, `POST /orders`), `pg_bundle_take_stock()`, `mp_order_take_stock()`, `pg_order_stock_take_again()` (restore). A new seller calls it too and never lowers `products.inventory_quantity` itself.
- Not through it: a waiting line that is served (`arrived-goods-waiting-orders.md`) takes by the guarded stock writer; an ERP document writes against the quantity it read (`erp_stock_apply_pending()`).

## What happens to the second order?
- It stands as before and records 0 (or the part that was left). The "Sold beyond stock" bell (`order-oversold-warning.md`) now rings for it; before it stayed silent, as both lines read as covered. A line with a delivery waits for goods that come in.

## Why one statement and not a transaction?
- `products` may still be MyISAM (`data/table-engines-and-row-size.md`), where a transaction locks nothing. The statement holds on both engines, on MySQL and MariaDB.
- Without locations each take commits by itself, so a bundle and its part in two orders never deadlock. Two different bundles of the same last two products can each get one of them: both orders are then short and both ring the bell.

Tests: `tests/stock_taken_test.php`. Two processes started together are measured on a sandbox, not in a unit test.

Related: docs/memory/commerce/order-stock-taken.md, docs/memory/commerce/order-completion-stock-and-spots.md
