---
name: product-list-stock-views
description: Products list stock views: Inventory Quantity on out of stock, the "Running low" view and its threshold, "Add stock" opening them with quick edit on (?quick=1)
module: product_list
---

## Which views are stock views?
- "All Out of Stock Products" (`pg_product_out_of_stock_where()`: marked out of stock and on sale) shows Inventory Quantity after Price like every view, and opens sorted by Out of Stock Date, latest first.
- "Running low" (`low_stock_products`, `pg_product_list_filters()`) is offered only while the shop has a low-stock threshold or a product has an ERP minimum (`commerce/low-stock-one-answer.md`). A name kept in the session without either falls back to All Products.
- It opens sorted by Inventory Quantity, fewest first, with the columns of All Products.

## How do they keep their own sort?
- The sort is kept per screen (`pg_list_state('view_products')`), for every view at once. Moving to a view whose default differs (`pg_product_list_sort_default()`) drops the kept sort first (`pg_product_list_view_switched()`, called by `view_products.php`), so the two stock views open on their own sort; views sharing a default keep the user's choice.
- Symptom fixed (#12422): once All Products had been seen, "Add stock" opened out of stock by Last Modified, not by Out of Stock Date.
- Out of stock sorts by SEO and Impact like every other view (#12422); before, their headings there did not sort.

## What colour is a stock cell?
- `pg_pb_stock_cell_tone()` (`product_builder.php`, pure): rose at 0 or under, amber at or under the product's own minimum, else the shop's threshold, green above it; without a line amber is under ten. A row "Running low" lists is always amber (#12422; before, 6 to 9 were amber over a line of 5 and 10 up to a line of 20 green).

## What runs low?
- One condition, `pg_product_low_stock_site_where()` (the rule: `commerce/low-stock-one-answer.md`). The view and the dashboard's "Running low" (`pg_dashboard_ops_low_stock_where()`, widget 9 and the "Next up" count) read it, so their counts agree.

## Is a product off sale in them?
- No, as the low-stock bell and Stock Planning's order leave it out: nobody is asked for stock of goods that are not sold. It is under Disabled products. Before, a shop closed for the winter read "6 products out of stock" on the menu, the dashboards and the greeting until spring.

## How does "Add stock" open them?
- The two "Add stock" rows of the dashboard's "Next up" card (`includes/dashboard/v2/cards/queue.php`) open `view_products.php?filter=out_of_stock_products&quick=1` and `?filter=low_stock_products&quick=1`.
- `quick=1` turns quick edit on for that visit only: `pg_product_list_source()` takes `quick`, the source's `edit_on` makes `pg_list_table_html()` print `data-pg-edit-on="1"` (only where the list has quick edit), and `quickInit()` (`assets/js/pg_list_table_edit.js`) calls `setQuick(true)` once. Nothing is remembered; any list source can take `edit_on`.
- A product that does not track stock still has no stock field there.

## Why does a link naming a view never open Variant Sets?
- `view_products.php` keeps its list (products or variant sets) in the session. `pg_product_list_screen_mode()` (pure): `?mode=` decides; else an address with `filter` opens the products, a view being theirs alone; else the kept mode.
- Symptom fixed (bug hunt daily-work): after Variant Sets had been opened, "Add stock", the menu's "All Products" and "Out of stock" drew Variant Sets.

Related: docs/memory/ui/product-list-paging.md, docs/memory/ui/list-table-quick-edit.md, docs/memory/commerce/cart-widget-low-stock.md
