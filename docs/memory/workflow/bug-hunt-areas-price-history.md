---
name: bug-hunt-areas-price-history
description: The bug hunt of price history (2026-12-01, PR #12710): product_price_history rows from every price writer and the reference price the shop shows; what it fixed, what was read clean
---

## Which area was hunted?
- `price-history` (`bug-hunt-areas-15.md`): `includes/fn/price_history.php` whole, its writers and the storefront's reference price (`widgets_catalog.php` listing and product page, `widgets_wishlist.php`, `get_catalog.php`), Settings › Ecommerce › Reference Price, GET /products/{id}/price-history.
- Left alone: `edit_products.php` and `duplicate_products.php` (held by #12693); the marketplace channel rows (`marketplace_pricing.php`, `marketplace_repricer.php`, AZ plan).

## What did the hunt's PR fix?
- The reference window ended where the earlier reduction began while the price shown was not in the history yet (an offer made deeper, a new offer straight after another, up to an hour before the offer pass writes it): the shop showed a "lowest price of the last 30 days" above the earlier offer's price. Now the window ends now then (`commerce/product-reference-price-storefront.md`).

## What was read clean?
- Writers: product screens, list quick edit, Catalog Manager quick and bulk edit, import (queue and shutdown flush), API update, batch prices and the supplier feed (`api_products_set_price()`), Workspace record change and bulk (record by record), bundle refresh, variant sets, duplicate; delete forgets the rows.
- Recorder against the newest non-offer row, offer pass against any row, idle and resume marker, lock, guest view; trim keeps the newest row before the cutoff and the newest writer row.
- Window query (newest second at or before the start), coverage by the `initial` row, rounding in minor units, page-since query, manual rule and compare-at bounds, visitor currency on tokens and the legacy line, API paging, `since` parsed to unix time, limit 1 to 250.

## What was not reached?
- Settings › Ecommerce › Reference price opened clean on a sandbox (1,440 and 390 px, light and dark). The storefront line was not opened: the sandbox has no product with an offer and history rows.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-15.md, docs/memory/commerce/product-price-history.md, docs/memory/commerce/product-reference-price-storefront.md
