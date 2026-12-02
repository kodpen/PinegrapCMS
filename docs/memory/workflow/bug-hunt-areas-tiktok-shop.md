---
name: bug-hunt-areas-tiktok-shop
description: Bug hunt of the TikTok Shop connector as landed in TT1 to TT4 (2026-12-02): what was read, the two faults fixed, the screens opened on a sandbox, what read clean, what was left open
---

## What was read?
- `includes/fn/tiktok_shop.php` and `connectors/tiktok_shop.php` (whole, as on `development` before TT5), `includes/connect/providers/tiktok_shop.php`, `purposes/tiktok_shop.php`, the TikTok Shop rows of `mp_providers()` and `pg_connections_registry()`.
- The token path of `includes/fn/connect.php` (`pg_connect_access_token()`, `pg_connect_refresh()`, `pg_connect_token_request()`, the code exchange), the account save of `marketplace_settings.php`, `mp_account_choices_merge()`, `mp_listing_items()`, `mp_sync_batch_failed()`.
- Tests `tests/tiktok_shop*_test.php`: all passed before the hunt. Orders and shipment were left to TT5 (#12852, open then).
- Checked against the Amazon, eBay and Etsy hunts: the rate is already turned round (`pg_tiktok_shop_market_rate()`); a token TikTok calls expired (105002 or HTTP 401) is renewed once with `force`; prices are rounded on minor units.

## What was fixed?
- The app's setup steps named only Shop Authorized Information and Logistics Basic; every category, picture, product, stock and price call needs Product Basic and answered 105005 (`commerce/tiktok-shop-connection.md`).
- Search Products was read one page only: a code whose live product sat on page 2 was refused as not listed, read as unknown, or got a second product. Now every page (`commerce/tiktok-shop-search-products.md`).

## Which screens were opened?
- On a sandbox with a TikTok Shop account (shop and warehouse choices seeded) and the fixture categories cached under `tiktok:GB`: Connections searched for TikTok, Connections › TikTok Shop, the TikTok Shop application drawer, Marketplaces with the account, its settings drawer (shop and warehouse selects), Marketplace Products › This shop's products and › Listings, the category dialog; 1,440 and 390 px, light and dark. No overflow, no script error, nothing broken or cluttered.
- Not opened: the attribute dialog of a paired category, a connection test (no TikTok app).

## What read clean?
- The authorize page and US host, the token answer, the signature (TikTok's worked example), retry codes, shop and warehouse choices, the category version and rows, attribute rows, title, code, weight, price and picture checks, the product body and sales attributes, the audit state, the inventory and price bodies, the status scope, the pace and the time budget.

## What is left open?
- Changing the account's shop and saving without testing again keeps the old shop's warehouse until the next test (the warehouse select still lists the old shop's); listings and stock then name a warehouse of another shop. Reported, not fixed: the save path is the shared one of `marketplace_settings.php`.
- A dead connection (no token) comes back with status 0, which `pg_tiktok_shop_retry()` counts as retryable; the queue fails the rows after its attempts with the reason, so no fault.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/tiktok-shop-connection.md
