---
name: order-ship-date-shipping-day
description: On which day an order with a Requested Arrival Date ships: the last day the shipping method ships on (its Shipping Days, no excluded date) that still arrives in time; one rule with arrival at once
module: order_completion, shipping
---

## Which ship date does an order with a requested arrival date get?
- `pg_order_complete_ship_dates()` counts back from the requested day by the method's transit days (`pg_order_transit_date()`), then goes back to the last day the method ships on (`pg_order_ship_day_back()`).
- Before, the shipping days were never asked: one transit day with Saturday transit, shipping Monday to Friday and an arrival on a Monday gave a Saturday (#18647).

## What is a day the method ships on?
- `pg_shipping_method_ships_on($method, $date, $excluded)`: its weekday is ticked in the method's shipping days and the date is not one of its excluded transit dates. `get_ship_date()` (arrival at once, and the dates the checkout offers) and the completion both ask it.

## When does the counted day stay as it is?
- When the shipping day before it lies before the order's own day: a shipping cut-off let the order in that late, and a ship date in the past helps nobody.
- When the method has no shipping day ticked at all.
- A ship date adjustment moves the date afterwards and is not counted again over the method's days (`ship-date-adjustments-hunt.md`).

## Does the checkout refuse a day that closed days put out of reach?
- `validate_order_item_for_arrival_date()` (`includes/fn/forms.php`) asks `get_delivery_date()`, which leaves the excluded dates and the days the method does not ship on out: a day before the delivery that gives is refused. With a shipping cut-off for that day and method it accepts without counting.
- A pickup method is also refused for a requested day its place is closed on (an excluded transit date of the method, `pg_stock_pickup_closed_on()`, #19282): the customer comes on that very day. A delivery may arrive earlier, so its requested day may be a closed one.

Related: docs/memory/commerce/checkout-requested-arrival-date.md, docs/memory/commerce/checkout-arrival-date-offered.md, docs/memory/data/closed-for-a-holiday-hunt.md
