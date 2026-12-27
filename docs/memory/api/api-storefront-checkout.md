---
name: api-storefront-checkout
description: The checkout over the storefront API (/storefront/checkout): what it takes beside the cart, whose checkout a call opens, what is still missing, why its amounts are named cart_totals
---

## What is a checkout?
- The cart's own order while it is `incomplete`, with the buyer's e-mail, billing address, note and acceptances. One a cart: a second start answers 200 with the one that is there.
- It is opened by what opens the cart (`api-storefront-cart.md`): the cart token or the customer's token, no other name.

Related: docs/memory/api/api-storefront-cart.md, docs/memory/api/api-storefront-cart-shipping.md
