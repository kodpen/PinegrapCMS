---
name: bug-hunt-areas-product-insights
description: Second bug hunt of Edit Product's Performance card (2026-12-04, #13139): three faults fixed, issue #13145 opened, a Returns question for the architect, what was read clean
module: product_insights
---

## What was the area?
- Edit Product's Performance card and head after PI1–PI3 (#11094, #11138, #11164): `includes/fn/product_insights.php`, `assets/js/product_insights.js`, the `product_insights` action (`includes/panel/commerce.php`), the head and card in `product_builder.php`. First hunt: `bug-hunt-product-insights.md` (#11815); the Turkish counts: `bug-hunt-areas-wishlist-2.md`.

## What did it fix? (#13139 lists each with file and line)
- The chart's axis and the Last sale note wrote May as the long "Mayıs" (`lang('May')`) and the day first whatever the site's date order. Both now use `pg_product_insights_date()` (`pg_date_pattern()`, `pg_short_month_names()`).
- A sale older than a month showed its date as the Last sale value and again as its note. The note is left out when it repeats the value.
- A failed read drew a bare paragraph against the card's left edge. It is now the figure grid's empty state.

## What was opened?
- #13145: "Orders of this product" and "View carts" use All Orders' Product Name search (`LIKE '%SKU%'` on the line's SKU and the product name), so `GC10` also lists `GC100`'s orders. Needs an exact product filter on All Orders, outside the card's files.
- A question for the architect in #13139: a return refunded in full raises `orders.refunded_amount`, so a whole order returned and paid back leaves both Units sold and Returns (#11815's rule). Returns only counts returns of other cases, and falls when a return is paid back.

## What was read clean?
- Sales, revenue (integer minor units, `CAST … SIGNED`), orders, other currencies, cancelled and fully refunded orders: as `bug-hunt-product-insights.md` says. Checked on the sandbox against the order lines.
- A product never sold: "No sales in this period", Last sale "—" with "Never sold". Variants are products of their own.
- Views: keyed `item_type = 'product'` by the catalog widget (`pg_track_content()`), the same zone as the periods.
- Favourites: `cookie_token` is `''` for a signed-in owner, never NULL, so `COUNT(DISTINCT user_id, cookie_token)` counts every owner. Waiting: event rows have `product_id` 0.
- Who sees it: the action takes Edit Product's own gate (`validate_ecommerce_access()`: role below 3 or Manage commerce), the same as All Orders; Margin only where the Profit card shows.
- The card at 1440 and 390 px, light and dark: loaded, no sales, failed. A down change line takes its rose from `.pg-figure-note.is-bad`.

Related: docs/memory/workflow/bug-hunt-product-insights.md, docs/memory/commerce/product-insights.md, docs/memory/commerce/product-insights-card.md
