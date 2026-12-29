---
name: order-returns-unsent-units
description: How many units of a refunded return had never left the shop (order_return_items.unsent_quantity): when it is written, who reads it, a return refunded before the update
module: returns
---

## Why does a return keep how many of its units had never left the shop?
- A return may name goods that were never sent. After "Mark as shipped" the figures alone (6 ordered, 5 sent, 1 returned) cannot tell "one never left" from "one of the five came back and one is still to go"; the order then asked for the returned unit again (#23110).
- The refund of the return writes the figure into `order_return_items.unsent_quantity` (step 11.0.460). NULL is a return refunded before the update: it is read as before, the sent units first.

Related: docs/memory/commerce/units-to-send.md, docs/memory/commerce/order-returns.md
