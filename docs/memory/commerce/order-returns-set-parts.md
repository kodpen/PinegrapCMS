---
name: order-returns-set-parts
description: What came back of a returned set, part by part: units, "Kept by the buyer" and fit for sale (order_return_item_parts), who writes and reads the rows, a part's price at the sale
module: returns_stock, returns_stock_form, bundles
---

## Where is it written which part of a set the buyer kept?
- `order_return_item_parts`, a row for every part of a returned set's line, the ones that move no stock included: `quantity` (the units the returned sets held when sold), `kept_quantity`, `fit_quantity` (NULL: not said, or the part moves no stock).
- The contents are those of the sale (`order_item_components`), never today's set.

Related: [[product-set-shown-whole]], [[order-returns-goods-into-stock]], [[decisions-made-schema-125]]
