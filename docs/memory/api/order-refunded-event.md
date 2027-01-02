---
name: order-refunded-event
description: The webhook event order.refunded: every booking of money given back on an order and, below 0, money that came back; its fields, who sends it, why it is sent once, what it leaves out (#24148)
---

## How does a program follow the money given back on an order?
- By `order.refunded` alone: one event for each booking on `orders.refunded_amount`. The sum of its `amount` values is the order's `refunded_amount`.
