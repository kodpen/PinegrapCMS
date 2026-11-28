---
name: main-menu-products-out-of-stock
description: The main menu's Products count (MB4): the quiet count of products out of stock with a warning dot, the "Out of stock" entry, read once a page and kept a minute
module: product_list
---

## What does the Products row count?
- The products the list's "All Out of Stock Products" view shows: its own condition (`products.out_of_stock = '1'`, set only for products that track stock), one row a product as the list counts them, variants included, none in the Recycle Bin.
- A quiet count, never the red pill: the number in `--pg-fg-2` with a still dot in `--pg-warning-ink`, hover "{var:1} product(s) out of stock"; on the rail the dot alone on the tile's corner. Nothing at zero.
- Drawn only inside the Products row's gate (`USER_MANAGE_ECOMMERCE`), the people `view_products.php` lets in.

## How is the quiet count drawn?
- `pg_menu_live_count($count, $title, 'warning')` in `includes/fn/output.php`: the live count's markup with `pg-menu-live-warning`, which turns its dot to the warning tone and stops the pulse (`backend.src.css`). A row asks for it with `live`, `live_title` and `live_tone => 'warning'`; Automation flows keeps the green pulsing dot.

## Where is it read and how often?
- `pg_product_out_of_stock_menu_count()` in `includes/fn/product_list.php` (loaded with `require_once`): one `COUNT` from `pg_product_out_of_stock_menu_sql()`, once a page, kept in the session for 60 seconds as `menu_counts.out_of_stock`, as the Orders count is (`commerce/orders-list-quick-filters.md`). A stock change shows within a minute.

## What does the "Out of stock" entry open?
- Under All Products, always there (it replaces the old "All Out of Stock Products" entry lower in the panel): `view_products.php?filter=out_of_stock_products`, with the same quiet count while it is above zero.

Test: `tests/product_out_of_stock_menu_test.php`.

Related: docs/memory/ui/main-menu-forms-unread.md, docs/memory/commerce/orders-list-quick-filters.md
