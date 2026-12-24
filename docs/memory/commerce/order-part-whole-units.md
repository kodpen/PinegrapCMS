---
name: order-part-whole-units
description: Refunds of chosen lines, credit bonuses, line taxes, ERP part returns and new subscription amounts count in the order currency's smallest unit and add up to what was charged
module: returns, store_credit_refunds, subscription_renewal, ecommerce
---

## Which smallest unit does a part of an order count in?
- The one of the order's own currency, never the shop's: `pg_order_money_step($order_id)`, or `pg_currency_minor_step()` on the document's currency where there is no order. 100 stored hundredths for yen, won or Chilean peso, 1 for any other currency. An order of a yen market in a dollar shop counts in yen; a dollar order of a yen shop keeps its cents.
