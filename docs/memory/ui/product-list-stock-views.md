---
name: product-list-stock-views
description: Products list stock views: Inventory Quantity on out of stock, the "Running low" view and its threshold, "Add stock" opening them with quick edit on (?quick=1)
module: product_list
---

## Which views are stock views?
- "All Out of Stock Products" (`products.out_of_stock = '1'`) shows Inventory Quantity after Price like every view, and opens sorted by Out of Stock Date, latest first.
- "Running low" (`low_stock_products`, `pg_product_list_filters()`) is offered only while `pg_product_stock_threshold()` gives a line (`ECOMMERCE_LOW_STOCK_THRESHOLD`, set by hand in `data/config.php`). A name kept in the session without a threshold falls back to All Products.
- It opens sorted by Inventory Quantity, fewest first, with the columns of All Products.

## What runs low?
- One condition, `pg_product_low_stock_where($threshold)` (`includes/fn/ecommerce.php`, pure): tracked stock, not on backorder, 1 up to the line; 0 is out of stock, not low. The view and the dashboard's "Running low" (`pg_dashboard_ops_low_stock_where()`, widget 9 and the "Next up" count) read it, so their counts agree.

## How does "Add stock" open them?
- The two "Add stock" rows of the dashboard's "Next up" card (`includes/dashboard/v2/cards/queue.php`) open `view_products.php?filter=out_of_stock_products&quick=1` and `?filter=low_stock_products&quick=1`.
- `quick=1` turns quick edit on for that visit only: `pg_product_list_source()` takes `quick`, the source's `edit_on` makes `pg_list_table_html()` print `data-pg-edit-on="1"` (only where the list has quick edit), and `quickInit()` (`assets/js/pg_list_table_edit.js`) calls `setQuick(true)` once. Nothing is remembered; any list source can take `edit_on`.
- A product that does not track stock still has no stock field there.

Related: docs/memory/ui/product-list-paging.md, docs/memory/ui/list-table-quick-edit.md, docs/memory/commerce/cart-widget-low-stock.md
