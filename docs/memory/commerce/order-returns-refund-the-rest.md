---
name: order-returns-refund-the-rest
description: Giving the rest of a return whose refund gave back less than was paid for the goods: the second refund on View Return, its ceiling, what it books again and what it does not
module: returns
---

## Can a return that was refunded for less be refunded again?
- Yes, on View Return and with `action=refund` of `POST /returns/{id}`, up to the rest: what the goods come to less what its refunds gave, and never more than is left on the order.
