---
name: whole-units-gift-card-credit-invoice
description: The gift card part of an order, an installment charge, store credit for a cancelled or refunded order, a typed amount off and a hand-made ERP document count in the currency's smallest unit (#19916)
module: widgets_cart, order_currency, store_credit_refunds, ecommerce
---

## Which smallest unit do the gift card part, the installment charge, a store credit, a typed amount off and a hand-made ERP document count in?
- The one of the order's own currency (`pg_order_money_step()`), or of the document's or shop's currency where there is no order (`pg_currency_minor_step()`): whole units for yen, won and Chilean peso, hundredths for every other currency.
