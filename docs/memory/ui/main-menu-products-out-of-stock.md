---
name: main-menu-products-out-of-stock
description: The main menu's Products count (MB4): the quiet count of products out of stock with a warning dot, the "Out of stock" entry, kept a minute for the whole site
module: product_list
---

## What does the Products row count?
- The products the list's "All Out of Stock Products" view shows: its own condition (`pg_product_out_of_stock_where()`: out of stock and on sale), one row a product as the list counts them, variants included, none in the Recycle Bin.
- A quiet count, never the red pill: the number in `--pg-fg-2` with a still dot in `--pg-warning-ink`, hover "{var:1} product(s) out of stock"; on the rail the dot alone on the tile's corner. Nothing at zero.
- Drawn only inside the Products row's gate (`USER_MANAGE_ECOMMERCE`), the people `view_products.php` lets in.

## How is the quiet count drawn?
- `pg_menu_live_count($count, $title, 'warning')` in `includes/fn/output.php`: the live count's markup with `pg-menu-live-warning`, which turns its dot to the warning tone and stops the pulse (`backend.src.css`). A row asks for it with `live`, `live_title` and `live_tone => 'warning'`; Automation flows keeps the green pulsing dot.

## Where is it read and how often?
- `pg_product_out_of_stock_menu_count()` in `includes/fn/product_list.php` (loaded with `require_once`): one `COUNT` from `pg_product_out_of_stock_menu_sql()`, worked out once a minute for the whole site, as the Orders count is (`main-menu-counts-kept.md`): the query is the same for everybody the Products screen lets in. A stock change shows within a minute.

## Why does the count not call `pg_product_list_filters()`?
- The menu draws it on every panel page, where only `functions.php` and `product_list.php` are loaded. `pg_product_list_filters()` builds the SEO views with `pg_seo_schema_ready()` from `pinegrap/seo.php` (about 129 KB plus column probes), so the count reads `pg_product_out_of_stock_where()`, the one condition the view and the menu share, and never loads `seo.php`. `pg_product_list_filters()` loads `seo.php` itself for its own callers.
- Symptom it fixed (#12342, after #12325): the first uncached count on any page other than Products, Edit Page or Edit Product Group stopped with "Call to undefined function pg_seo_schema_ready()".
- Rule: a menu count calls only functions of files `functions.php` loads, or loads the file first. The other counts the main menu reads (Orders to ship, unread forms, bookings, messages, ERP overdue) were checked and keep it.
- The test runs the count in a PHP process of its own: `tools/test.php` shares one process, and an earlier test file has already loaded `seo.php`.

## What does the "Out of stock" entry open?
- Under All Products, always there (it replaces the old "All Out of Stock Products" entry lower in the panel): `view_products.php?filter=out_of_stock_products`, with the same quiet count while it is above zero.

Test: `tests/product_out_of_stock_menu_test.php`.

Related: docs/memory/ui/main-menu-forms-unread.md, docs/memory/commerce/orders-list-quick-filters.md
