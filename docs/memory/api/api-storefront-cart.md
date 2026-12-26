---
name: api-storefront-cart
description: The cart over the storefront API (/storefront/cart, its lines, coupon, shipping methods and choice): the cart token, whose cart a call opens, which cart code each route calls
---

## How does a shop front keep a shopper's cart over the API?
- With a cart token in the `Pinegrap-Cart-Token` header, or the customer token of a signed-in shopper: each opens one cart and nothing else.
- Every route calls the cart code the website's pages call, so a refusal and a total are the same at both doors.
