---
name: order-line-product-title
description: An order line keeps the product's name as the buyer saw it when the order was placed (order_items.product_title); which function reads a line's name, who writes it, what an older line shows
---

## Which name does an order line show?
- The name the buyer saw when the order was placed: `order_items.product_title`, written on new orders only. A line without one (an older order) shows the product's name of today, and the code where the product is gone.
