---
name: counter-sale-tax-exempt
description: The "Tax-exempt" switch of the counter sale and tax_exempt of POST /orders: when it is offered, what the order is written with, who answers whether a contact is exempt (#19880)
module: local_order
---

## How is a sale without tax rung up at the counter?
- While Allow tax-exempt is on, the customer part of Create Order has a "Tax-exempt" switch, off for each new sale. On, every line's rate is 0 and the order is written with `orders.tax_exempt = 1`.
