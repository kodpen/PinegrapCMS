---
name: monthly-box-year-hunt
description: Bug hunt of a box renewed every month for a year (2026-12-23): what a renewal order tells the people who pack it, and when a price change is told to a box with a number of payments
module: subscription_renewal
---
## What was followed?
- A coffee box sold monthly, one until cancelled, one for three payments as a gift, one cancelled, on a sandbox with a moved clock and a stand-in payment driver: the first order, a raised price, a pause, a resume, a card refused and paid later, no stock on the renewal day, the last payment, a shipping method switched off and one deleted.

## What does the packer read on a renewal order?
- The answers of the first order's product form (the grind, a gift note) and of its recipient's shipping form, copied by `pg_subscription_renewal_answers_sql()`. Before, the renewal order had none, so from the second box on the packer did not know the grind.
- An uploaded file is shared by the copies; deleting one keeps a file another answer holds.
- The first order's shipping method (`shipping_method_id`, `_code`), so `pg_order_complete_ship_dates()` gives a ship date over its handling and shipping days and excluded dates. Before, both dates were empty and the pick list showed the paid day and no carrier. The requested arrival date and the shipping cost are the first parcel's own.

## Does a shipping method that is gone stop a renewal?
- No. Neither the method's status nor its zones are read (its zones are for an address chosen since, `subscriptions-delivery-address.md`). One switched off still gives the dates; one deleted leaves them empty, as the renewal order had before, and the charge and the order go on.

## When is a price change told to a box with a number of payments?
- Only when a payment is left on the date it takes effect (`pg_subscription_price_reached()`). Before, a gift box with its last payment ten days away was told a price from a month in which nothing is charged.
- A told change that is not charged yet is still replaced by a later one: the replacement is what keeps the last payment at the amount it had.

## Why does the renewed mail name the old amount beside the next date?
- `^^subscription_amount^^` is the amount just charged; the price from the next date on was told by its own mail. Left as it is.

## What read clean?
- One charge per period, the told price from its date on, the date after a pause, the three days of retries, the end after the last payment, the oversold bell for a renewal without stock.

Tests: `tests/monthly_box_year_test.php`.
Related: docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/subscriptions-price-notice.md, docs/memory/commerce/subscriber-card-expires-hunt.md
