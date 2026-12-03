---
name: tiktok-shop-orders
description: TikTok Shop orders by the scheduled pull (Get Order List by update time, details 50 a call) into mp_import_order(), one package a TikTok package, UNPAID and ON_HOLD left waiting
module: tiktok_shop
---

## How do TikTok Shop orders come in?
- Only by the job's pull (`mp_tiktok_shop_pull_orders()`, `connectors/tiktok_shop.php`); the ORDER_STATUS_CHANGE webhook is not subscribed (plan rule).
- `POST /order/202309/orders/search` with `update_time_ge`/`update_time_lt`, `sort_field=update_time`, `sort_order=ASC`, 100 a page by `page_token`, 20 pages at most a pass. The orders of a page no longer UNPAID or ON_HOLD are read by `GET /order/202507/orders?ids=…`, 50 ids a call.
- Window (`pg_tiktok_shop_order_window()`, pure): cursor minus 5 min to now or a week past the cursor; a first pull reads the last week.
- The last page read: cursor to the window's end. A pass cut short (page cap, 429, another fault) moves the cursor to the latest `update_time` of the pages read through (a page whose details failed does not count), as Etsy's fix in #12820; never the same window again (#12742's fault). Nothing read through: a fault answers its error with the cursor kept, a throttle waits.
- A TikTok Shop account saved before TT5 has `pull_orders` 0: switch "Bring orders in from this marketplace" on in its settings.

## Which orders wait?
- UNPAID (not paid) and ON_HOLD (the buyer may still cancel; TikTok gives no address) make no package and are not read in detail. Paying or leaving the hold changes `update_time`, so a later window brings them.

## What is one package? (`pg_tiktok_shop_order_packages()`, pure, `includes/fn/tiktok_shop.php`)
- One TikTok package is one package: `remote_package_id` the package id, `remote_order_id` the order id. Items without a `package_id` go under the order id; such a package is refused at shipment ("had made no package").
- `remote_status` (`pg_tiktok_shop_package_status()`): the order's status; in a PARTIALLY_SHIPPING order the package's own (TO_FULFILL AWAITING_SHIPMENT, PROCESSING AWAITING_COLLECTION, FULFILLING IN_TRANSIT, COMPLETED DELIVERED); CANCELLED when all its items are. Stage (`pg_tiktok_shop_order_stage()`): AWAITING_COLLECTION, IN_TRANSIT shipped; DELIVERED, COMPLETED delivered; CANCELLED cancelled; the rest open.
- TikTok gives one line item a unit: items of one SKU, price and seller discount become one line with their count. A cancelled item is left out while the package keeps others.
- Line: `code` and `sku` = `seller_sku`, price = `original_price` (VAT inside where the market shows it), discount = `seller_discount`, tax 0. The platform's discount and the US sales tax TikTok collects are TikTok's money, left out as eBay's.
- Money: decimal strings × 100, `round()` (`pg_tiktok_shop_minor()`), currency `payment.currency`. Shipping = `original_shipping_fee` less `shipping_fee_seller_discount` and `shipping_fee_cofunded_discount`, on the first package not cancelled, else the first (#13094: a cancelled one writes no order).
- Buyer: recipient name, address lines, post town or district levels, postcode, region, phone, `buyer_email` (a relay: `tiktok.com` is in `mp_order_email_is_personal()`'s list). No street: imported with the notice "TikTok Shop gave no buyer address…", as Amazon's.
- Shipping type TIKTOK: the item's `tracking_number` and provider name come in as `tracking` (source marketplace). A SELLER package's number is never read back.

## What is open?
- Buyers' data: TikTok's TSP Security and Data Protection Policy 18.1 keeps buyers' order data no longer than 30 days after delivery: the Privacy centre rule `tiktok_shop_orders` (`commerce/tiktok-shop-privacy-rule.md`).
- A package whose id changes after import (no `package_id` at first, a split, a combine) comes in twice: #13096 (architect's call).
- Shipment: `tiktok-shop-shipment.md`. Not tried live. Unverified: district levels by market, the buyer e-mail's relay domain. Fixtures `tests/fixtures/tiktok_shop/orders-*.json`, tests `tests/tiktok_shop_orders_test.php`. Built in TT5 (`marketplace-tiktok.md`).
