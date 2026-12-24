---
name: storefront-quantity-boxes-text
description: Every quantity box a buyer types into (classic cart, Express Order, order form, product page, designed boxes) is type=text with inputmode=numeric, so "1,5" is refused and not sold as 15 (#19859)
module: ecommerce
---

## Why is a quantity box no number box?
- In a browser whose language writes a point, a number box drops the comma: `1,5` reached the server as 15 and 15 were sold. As text it arrives as typed and `pg_cart_posted_quantity()` refuses it: "Please enter a valid quantity.".

Related: docs/memory/commerce/cart-posted-quantity.md, docs/memory/ui/decimal-boxes-are-text.md
