---
name: contact-group-joins-when-paid
description: A product's contact group is joined when the order is paid, where "Open when the order is paid" is on; off, with the order, and Edit Product and the offer say so
module: order_access_paid
---

## When does a buyer join a product's contact group?
- Where the product has "Open when the order is paid" on (`products.access_when_paid`): once, when the payment arrives. Paid at once or nothing to pay: with the order.
- With it off: with the order.

Related: docs/memory/commerce/access-opens-when-paid.md
