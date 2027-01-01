---
name: product-page-refused-quantity
description: A refused quantity on the product page keeps the chosen options, recipient and typed fields; the cart's quantity notices name the product as the cart line does
module: ecommerce
---

## What stays on the product page when a quantity is refused?
- Architect (2027-01-01): the options and the other typed fields stay in place; only the quantity is marked as wrong.

## How do the cart's quantity notices name the product?
- Architect (2027-01-01): with the name the cart line shows (`pg_product_store_name()`); the SKU only where there is no public name.

Related: docs/memory/commerce/cart-posted-quantity.md, docs/memory/commerce/cart-quantity-limits-offer-gift.md
