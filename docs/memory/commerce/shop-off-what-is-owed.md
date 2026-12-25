---
name: shop-off-what-is-owed
description: Commerce switched off: Subscriptions, Returns, a customer's old orders and return requests, refund reminders, parcel tracking and store credit stay open while they hold something (pg_shop_part_open())
module: shop_switch
---

## What stays open while Commerce is off?
- `pg_shop_part_open($part)` (`includes/fn/shop_switch.php`) answers for one part: true while the shop is on; while it is off, true when the part holds at least one record. Each part is asked once a request, one row with LIMIT 1, never a count (`includes/fn/shop_owed.php`, loaded only while the shop is off).
- `orders` (a placed order; carts do not count): the customer's order list, the order page, the printed order, a customer's return request and Withdraw, the return label, Record a return, Pick waves and Pack.
- `returns`: Returns, one return, the refund reminder job, the bell's return lines.
- `subscriptions`: the Subscriptions screen and the My Account section.
- `parcels`: the tracking job and the carrier webhook.
- `credit`: the store credit balance in My Account.
- A closed part answers as before: "E-commerce is not enabled on this site.", the webhook 403, no menu row, no query beyond the one.
- Rights are asked first, as with the shop on: the switch opens nothing to anybody.

## Why "holds something" and not "still open"?
- A return settled a minute ago stays readable, so the screen does not close under the person who settled it, and the refund can still be shown to the customer. A shop that never sold has no row anywhere and sees no change.

## What stays closed?
- Selling: carts, Reorder, Retrieve, Create Order's API route, cart quotes, points turned into store credit.
- The customer's own cancellation of an order (`cancel_order.php`); staff can cancel.
