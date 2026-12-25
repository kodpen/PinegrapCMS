---
name: payment-current-reference
description: Money is taken only by a return or a notice whose reference is the order's own current one; what happens to a payment the order let go of
module: order_under_payment, payment_earlier
---

## Which payment may pay an order?
- Only the one whose reference the order holds now (`orders.transaction_id`), whichever driver it is. A return or a notice with another reference takes nothing and writes nothing on the order.
