---
name: erp-exchange-refund-once
description: Which order offers the money of a cancelled exchange in "Refund of the money": the first order what the return paid, the exchange order only what its buyer paid beside it (#23285)
module: order_return_paid
---

## Which order gives the money of a cancelled exchange back?
- What the return paid is owed back on the first order alone; its receipt stands there. The exchange order offers only what its buyer paid beside the return.
- With a cancelled invoice and no receipt tied to the order, the account's credit stands in for the money. On an exchange order that credit is the first order's: both orders offered the same 454.54 (#23285).

Related: docs/memory/erp/erp-order-cancel-and-refund.md, docs/memory/commerce/order-exchange-press.md
