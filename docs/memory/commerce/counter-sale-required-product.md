---
name: counter-sale-required-product
description: Create Order adds the product another product requires (a bottle or keg deposit) as its own line, says which product asks for it, and the order's history says who took it off (#20598)
---

## What does Create Order do with a product that requires another?
- It adds the required product as a line of its own, by the site's own rule (`pg_required_product_add()`). Before, the counter sold the product alone and said nothing, so a deposit taken online was lost at the till.
