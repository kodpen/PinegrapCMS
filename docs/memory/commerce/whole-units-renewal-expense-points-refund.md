---
name: whole-units-renewal-expense-points-refund
description: A renewal split from its amount, an expense's VAT, the cash forecast, store credit taken back for points, a typed part refund and a part return of a typed price count in the currency's smallest unit
module: subscription_renewal, store_credit_points, returns
---

## Which smallest unit do a renewal's split, an expense's VAT, the cash forecast, points taken back, a typed part refund and a part return of a typed price count in?
- The one of the money's own currency: whole units for yen, won and Chilean peso, hundredths for every other currency (`pg_order_money_step()` for an order, `pg_currency_minor_step()` for a document, `pg_shop_money_step()` for the shop).

Related: docs/memory/commerce/order-part-whole-units.md, docs/memory/commerce/whole-units-gift-card-credit-invoice.md
