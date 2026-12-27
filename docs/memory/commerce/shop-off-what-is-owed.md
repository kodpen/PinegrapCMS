---
name: shop-off-what-is-owed
description: Commerce switched off: Subscriptions, Returns, a customer's old orders and return requests, refund reminders, parcel tracking and store credit stay open while they hold something (pg_shop_part_open())
module: shop_switch
---

## What stays open while Commerce is off?
- `pg_shop_part_open($part)` (`includes/fn/shop_switch.php`) answers for one part: true while the shop is on; while it is off, true when the part holds at least one record. Each part is asked once a request, one row with LIMIT 1, never a count (`includes/fn/shop_owed.php`, loaded only while the shop is off).
- `orders` (a placed order; carts do not count): the customer's order list, the order page, the printed order, a customer's return request and Withdraw, the return label, Record a return, Pick waves and Pack.
- `returns` (a return or a buyer's online withdrawal): Returns, one return, one statement, the refund reminder job, the bell's return lines.
- `subscriptions`: the Subscriptions screen and the My Account section.
- `parcels`: the tracking job and the carrier webhook.
- `credit`: the store credit balance in My Account.
- `counter` holds nothing: the counter sale (Create Order, Add Order on All Orders, Add Local Order on the ERP dashboard) is open while Commerce or the ERP is on, as the till belongs to both (architect, 2026-12-25). `POST /orders` follows Commerce alone.
- A closed part answers as before: "E-commerce is not enabled on this site.", the webhook 403, no menu row, no query beyond the one.
- The main menu's Orders row shows the open parts alone (`pg_shop_owed_menu_row()`): All Orders with the count to ship, Returns, Pick waves, Pack, Subscriptions. The panel's search box finds orders, no product or offer.
- The API: `orders:read` and `orders:write` stay in force with `orders`, `customers:addresses` with `subscriptions` (`api_scope_shop_open()`). Under `orders:write` only the writes named in `pg_shop_owed_writes()` run; `POST /orders` and the cart quotes answer 503 and are no MCP tool (`api_route_shop_shut()`). A new write route is sorted there; `tests/shop_owed_test.php` counts them.
- Rights are asked first, as with the shop on: the switch opens nothing to anybody.

## What does a customer with store credit read?
- The balance and the cards, and in place of the points form: "The shop is closed, so your store credit cannot be spent. Write to (the shop's order e-mail) about it." (`pg_shop_owed_credit_text()`).

## Why "holds something" and not "still open"?
- A return settled a minute ago stays readable, so the screen does not close under the person who settled it, and the refund can still be shown to the customer. A shop that never sold has no row anywhere and sees no change.

## What stays closed?
- Selling: carts, Reorder, Retrieve, `POST /orders`, cart quotes, points turned into store credit (`convert_reward_points.php`), referrals.
- The customer's own cancellation of an order (`cancel_order.php`); staff can cancel.
- Automatic shipping labels, the delivery tower (Delivery problems) and the Workspace's order cards and store changes.

Owner (2026-12-25, poll 522): two states of the switch, no third; what is owed stays reachable. #20623, PR #20689; renewals, marketplaces and the line beside the switch: #20700.

Tests: `tests/shop_owed_test.php`, `tests/shop_off_classic_pages_test.php`.

Related: docs/memory/commerce/shop-off-classic-pages.md, docs/memory/commerce/shop-closes-down-hunt.md, docs/memory/commerce/carrier-webhook.md
