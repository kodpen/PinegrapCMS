---
name: tiktok-shop-shipment
description: TikTok Shop parcel reported with Ship Package (self_shipment): the package's delivery option, its shipping provider matched from the parcel's carrier, the refusals and their reasons
module: tiktok_shop
---

## How is a TikTok Shop shipment sent back?
- Provider row: `ships_itself`, `open_statuses` AWAITING_SHIPMENT. `mp_tiktok_shop_ship_package()`: `GET /fulfillment/202309/packages/{id}` (shipping type, delivery option), `GET /logistics/202309/delivery_options/{option}/shipping_providers`, then `POST /fulfillment/202309/packages/{id}/ship` with `self_shipment` {tracking_number, shipping_provider_id}. Success writes AWAITING_COLLECTION.
- Provider (`pg_tiktok_shop_provider_match()`): names of the parcel's carrier (as shown, its key, the carrier list's name and aliases), compared as lower-case letters and digits; an exact name first, else the one provider starting with it.
- A package Get Package Detail shows past TO_FULFILL (PROCESSING, FULFILLING, COMPLETED) is not sent again (`pg_tiktok_shop_package_shipped()`, #13094): with the parcel's number it answers shipped (a lost answer that got through); with another number it is refused naming TikTok's. Before, TikTok's refusal stood as the error of a package that had left.
- Refused with the reason in `last_error`: shipping type not SELLER (TikTok's carrier), no delivery option, no provider matches (the reason lists those offered), several match, TikTok's own refusal. 429 and faults wait.

## What is not verified?
- Built in TT5 (`marketplace-tiktok.md`) from Get Package Detail, Get Shipping Providers and Ship Package (202309, December 2026); orders: `tiktok-shop-orders.md`. Not tried live; unverified: the status after a self-shipment, whether TikTok takes a number the provider's format rejects (code 11028006).
- Fixtures `tests/fixtures/tiktok_shop/package-detail*.json`, `shipping-providers.json`, `ship-package.json`, `error-ship-package.json`; tests `tests/tiktok_shop_orders_test.php`.
