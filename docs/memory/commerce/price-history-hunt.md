---
name: price-history-hunt
description: Price history and compare-at price bug hunt (2026-12-11): legacy Catalog Detail and Search Results now print the price before the discount; what read clean, what was left
---

## What was fixed?
- The legacy Catalog Detail page (`get_catalog_detail.php`) and Search Results page (`get_search_results.php`) showed an offer's reduced price with the sticker struck through and no price before the discount, which the Catalog page prints beside it (product-reference-price-storefront.md).
- Now the detail page reads the product it shows with `pg_price_reference_catalog_items(array($item), $discounted_product_prices)` and adds `pg_price_reference_html()` after its `<div class="price">`; a product group gets none, as on the Catalog page. A custom layout gets `$reference_label`, `$reference_price` (plain text) and `$reference_price_info` (the HTML line).
- The starter layout `includes/templates/catalog_detail.php` does not print them: the classic-layout converter (`includes/fn/layout_convert.php`) has no token for the whole line and would report it dropped (`test_lc_catalog_detail_template`).
- Search Results reads each of its two product lists once and prints the line under each product's price.
- Tests: `tests/price_reference_pages_test.php` (source pins).

## What was left?
- Order form pages and the cross-sell and related cards of the catalog widgets show an offer's price without the reference: issue #15099 asks whether they are places where a discount is advertised.
- The route description of `GET /products/{id}/price-history` (`includes/api/schema.php`) lists the sources without `supplier`, which supplier feed rows carry; the file was held by another open PR.

## What read clean?
- Every writer of `products.price` records its change: product screen create and save, list quick edit, Catalog Manager quick price and bulk edit, Edit Selected, CSV import, store-platform imports (`price_source` `import`), supplier feeds (`supplier`), API create, update and batch, Workspace, duplicates, bundle refresh. Deletes go through `pg_pb_delete_product()` and forget the history.
- Bounds: the bulk edits, quick prices, API batch, Workspace and variant rules refuse a price past the INT top before writing.
- The offer pass, retention trim, window query, window end and coverage rule; the storefront listing, product page, variant payload, wishlist and legacy Catalog page.
- The `(int)` cuts of the offer price on the product page are on whole numbers: `get_discounted_product_prices()` returns minor units rounded by `pg_percent_off()`, and ERP account prices are whole.
- Compare-at price: product screen switch and bound, list cell, CSV and store-platform imports, export, API reader and writer, copies.

## What could not be verified?
- No sandbox run: the two pages were not opened in a browser with an offer running.
