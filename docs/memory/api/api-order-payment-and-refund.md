---
name: api-order-payment-and-refund
description: POST /orders/{id}/payment records an order's payment that arrived, and POST /orders/{id}/refund records what a cancelled order's refund gave back: the screen's gates, amounts, repeats, customer_notice
---

## How does an application record that an order's payment arrived?
- `POST /orders/{id}/payment` (`orders:write`), View Order's Payment Received: `pg_order_record_payment()` behind the screen's own gate, `pg_order_awaiting_payment()`.

## How does an application record a cancelled order's refund?
- `POST /orders/{id}/refund` (`orders:write`), View Order's "Mark refund as processed". It says the money went back outside the software and moves none.

Related: docs/memory/commerce/gift-card-short-awaiting-payment.md, docs/memory/commerce/payment-refunds.md
