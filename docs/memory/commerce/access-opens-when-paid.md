---
name: access-opens-when-paid
description: When the folder access and membership days of a product open for an unpaid order (bank transfer, gift card short): how a line waits, who opens it, what the buyer reads
module: order_completion
---

## When does access open for an order that is not paid yet?
- By the product's setting "Open when the order is paid" (`products.access_when_paid`): on, the line's folder access and membership days wait until the order is paid and their days count from then; off, they open with the order.

Related: docs/memory/commerce/preorder-file-opens-on-its-day.md, docs/memory/commerce/order-access-after-sale.md
