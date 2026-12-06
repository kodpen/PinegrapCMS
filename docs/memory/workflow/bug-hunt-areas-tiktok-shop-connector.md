---
name: bug-hunt-areas-tiktok-shop-connector
description: Second bug hunt of the TikTok Shop connector, TT1 to TT5b (2026-12-03, PR #13094): orders, shipment and the privacy rule read; two faults fixed, issue #13096 opened, what read clean
---

## What was read?
- `includes/api/outbound/connectors/tiktok_shop.php` (whole), the orders and shipment part of `includes/fn/tiktok_shop.php`, `mp_import_order()` and `mp_order_cancellations_first()` (`orders.php`), `mp_sync_ship_pending()` and `mp_sync_batch_failed()` (`sync.php`), `mp_listing_items()`'s category check, the TikTok Shop rule in `includes/fn/privacy_retention.php`.
- The first hunt (`bug-hunt-areas-tiktok-shop.md`) read TT1 to TT4; this one began at TT5 and TT5b. Tests `tests/tiktok_shop*_test.php`, `privacy_retention_test.php`: all passed before the hunt.

## What was fixed in #13094?
- Ship Package sent again for a package TikTok shows shipped (a lost answer that got through, or shipped in Seller Center): TikTok's refusal stood as the error on a package that had left. Now it reads as shipped with the same number, refused naming TikTok's with another (`commerce/tiktok-shop-shipment.md`).
- An order whose first package is all cancelled lost its shipping: it went on that package, for which no order is written. Now on the first package not cancelled (`commerce/tiktok-shop-orders.md`).

## Which issue was opened?
- #13096: a package whose id changes after import (no `package_id` at first, a split or a combine in Seller Center) is imported a second time and the stock taken twice; the fix changes keys or cancels local orders, so it waits on the architect.

## What read clean?
- The order window and cursor (page cap, a failed detail page, a throttle), UNPAID and ON_HOLD, lines and their minor units (hundredths as Amazon's), the address, TikTok's tracking, the stage words, the provider match, the price and stock bodies and their rounding, the listing refusals, the category check (a deleted mapping is refused by `mp_listing_items()`), the privacy rule's scope, day and holds.

## What is left?
- No connection at all (the connected account removed): stock, price and listing rows fail at once with "Connect a TikTok Shop account on Connections first.", while orders and shipment wait; a token that cannot be renewed waits everywhere. Etsy's connector does the same; not changed, no test seam reaches it.
- A PARTIALLY_SHIPPING order's package with no package status keeps the order's word and is never offered to the shipment report.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-tiktok-shop.md, docs/memory/commerce/marketplace-tiktok.md
