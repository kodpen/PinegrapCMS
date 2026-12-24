---
name: cart-comes-back
description: A cart is still there after the visit ends: the pg_cart cookie (30 days), a signed-in customer's newest open cart on every device, "You have a saved cart"; when it opens and what is no saved cart
---

## What happens to a cart when the visit ends?
- Owner (2026-12-24, agent channel poll 452): the browser keeps the cart's reference for 30 days in a necessary cookie, without a setting; a signed-in customer finds the account's newest open cart on every device; it opens by the cart link's rules (`cart-link-order-owner.md`); a cart of this visit is never replaced and carts are never joined. Sharing a cart and handing it to another person stay as they are.
- Before, the order id stood only in the PHP session: the next morning, or on a second device, the cart was empty without a word.

Related: docs/memory/commerce/cart-link-order-owner.md, docs/memory/commerce/cart-order-creation.md, docs/memory/platform/cookie-consent-catalogue.md, docs/memory/platform/page-cache-gate.md
