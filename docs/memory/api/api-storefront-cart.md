---
name: api-storefront-cart
description: The storefront API's cart (SF3): the sealed guest cart token, how the website's cart code runs in a call without a session, the cart routes and which cart code each one calls
---

## What is a cart token?
- `ct1.<order_id>.<issued>.<mac>`, sent as `Pinegrap-Cart-Token` and bound to the application that made the cart. The MAC covers the order's `reference_code`, so a token cannot be made from an order id, and a changed reference code ends every token of that cart.

## How does the website's cart code run without a session?
- `pg_storefront_with_cart()` puts the shopper's order in `$_SESSION['ecommerce']` for one callback and restores what was there before.

Related: docs/memory/api/api-storefront-customer-token.md, docs/memory/commerce/cart-order-creation.md
