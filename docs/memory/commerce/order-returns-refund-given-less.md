---
name: order-returns-refund-given-less
description: A return's refund where the payment service gave back less than it was asked for: the sum it names is booked, told and kept on the return, and how the rest is refunded
module: returns
---

## What does a return's refund book when the service gives back less?
- The sum the service names (`pg_order_refund_given()`), as View Order does: `order-refund-attempts.md`. Before, `pg_return_refund()` booked the sum asked for.
