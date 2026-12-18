---
name: catalog-page-hunt
description: Legacy Catalog page hunt (get_catalog.php, catalog_detail.php): donation price in the list, mobile and unknown-group warnings, oversold product added
module: content
---

## What was fixed? (2026-12-18 hunt)
- System layout, browsing a product group: a donation product showed a price ("0,00 ₺" for an open-amount donation) and could get a reference price line. The product rows were built without `selection_type`, so the `!= 'donation'` check always passed. Both layouts now build the row with `pg_catalog_browse_product_item($row, $full_description)` (`includes/fn/content.php`); the custom layout's keys stay the same.
- System layout on a mobile device with featured or new items: the table cell read `$output_desktop_cell_width`, which the mobile branch never set (a typo set `$output_new_cell_width`): an "Undefined variable" warning on every such page. It is now `''` there.
- System layout, `/<catalog page>/<unknown group address>`: `$row['id']` was read from a null row (warning) before the page answered 404. Now `''` when no row, as the custom layout already did.
- `catalog_detail.php` (Add to Cart on a product page): a tracked product with stock below zero and no back orders was not "not currently available", so the visitor got "Not enough stock. Available: -3". The check is now `<= 0`, as `pg_cart_add_stock_refusal()` has it.

## What read clean?
- Prices: product prices and offer prices through `prepare_price_for_output()` in minor units; group ranges from `get_price_range()` (donations left out in SQL); the custom layout divides by 100 only after `get_price_info()`.
- Search term and Clear (`pg_catalog_search_term()`), array parameters (`?x[]=`, `previous_url_id[]`), hidden fields and the search message escaped; `get_catalog_search_results()` carries `selection_type`.
- `browse_catalog_menu.php` (single values, missing page 404); `catalog_detail.php` redirects through `go()` / `pg_safe_redirect_path()`, open-amount donation guard, quantity check.
- Sorting: `array_multisort()` by sort order then lower-cased name.

## What was left?
- Featured and new items picking lives in `includes/fn/widgets_catalog.php`, held by another hunt at the time; not read here.
- The stock cap in `catalog_detail.php` compares the posted quantity alone, not with what the cart already holds; the cart's own check (`check_inventory()`) catches the rest at checkout.

## How was it checked?
- `tests/catalog_page_hunt_test.php` (the helper; source checks for the other three). No database or browser run.
