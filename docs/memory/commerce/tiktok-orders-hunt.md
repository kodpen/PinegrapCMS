---
name: tiktok-orders-hunt
description: Bug hunt of TikTok Shop orders and shipment (December 2026, #15027): what was fixed, what read clean, what was left
module: tiktok_shop
---

## What did the hunt fix?
- The setup steps of Connections › TikTok Shop named no Order Information and no Fulfillment Basic scope, so a seller following them saw 105005 on every order pull and shipment report. They are named now (`tiktok-shop-connection.md`).
- A package of a PARTIALLY_SHIPPING order whose first item was cancelled took that item's package_status: CANCELLED, and its local order was cancelled while TikTok still waited for it. `pg_tiktok_shop_package_status()` reads the status from an item not cancelled. Test `test_tiktok_shop_package_status_skips_a_cancelled_item`.

## What read clean?
- The pull: window and cursor, cut-short passes, 50 ids a detail call, waiting orders, vanished packages and the combine guard.
- Money: decimal strings in hundredths with `round()`, the seller's discount per unit, shipping on the first package not cancelled, zero-decimal currencies (stored as hundredths like every amount).
- Shipment: the already-shipped check, the provider match (exact then prefix), the refusals, the body of Ship Package.
- The Privacy centre rule's SQL (`pg_privacy_rule_amazon_sql()` with the provider) and the Connections card's registry row.

## What was left?
- #15034: an item cancelled after import stays on the local order; the shared importer never compares lines of a known package (a decision for every marketplace).
- Unverified, as before: district levels by market (Indonesia's L2 may be the city), whether a cancelled item keeps its package's package_status.
