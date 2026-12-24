---
name: order-stock-taken
description: order_items.stock_taken and stock_returned (steps 11.0.268, 11.0.299): what a sale took, who writes it, the put-back that gives only that and records it, the take again on restore
module: stock_sales
---

## What was wrong? (#10684)
- A marketplace cancel put back a line's whole quantity, and a bundle line's whole quantity of every component. A sale made with no stock or too little (back orders, a marketplace selling more than the shop holds) took less, so the cancel left stock the shop never had and pushed it to every marketplace. Example: C at 0, bundle = 2 × C, sold and cancelled → C at 2.

## What is stored? (owner, poll 171; `workflow/decisions-made-schema-33.md`)
- `order_items.stock_taken`, `order_item_components.stock_taken`: INT UNSIGNED NULL, step `upgrade_2026_11_0_stock_taken()`, label 11.0.268. NULL = not recorded, a line from before the step; 0 = took nothing (no stock, or the product tracked none, #13097).

## Who writes it?
- `pg_stock_taken_record()` (`includes/fn/stock_sales.php`), each taker with what it took:
  - Each records 0 for an untracked product as it leaves.
  - `pg_order_complete_line_stock()` (checkout, counter sale): 0 at no stock; without locations min(stock before, quantity), the unsigned column stopping at 0; with locations `pg_stock_sale_take()`'s `taken`.
  - `pg_bundle_take_stock()` (checkout, counter sale, marketplace): per component row, the same rule on per-bundle × quantity.
  - `mp_order_take_stock()` plain line: min(stock before, quantity), or with locations `pg_stock_total_write()`'s delta.
  - Goods that come in: `arrived-goods-waiting-orders.md`.

## Who reads it?
- `pg_order_stock_put_back($order_id, $source)` (`includes/fn/stock_sales.php`), called by `process_order_cancellation()` (source `marketplace` for a marketplace's own cancel, else `cancel`): active lines only (`pg_order_item_active_sql()`), untracked products skipped; each line and bundle component (`pg_bundle_return_stock()`) puts back `pg_stock_taken_put_back()` = the smaller of taken and asked (all asked when NULL); 0 → nothing written and nothing announced.
- Plain lines and components go back to the order's location (`pg_stock_order_item_location()`), stock reason `cancel`, the product announced by `pg_product_stock_changed()`.
- Before CK1 a marketplace cancel read saved-for-later lines too (whole quantity back), sent plain lines to the default location, and left a NULL figure NULL, so a second cancel gave the quantity again.

## What does a cancel record? (step 11.0.299, owner poll 23)
- `order_items.stock_returned`, `order_item_components.stock_returned`: INT UNSIGNED NULL, step `upgrade_2026_11_0_stock_returned()`. Each put-back write (`pg_stock_put_back_record()`) lowers `stock_taken` (NULL becomes 0, so a tracked line with no figure gives its quantity once) and adds the units to `stock_returned`. Before the step only `stock_taken` is lowered.
- `pg_order_stock_take_again($order_id, $source)`: for rows with `stock_returned` above 0, takes `pg_stock_take_again_amount()` = min(returned, stock now) at the order's location, raises `stock_taken` by it, sets `stock_returned` NULL; answers `taken` and `short`. It reads the stored component rows, never `pg_bundle_take_stock()` (that inserts new rows).
- Who calls them, the default and the screens (the cancel box's switch counts with `pg_order_stock_put_back_units()`, the cancelled order's row sums `stock_returned`): `order-cancel-stock.md`.
- Not changed: a customer return's restock. The oversold warning reads these columns (`order-oversold-warning.md`).

## Why does an untracked sale record 0? (#13097, architect 2026-12-06)
- It kept NULL ("give all asked"): once tracking was switched on, a cancel put back units that never left and Restore took them again. Rows stored before the fix keep NULL.
- `pg_stock_taken_short($taken, $asked, $tracked)` is false for an untracked product, so the oversold warning and "Taken from stock" do not call its 0 short.

Tests: `tests/stock_taken_test.php`, `tests/stock_oversold_test.php`.
