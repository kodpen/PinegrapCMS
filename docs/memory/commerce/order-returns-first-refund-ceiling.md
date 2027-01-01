---
name: order-returns-first-refund-ceiling
description: A return's first refund through the payment service gives at most what is left on the order once the ERP card paid some back by hand, and its question names that payment
module: returns
---

## How much can a return's first refund through the payment service give?
- At most what is left on the order by `pg_order_refund_left()`, the measure of every other refund: of 93.30 with 65.00 paid back by hand, 28.30.
