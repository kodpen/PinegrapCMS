---
name: api-refund-through-service
description: POST /orders/{id}/refund with method service: money of an order that stays, given back through its payment service as View Order does; repeats, no clear answer, the sign-in gate
---

## Can an application refund a part of an order that is not cancelled?
- Yes: `POST /orders/{id}/refund` with `method` `service`, what View Order's "Refund" > "Confirm Refund" does, and nothing it refuses. Before (#19716) only a cancelled order's refund could be recorded.
- A cancelled order has no service refund, as on the screen.

Related: docs/memory/api/api-order-payment-and-refund.md, docs/memory/api/api-moves-money-path.md, docs/memory/commerce/payment-refunds.md
