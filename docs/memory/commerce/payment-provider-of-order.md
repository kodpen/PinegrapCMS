---
name: payment-provider-of-order
description: Which payment provider took a card order (orders.payment_driver): who writes it, what refund, cancel and a return ask, what an older order answers, where the provider is named (#19407, #19408)
module: payments
---

## Which provider does a refund or a cancel ask?
- The one that took the payment: `orders.payment_driver`, the driver's key, written when a payment is taken and on each renewal order. It is empty for the frozen gateways and for older orders.
- Read and written behind `pg_schema_has('orders', 'payment_driver')`: without the column a card order asks the gateway the shop has now, as before.
