---
name: cake-shop-new-year-hunt
description: Bug hunt of a cake shop in the week before New Year's Eve (2026-12-23, PR #19282): cakes for a chosen day, three pickup places, own delivery, closed on 1 January; fixed, read clean, left
module: stock_pickup, order_completion, store_lookups
---

## How does a shop sell something made to order for a chosen day?
- The day is the checkout's Requested Arrival Date; a pickup place is a shipping method with a stock location; the notice is the product's preparation time; the closed day is the method's excluded transit date; the last hour is an arrival date's shipping cut-off.
- The text on the cake and the buyer's picture are the product's form, the size is a variant.

## What was fixed?
- A method offered until its shipping cut-off was refused on Continue and Purchase when the preparation days did not fit: `check_shipping_method()` (`shipping.php`) asked the delivery date although `get_shipping_methods()` had not. A cut-off still ahead decides alone now, in both.
- A pickup place closed on the requested day (excluded transit date) was offered and accepted for it, as a delivery that may come earlier is. `pg_stock_pickup_closed_on()` is asked wherever a method is offered or checked; a cut-off set for that day and method still wins.
- The receipt, its plain-text mail and the customer's order view lost the Requested Arrival Date once the shop deleted that arrival date; their custom layouts already lost it when no arrival date was offered any more. `pg_order_arrival_shown()` (`includes/fn/order_completion.php`) prints the typed day, a fixed arrival date's name, and the day kept on the order when the row is gone.
- The customer's order view (built-in and custom layout) named the pickup method without the place the receipt names; it asks `pg_stock_pickup_describe()` now.
- The Shipping Report left out the lines of a deleted product (`shipping-report.md`).
- Tests: `tests/cake_shop_new_year_hunt_test.php`.

## What read clean?
- `get_ship_date()` around the end of day and at 23:59, excluded dates, two preparation days; date-only values do not shift with the visitor's time zone.
- The ship date of a completed order counts back from the requested day, so a cake accepted by a cut-off stands on its own day in the Shipping Report.
- The cart's Checkout button checks the chosen day again; the panel's order screen and the printed order show the date with its name, the pickup method and every answer of the product form.

## What was left?
- `submit_order.php` does not check the day and the cut-off again: a cut-off that passes while the order preview is open still lets the order in (#19297).
- The designed order view (`includes/fn/widgets.php`) was not checked for the pickup place: other open PRs hold the file.
- A method's unticked shipping weekday does not close a pickup place on that weekday, and an own delivery may be asked for an excluded date.
- The product has no limit of orders a day, no pickup hour, no "ready for pickup" status or mail and no kitchen list by the text on the cake.

Related: docs/memory/commerce/arrival-dates-hunt.md, docs/memory/commerce/stock-pickup-hunt.md, docs/memory/commerce/order-ship-date-shipping-day.md
