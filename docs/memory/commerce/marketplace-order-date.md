---
name: marketplace-order-date
description: How an imported marketplace order is dated: ordered_at (the order's creation time) for order_date, paid_at and the charged rate; placed_at stays the pull cursor's modification time (#13635)
---

## What date does an imported marketplace order get?
- `mp_order_date($package, $now)` (`includes/api/outbound/orders.php`, pure): the package's `ordered_at`, else `placed_at`, else `$now`. A creation time later than `placed_at` or than `$now` is not believed and gives way to the earlier one.
- `mp_order_write()` writes it as `orders.order_date` and `paid_at` and reads the charged rate of that day (`pg_order_charged_for()`, `order-charged-currency.md`).

## Which field is the creation time in each feed?
- Trendyol `orderDate` (ms), n11 `createDate` (ms), Amazon `createdTime`, eBay `creationDate`, Etsy `created_timestamp` (or `create_timestamp`), TikTok Shop `create_time`. Each connector hands it as `ordered_at`; 0 when the feed has none.
- Trendyol and n11 values are read on the same scale as their `lastModifiedDate`, with no GMT+3 shift.

## What is placed_at then?
- Still the feed's modification time (Trendyol/n11/eBay `lastModifiedDate`, Amazon `lastUpdatedTime`, Etsy `updated_timestamp`, TikTok `update_time`). It is the map row's `remote_timestamp`, and "Try again" on the Imported orders card moves the pull cursor back to it, so it must stay on the feed's own scale (`marketplace-order-import.md`).

## What did it fix?
- #13586: a package refused at import and retried after it shipped, or first imported after a missed webhook or outage, was dated the day it last changed. Fixed in #13635; orders written before keep their date.

Related: docs/memory/commerce/marketplace-order-import.md, docs/memory/commerce/order-charged-currency.md
