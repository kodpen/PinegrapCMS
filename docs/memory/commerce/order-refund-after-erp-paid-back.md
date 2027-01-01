---
name: order-refund-after-erp-paid-back
description: A refund of an order whose ERP card paid money back already ("Refund of the money"): the ceiling every refund door asks, and the till payment the refund gets of its own (#24144)
module: order_cancel_paid_back
---

## How much can Refund on View Order give once the ERP card paid some back?
- What was paid less what was given back from the ERP card, the measure a cancel uses (`pg_order_refund_left()`).
