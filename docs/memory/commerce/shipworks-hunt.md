---
name: shipworks-hunt
description: Bug hunt of shipworks.php (2026-12-18): values printed as XML text, orders sent oldest change first; what read clean and what was left
---

## What did the hunt fix?
- Every value `shipworks.php` prints goes through `pg_product_feed_xml_text()` (`includes/fn/product_feeds.php`), not `h()`. `h()` kept control bytes XML 1.0 forbids: one address or form answer with a vertical tab made the whole `getorders` reply unreadable, after the orders in it were already marked exported. It also printed a value with broken UTF-8 as nothing; now the bad byte is replaced.
- `getorders` sorts by `orders.last_modified_timestamp, orders.id` (it was by order number): ShipWorks downloads by modified time (`DownloadStrategy ByModifiedTime`) and carries on from the stamps it was sent.
- Tests: `tests/shipworks_order_feed_test.php`.

## What read clean?
- Sign-in: throttle guard before the lookup, `pg_password_verify()`, disabled accounts refused, two-step accounts refused, role 3 needs `user_manage_ecommerce` (the `validate_ecommerce_access()` rule).
- Request values are single strings (`pg_request_single_values()`); `updateshipment`'s order number and recipient number are checked before SQL; the recipient's offset matches the feed's `-n` postfix (ship_tos by id).
- Tracking numbers go through `pg_shipment_record()`, one row per number, `order.shipped` once per new number (`shipworks-order-feed.md`, `shipment-write-path.md`).
- `getcount` and `getorders` take the same orders (`pg_order_to_ship_sql()`); saved-for-later lines cannot reach the feed (dropped at order placement).

## What was left?
- `updateshipment` takes any order but a cart, a cancelled one too: it marks the lines shipped and records the number. Refusing it would lose a parcel the warehouse did send; a behaviour question, not changed.
- Items go out with `UnitPrice 0` and empty `Totals`, as LiveSite sent them, so ShipWorks has no customs value. Sending prices is a behaviour change, not made.
- `maxcount` is not read: the whole changed set comes in one reply.
- The export mark touches the order (`pg_order_touch_sql()`), so a sent `complete` order comes back once more as `exported` on the next download.
