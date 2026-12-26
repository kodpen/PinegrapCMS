---
name: order-sent-again
description: Send again on View Order: which lines of a delivered order may be sent again at no price, what the new order carries, earns and prints, and who may make it
---

## How is a parcel sent again?
- "Send again" on View Order makes an order at no price that names the first one (`orders.follows_order_id`, `orders.follows_kind`: `resend_broken`, `resend_lost`, `resend_wrong`, `resend_other`).
- By staff who manage commerce, from an order that has a delivery; never for a marketplace's order.

Related: docs/memory/commerce/README.md
