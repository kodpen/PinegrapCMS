---
name: order-returns-set-kept-amount
description: What a part of a returned set the buyer kept takes off the suggested refund and the return invoice (order_return_item_parts.kept_amount): the share, who writes it, who reads it
module: returns_stock
---

## What does a kept part take off the refund?
- The kept units' value over all units' value of the returned sets, by the parts' price at the sale (`order_item_components.unit_price`), times what the suggestion gives for the whole sets ([[decisions-made-schema-125]]).

Related: [[order-returns-set-parts]], [[order-returns-refund]]
