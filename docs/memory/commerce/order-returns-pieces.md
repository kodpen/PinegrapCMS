---
name: order-returns-pieces
description: Which of several personalised pieces of a line a return means: order_return_items.pieces, who ticks it, who is asked, whose texts are shown and what an erased customer leaves
module: returns
---

## Which piece of a line does a return mean?
- `order_return_items.pieces` keeps the numbers of the pieces (`form_data.quantity_number`) as a list, "1,3". NULL or empty: not said, as in every return recorded before the column.
- Never more pieces than the return line's quantity, and none that another open return holds or that was given back.
