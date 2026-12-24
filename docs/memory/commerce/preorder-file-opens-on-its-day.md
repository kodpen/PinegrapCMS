---
name: preorder-file-opens-on-its-day
description: When a file bought as a pre-order (e-book, audio, software: private folder access) opens, from which day its days of access count, and what the buyer reads before that day
module: preorder
---

## When does a file bought as a pre-order open?
- On the day its pre-order ends, by the rule of `pg_preorder_active()`: its date has come, the stock is in, or the shop ended the pre-order. A moved date moves the opening.
- The days of access (Access duration on Edit Product) count from the day it opens, not from the day of the order.
- Decided by the architect (2026-12-24).

## What about an order with several files?
- Each line for itself: a file that is out opens with the order, one on pre-order opens on its own day.
- The same rule for a free file and for an order entered by staff (Create Order).

## What does the buyer read before the day?
- One sentence with the date, in the site's date form, in place of the product's own receipt message, which is written for a file that is open.

Related: docs/memory/commerce/product-preorder.md, docs/memory/commerce/order-access-after-sale.md, docs/memory/commerce/order-cancel-folder-access.md
