---
name: market-order-money-hunt
description: Bug hunt of an order charged in another currency than the shop's base (2027-01-01) through cancel, restore, returns in parts, ERP refunds, counter sale, shared invoice, receipts, credit, subscriptions
module: order_currency
---

## What is the area?
- An order with `orders.charged_currency` (with and without decimals, a rate that moved since), and every place that says its money: order screen, lists, bell, e-mail, My Account, ERP card, API, webhook.

Related: docs/memory/commerce/order-charged-currency.md, docs/memory/commerce/order-currency-screens.md
