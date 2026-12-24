---
name: shipping-method-no-days-no-estimate
description: Which estimated ship and delivery date a shipping method with no handling and no transit time gives an order: none, unless an End of Day Time or a pickup says same day; what stays open
module: order_completion, returns
---

## Which estimate does a shipping method that knows no days give?
- None: `ship_tos.ship_date` and `delivery_date` stay `0000-00-00`, and the order page, papers, export and API show nothing (API: null). Rule: `pg_order_method_knows_no_time()` (`includes/fn/order_completion.php`): handling 0, transit 0 and no country days.
- Why: 0 was counted, so an order read "Estimated delivery" on its own day though the shop had never said a time (`workflow/decisions-made-product-325.md`).
- Orders placed before keep their dates.

## How is "same day" told from "nothing typed"?
- The columns cannot tell: both are `NOT NULL DEFAULT 0` and an empty box is stored as 0. The method's own End of Day Time (`00:00:00` on a method nobody touched: form, API, sample methods) or a pickup location says same day, and both dates are stored as before.
- A shop that means same day with 0 and 0 and no End of Day Time shows no estimate until it sets one (architect, 2026-12-24). Create and Edit Shipping Method say so under the two day boxes.

## What of a preparation time, a requested date, a carrier's date?
- A product's preparation time gives the ship date; the delivery date stays empty.
- A Requested Arrival Date stays the delivery date and the ship date is counted back from it (`order-ship-date-shipping-day.md`): picking needs that day.
- `get_delivery_date()` still counts 0 days: an empty answer there refuses the method for every requested date. The day USPS or FedEx answers is shown at checkout as before.

## Can the buyer still ask for a return?
- Yes: with no other date `pg_return_window()` takes the day the latest parcel was sent + 3 days, as an estimate; a delivery reported later replaces it. A repaired piece's parcel does not count, nor a bought label the carrier has not reported on (`pg_shipment_later_left()`). Without this the request was refused with `delivery_date_unknown`.

## Who writes the two dates of a new order?
- `pg_order_complete_ship_dates()` for every checkout and subscription renewal. Marketplace orders and staff write them elsewhere.

## What stays open?
- Three days are short for a parcel sent abroad.
- An address marked sent by quantity alone, or by a bought label nobody reported on, with no date, still refuses the buyer's own return; staff type the date.
- The Shipping Report counts only addresses with a ship date (`view_shipping_report.php`), so an order without an estimate is not in it until a ship date is entered.

Related: docs/memory/commerce/order-ship-date-shipping-day.md, docs/memory/commerce/order-shipped-from-facts.md, docs/memory/commerce/order-withdrawal-deadline.md
