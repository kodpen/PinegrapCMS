---
name: bug-hunt-areas-order-account-lists
description: Bug hunt of the order view and My Account lists (widgets_lists_order.php and the rows they publish), 2026-12-02, #12872: three faults fixed, what read clean, what was left
module: widgets_lists_order
---

## What was the area?
- Given by a coordinator on 2026-12-02: `includes/fn/widgets_lists_order.php` and the call sites that build its rows: the order view in `includes/fn/widgets.php` (which the order receipt e-mail renders too) and `_pg_my_account_extras()` in `includes/fn/widgets_account.php`. The lists: [[widget-lists-order]], [[account-order-open-blocks]], [[account-subscription-credit-open-blocks]], [[widget-default-parts-returns]], [[widget-default-parts-order-forms]].

## What did it fix? (#12872, tests/widget_lists_order_test.php)
- A recipient row's `__shipping_full_address` ended in the country code ("…, 35000 Izmir, TR") where the order view's own address names it. The order view gives the row `country_label` (`pg_geo_country_label_site()`); `__shipping_country` keeps the code.
- An item's `__item_ship_to` (item loop and items list) wrote "Izmir IZMIR 35000, TR": city, a state named like its city again, zip last, no district, the code. Now `pg_sw_list_order_item_ship_to()` with the recipient's city line and the country's name.
- A cancelled order's steps still listed "Estimated shipping" and "Estimated delivery" with dates. `pg_sw_order_steps_settled()` leaves estimates out once a cancelled step is there; a recorded shipment stays.

## What read clean?
- Item, parcel and recipient rows per recipient: key 0 the whole order, a recipient's id its own; a digital item under 0 only; parcels from `shipping_tracking_numbers` by `ship_to_id`.
- Item form blocks (per quantity up to 100, keys `id * 1000 + n` cannot meet), rich text filtered, other answers escaped; gift card rows carry no card code, only the buyer's own recipient details; returns only for the signed-in owner and never in the e-mail.
- Account lists: orders, bookings, subscriptions, store credit and tickets all read the signed-in (or previewed) member's id; a foreign-currency order total in its own currency from minor units; the order history section escapes every value.
- Steps: Shipped and Delivered need a record (`pg_shipment_timeline_steps()`), so Delivered never stands without Shipped; a cancellation after payment keeps both steps.

## What was left?
- The items list shows the ordered quantity, not what is left after a return; returned quantities show in the returns list. A "quantity left" token would be a new feature.
- The static `__arrival_date` of a cancelled order still prints the checkout estimate; it is a widget value, not a list row.
