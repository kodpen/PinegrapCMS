---
name: low-stock-one-answer
description: When a product is low in stock: its own ERP minimum or what the sets that hold it need, else the shop's threshold; the one function panel, stock.low event and ERP badge read; the box "Low in stock at"
module: ecommerce, commerce_settings_fold
---

## When is a product low in stock?
- On sale and tracked, with a minimum of its own (ERP › Minimum stock): at or under that minimum, whatever the threshold says; at 0 and on backorder too, as the ERP counts it. The minimum counts only while the ERP is on.
- A set (bundle) is never low by a minimum: what was typed on it is the need of its parts, and a part is held to the larger of its own minimum and that need, off sale too ([[product-set-shown-whole]]).
- Without a minimum: from the shop's threshold down to 1, not on backorder; at 0 it is out of stock, not low.
- Owner (2026-12-25): one answer for the whole panel; what a shopper sees goes by the threshold alone.

## Which function answers?
- `pg_product_stock_low($product, $threshold)` (`includes/fn/ecommerce.php`, pure); its SQL twin `pg_product_low_stock_where($threshold, $minimums, $sets)` changes with it. `erp_stock_level_low()` (the ERP's Low badge and the ERP API) calls it with threshold 0, so there a product without a minimum is still never low.
- A screen asks `pg_product_low_stock_site_where()`: the Products list's "Running low", the dashboard's stock count, "Next up" and the greeting. `''` means neither a threshold nor a minimum is in use, and the view is not offered.
- A site without a threshold but with minimums has the "Running low" view.
- `stock.low`: `pg_product_stock_low_line()` gives the line the write must cross (the minimum, else the threshold; 0 off sale with a minimum); `pg_product_stock_low_line_of($id)` reads it for the stock API and the Workspace. The payload's `threshold` is that line. Without a minimum the event ignores sale state and backorder.

## Where is the threshold set?
- `pg_product_stock_threshold()` is its one reader. `ECOMMERCE_LOW_STOCK_THRESHOLD` in `data/config.php` wins where it is defined (a 0 there turns it off); else the `config_text` row `ecommerce_low_stock_threshold`, written by the box "Low in stock at" in Site Settings › Ecommerce › Store, group "Products". Empty or 0 is none, 1,000,000 the most.
- Set in config.php, the box shows the value disabled, with a line saying where; a disabled box is not posted.

## What does it cost?
- With no minimum in use the query is the plain threshold one. With minimums, measured on 21,800 products and 8,200 minimums (MariaDB, 2026-12-25): the view's count 12 → 29 ms, its first 50 rows 35 → 51 ms; reading the minimum in the list's rows adds 0.1 ms.
- One lookup by `COALESCE((SELECT …), …)` instead of `EXISTS … OR NOT EXISTS` was no faster (32 ms) and slower with minimums alone (31 against 16 ms).

Tests: `tests/low_stock_one_answer_test.php`.

A flow's start on it that nothing can raise: `workspace/workspace-flows-start-off.md`.

Related: docs/memory/ui/product-list-stock-views.md, docs/memory/api/api-webhook-stock-events.md, docs/memory/erp/erp-api-stock-levels.md, docs/memory/commerce/cart-widget-low-stock.md
