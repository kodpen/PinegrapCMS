---
name: storefront-whole-number-boxes
description: Number of Payments, the points to convert and the quantity of a return request are read as typed: "1,5" is refused with its box named and kept, "1.250" is 1250 where the site groups that way
module: ecommerce, widgets_order_form, store_credit_points, returns
---

## How are the other whole-number boxes of the storefront read?
- By `pg_cart_posted_quantity()`, the reader of the quantity boxes ([[cart-posted-quantity]]): digits, or a figure grouped by the site's thousands mark. A decimal is refused.

Related: docs/memory/commerce/storefront-quantity-boxes-text.md
