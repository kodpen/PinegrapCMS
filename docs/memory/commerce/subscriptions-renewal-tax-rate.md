---
name: subscriptions-renewal-tax-rate
description: Which tax rate a subscription renewal takes: today's, as the cart would for the address it goes to, told 14 days ahead as a price change; how the renewal order's line is split
module: subscription_renewal
---

## Which tax rate does a renewal take?
- Of a country rate with a date the charge day's counts: a renewal takes its own day's, the price notice and a change's quote the next charge's (`pg_subscription_rate_day()`), so a rate known ahead is told before it begins. Read as of today, the notice job told the old rate against a quote made with the new one.
- Today's: the rate the cart would take today for the product and the first order's address (the line's recipient, else billing). A changed rate changes the amount, so the price notice tells it 14 days ahead (`subscriptions-price-notice.md`), a rise and a fall alike; a price and a rate changed together are one notice (PR #18680). Before, a renewal kept the first order's rate for ever.
- `pg_subscription_tax_rate_today()` calls the functions of `update_order_item_taxes()`: tax zone or EU list, the product's own rate and class, the Tax switch, the first order's tax exemption and the reverse charge while its VAT id holds (`subscriptions-renewal-vat-id.md`). A buyer with the tax-exempt box stays at 0 while the exemption holds (`subscriptions-renewal-certificate.md`).
- `pg_subscription_price_today()` reads the product's price, that rate and the money's smallest unit; null (amount and tax stay as they were) when the first order, its recipient or the product is gone. In another currency than the base the subscription's own net price stands for the product's (`subscriptions-own-currency-tax.md`).

## Whose address, when another one was chosen since?
- The chosen one's rate counts in place of the first order's recipient's; a line sold at the rate of another place no longer splits the amount (rule 2 below): `subscriptions-delivery-address.md`.

## When is the rate taken as unchanged?
- `pg_subscription_line_taxed_at()`: the first line's stored `tax_rate` equals today's; a line without one (older than the column) by its tax, one smallest unit either way.
- Then the line's own tax moves with the price, as before. A line's tax is its share of its order's tax and can lie a minor unit off the rate's own figure: worked out again it would tell customers of a change of 0,01.

## How is the renewal order's line split?
`pg_subscription_renewal_known_figures()`, the first that fits the amount charged:
1. What the store charges today: the product's price and today's rate.
2. The last renewal order's line (`pg_subscription_renewal_last_line()`), else the first order's: a change is told but its date has not come, so the old price and rate stay.
3. Neither (the price moved again on the day a told amount is charged): the amount split at today's rate; for a VAT id that ended or holds again, at the rate the amount was told with (`charged_rate`).

## A shop that keeps the customer's price when the rate changes?
- A subscription whose first order's prices hold their tax does (`prices-with-tax-doors.md`). With the tax on top a shop lowers the product's price with the new rate: the amount is the same, no notice goes out, and rule 1 splits the next renewal at the new rate.

## Tested?
- `tests/subscriptions_renewal_test.php`: rate only, price and rate together, before and after the date, the same total, no tax, a line without a stored rate.

Related: commerce/subscriptions-price-notice.md, commerce/subscriptions-renewal.md, commerce/product-tax-rate.md, commerce/subscriptions-market-currency.md
