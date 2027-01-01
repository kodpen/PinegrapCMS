---
name: order-refund-cancels
description: When a refund cancels its order: an amount of all the payment money always, a refund by lines only when no goods are left on the order or no gift card or store credit pays for them (#24071)
module: order_refund_stock
---

## When does a refund cancel the order?
- When all of the payment money is back (`refunded_amount` reaches `orders.total`) and it named no lines: always.
- When it named lines: not while a gift card or store credit still pays for something on the order, unless no unreturned goods remain.
