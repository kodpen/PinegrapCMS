---
name: product-list-large-shop
description: The Products list on a shop with very many orders and order lines: what its page reads and why it stays fast
module: product_list
---

## Why was the Products screen slow on a shop with very many orders?
- With 1.00 M orders and about 1.7 M order lines the screen took 27 s to open (sandbox, MariaDB 10.11).
- The cause is being measured; this file gets the figures and the rule with the change.
