---
name: subscription-price-rise-hunt
description: Bug hunt of a shop that raises the price of its running subscriptions (2026-12-25): who pays what from when, who was told, a price typed wrong, 300 renewals on one day, the figures afterwards
module: subscription_customer_price
---

## What was followed?
- A monthly box, a yearly licence and a membership on a moved clock with a stand-in for the payment service: the price raised in January, then each kind of subscriber: next box soon, year ending in November, starting later, paused, past due, ordered an hour before, five pieces, a number of payments, an agreed price, a market's price. A price typed wrong and corrected, 300 renewals due on 1 March, two runs at once.

## What was fixed?
- A customer with an agreed price, or of a base-currency market with a fixed one, was told and charged the shop's own price without any price change (`subscriptions-customer-price.md`).
- After a wrong price was corrected the mail said "now 49.90, from 3 March 49.90" while 4.99 was charged in between; the first amount is now the one charged until the date.
- More than 200 renewals on one day: the rest waited a day each time (`subscriptions-renewal.md`).
- No screen said before the save whom a new price reaches, the Subscriptions list did not show the told amounts, and the Site Log said "told" also when no campaign profile sent a mail.
- My Account's cancel form did not say that a cancel is final; a customer who regrets it orders again.

## What read clean?
- The date of each subscriber: the next charge at least 14 days away, else the one after; a retry of a failed payment keeps the old amount; a paused one is told after it is resumed.
- Every one of 300 renewals charged once, at the amount told, also with two runs at once; the order's total, the receipt, the event and the row agree.
- A wrong price put right before the daily job tells nobody.

## What stays as decided?
- A told decrease is charged on its date (`subscriptions-renewal-keeps.md`): after 4.99 for 49.90 every subscriber told of it pays 4.99 once, and the right price from the payment after. The notice is 14 days ahead; staff change no amount by hand; no shipping is charged on a renewal.

## What was left?
- The quick price edit, the bulk price change and the import say it since #20817: `price-change-names-subscriptions.md`.
- A told increase taken back is mailed with the same amount twice: the text is the shop's own campaign profile.

Tests: `tests/subscription_price_rise_test.php`.
Related: docs/memory/commerce/subscriptions-price-notice.md, docs/memory/commerce/monthly-box-year-hunt.md, docs/memory/commerce/all-prices-changed-hunt.md
