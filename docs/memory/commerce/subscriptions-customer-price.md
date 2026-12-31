---
name: subscriptions-customer-price
description: Which price of a product a subscription is held against: the customer's own (agreed ERP price, market's fixed price or rounding), and what the panel says of a changed price before and after the save
module: subscription_customer_price
---

## Which price does a price change compare with?
- The one the cart charges this customer before any offer (`pg_subscription_customer_price()`): the price or discount agreed with their ERP account while the shop charges agreed prices, else the fixed price of the first order's market, else `products.price` rounded by that market's rule. The order is the cart's (`pg_market_product_price_for()`).
- Before, `products.price` alone counted: a customer with 20% off, or one of a market in the base currency with a fixed price, was told of the full price on the day after the order and charged it 14 days later, though no price had changed.
- An offer's price is no such price: a line sold below through an offer goes to the price without it (`subscriptions-price-notice.md`). So does a quantity price, which is an offer.
- In another currency than the store's nothing changes: `subscriptions-own-currency-tax.md`.
- The account is found by the contact of the subscription's user, else the first order's. An agreement made, changed or ended later moves the renewals too, told as any change.
- The checkout's sentence about a saved card names the same price (`pg_subscription_card_saved_renewals()`).

## What does the panel say of a changed price?
- Edit Product, under Unit Price: how many subscriptions go on renewing the product, from which renewal a changed price is charged, and whether the customers are e-mailed (`pg_subscription_price_hint()`). Not for a donation. The lists, the bulk edits and the import: [[price-change-names-subscriptions]].
- Subscriptions list: the told amount and its date under the amount; a warning while such rows are shown and no campaign profile with the action Subscription Price Changed is on, nor a flow that mails each of them (`flow-mails-the-customer.md`). Its link is only for staff who may open the campaign profiles.
- Site Log: "… customers were told of a new amount" only with such a profile, else that no e-mail told them. Before, it said "told" either way.

Tests: `tests/subscription_price_rise_test.php`.
Related: docs/memory/commerce/subscriptions-price-notice.md, docs/memory/commerce/market-cart.md, docs/memory/commerce/subscription-price-rise-hunt.md
