---
name: widget-catalog-load
description: How the catalog and Favourites widgets' files are loaded since functions.php no longer names them: who calls pg_widget_load(), where the functions others ask went, what it saved
module: widgets_catalog, widgets_wishlist
---

## Who loads the catalog widgets' files?
- `pg_widget_load()` (`includes/fn/widget_load.php`), two families of one file each: `catalog` (the catalog list, the product detail, their feeds and structured data) and `wishlist` (Favourites). The caller names the family before the first line that names one of its functions, inside the function that needs it.
- `catalog` outside a drawn widget: `catalog_detail.php`, `get_page.php` (the RSS feeds), `get_page_content.php`, `includes/designer_screen.php`, `includes/panel/commerce.php`, `fn/bundle_part_forms.php`, `catalog_reach.php`, `classic_catalog_pages.php`, `seo.php` (a product's category and the item an address opens), `widgets.php` (`pg_sw_page_list_feeds()`), `widgets_placement.php`.
- The cart widget (with lines), an express order (with a product form) and Favourites (with rows) load `catalog` too: the fields of a product's form and the price block are drawn there. Such a page saves nothing.
- `wishlist` is asked by the drawing branch alone (`fn/designer.php`); the pages that link to Favourites need only the helpers.

## Where did the functions many files ask go?
- `widget_helpers.php`, 15. The page and its widget: `_pg_inject_messages_node()`, `_pg_inject_html_after_messages()`, `_pg_find_system_widget_on_page()`, `_pg_find_drawn_system_widget_in_list()`, `_pg_find_system_widget_in_list()`, `pg_sw_catalog_left()`.
- And of the product: `_pg_catalog_detail_widget_writes_jsonld()`, `pg_catalog_product_open_amount()`, `_pg_format_price_with_discount()`, `pg_civ_stock_note()`, `_pg_cart_item_form_options_html()`, `_pg_product_rss_title()`, `_pg_product_rss_description()`, `pg_wishlist_widget_page_url()`, `pg_wishlist_widget_shop_url()`.

## What did it save?
Measured 2026-12-27 (#22149), MB without OPcache. The bare loads at CI's path, before → after:

| Load | 7.1 | 8.6 |
|---|---|---|
| visitor's page | 76.3 → 75.0 | 71.7 → 70.5 |
| panel screen | 81.4 → 80.1 | 78.8 → 77.6 |
| general job, nothing due | 82.3 → 81.0 | 79.6 → 78.4 |
| Site API call | 135.0 → 133.6 | 127.9 → 126.7 |

A visitor's whole request on a sandbox, memory in use at its end:

| Page | 7.1 | 8.6 |
|---|---|---|
| no catalog widget | 81.1 → 79.7 | 78.3 → 77.1 |
| empty cart | 83.2 → 81.9 | 80.3 → 79.1 |
| Favourites, no rows | 80.7 → 79.4 | 77.9 → 76.7 |
| catalog list | 81.6 → 81.5 | 78.8 → 78.8 |
| product detail | 84.1 → 84.1 | 81.1 → 81.0 |

## How is it proved?
- `tests/widget_load_test.php` draws both families in a request that loads what `functions.php` does; `tests/functions_manifest_load_test.php` names a caller without a load.
- Two sandboxes compared: `sitemap.xml` lists its products in another order after each build (no ORDER BY) and is kept in `data/cache/sitemap.txt`. Compare the sorted addresses.
- The installer rewrites `data/config.php` and drops `WS_AI_ENDPOINT` and `PG_VENDOR_API_URL`: write the stand-in addresses after the installation, and read them back.

Related: docs/memory/core/widget-files-load.md, docs/memory/core/widget-families-left.md
