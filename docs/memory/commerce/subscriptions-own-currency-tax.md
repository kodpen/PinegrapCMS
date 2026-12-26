---
name: subscriptions-own-currency-tax
description: A subscription in another currency than the store's renews with the tax that applies: a changed rate or an ended VAT id is counted on its own net price, in its own currency, told 14 days ahead
module: subscription_own_currency
---

## Does it follow a changed tax rate, or a VAT id that ended?
- Architect (2026-12-24): yes, and without an exchange rate. The tax is the rate on the subscription's own net amount, in its own currency, rounded to that currency's smallest unit (whole yen), told by the usual notice and charged from the first renewal on or after its date.
- `pg_subscription_price_today()` answers for it too: `pg_subscription_own_today()` puts the own net unit price in place of the product's. `pg_subscription_price_amount()` counts every renewal, in the store's currency or another; there is no second way.
- Before, such a subscription kept the old tax for ever, and renewed without VAT once its VAT id had ended.

## Is it told of price changes?
- No: `products.price` is in base and is never read for it. Its net price stays the one it was sold at; only the tax moves.
- Its notice names the currency and the net unit price behind the date (`2027-02-01 vat_ended JPY 200000`, `pg_subscription_notice_parts()`). A notice without a currency may hold the product's base figure: for such a subscription it is neither charged nor shown. Before, a 20,00 EUR subscription of a 1.000,00 TRY product was told, and 14 days later charged, 1.000,00 EUR.

## Which net price is its own?
- The one of its latest notice; without one, that of the line whose total is the amount charged: the first order's, else the last renewal's (its price moved while the store was still in this currency).
- While no notice was written and that line's rate is still today's, nothing is worked out again, so an old amount in fractions of a yen stays as charged.

Tests: `tests/subscriptions_own_currency_tax_test.php`.

Related: docs/memory/commerce/subscriptions-market-currency.md, docs/memory/commerce/subscriptions-renewal-tax-rate.md, docs/memory/commerce/subscriptions-renewal-vat-id.md
