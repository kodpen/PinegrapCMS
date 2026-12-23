---
name: monthly-box-year-hunt
description: Bug hunt of a box renewed every month for a year (2026-12-23): what a renewal order tells the people who pack it, and which price and date the customer is told
module: subscription_renewal
---
## What was followed?
- A coffee box sold monthly, one until cancelled, one for three payments as a gift, one cancelled, on a sandbox with a moved clock and a stand-in payment driver: the first order, a raised price, a pause, a resume, a card refused and paid later, no stock on the renewal day, the last payment.

## What does the packer read on a renewal order?
- The answers the customer gave on the first order's product form (the grind, a gift note) and the first order's shipping method, with a ship date counted over that method's shipping days and excluded dates.

## Which price and date is the customer told?
- A price notice goes out only for a renewal that will be charged; a mail that names the next charge date names the amount charged on that date.

## What read clean?
- One charge per period, the told price from its date on, the date after a pause, the three days of retries, the end after the last payment, the oversold bell for a renewal without stock.

Related: docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/subscriptions-price-notice.md, docs/memory/commerce/subscriber-card-expires-hunt.md
