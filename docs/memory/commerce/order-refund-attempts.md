---
name: order-refund-attempts
description: The table order_refund_attempts: a refund is written down before the payment service is asked; its states, what an open attempt holds back, and how an unclear one is settled
---

## What is a refund attempt?
- One row of `order_refund_attempts`, written and committed before the payment service is asked for a refund. Its `attempt_key` goes to the service as the idempotency key where the service takes one.
- States: asked, done, refused, unclear, checked. "asked" with no answer after a few minutes counts as unclear.
- Rows are written from the update on; an older order has none. They go with their order.

## What does an open attempt hold back?
- While an order has an attempt that is asked or unclear, no door sends a new refund: the screen names the attempt, the API answers 409 with its id.

## How is an unclear attempt settled?
- By asking the service again where it can be asked (a button and the scheduled run), or by a manager's "I checked": paid or not paid. Paid writes the `order_refunds` row and ties it to the attempt.
- Rules: `workflow/decisions-made-product-356.md`; the table: `workflow/decisions-made-schema-113.md`.

Related: docs/memory/commerce/order-refund-record-only.md, docs/memory/commerce/payment-unclear-answers.md, docs/memory/api/api-refund-through-service.md
