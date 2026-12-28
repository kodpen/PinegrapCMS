---
name: api-storefront-checkout-hunt
description: Bug hunt of a checkout over the storefront API (2026-12-28), from the first line to the placed order: what was fixed, what read clean, what was left
module: order_gift_cards
---

## What was walked?
- A shop front's own road on a sandbox: cart, address, shipping, coupon, totals, ways to pay, documents, confirm, held against the site's own checkout.

## What was fixed?
- A gift card spent elsewhere after it was applied still paid its old balance: the order was placed with it and the shop was short. Balances are read again and the cards held (`api-storefront-checkout-totals.md`, `api-storefront-confirm.md`).
- An order was sold without tax on a VAT id confirmed weeks ago, and nothing said why a certificate that ran out changed the total (`api-storefront-checkout-tax.md`).
- A state the store does not list was taken, taxed and shipped as the whole country (`api-storefront-cart-shipping.md`).
- Sending an address answered a customer with a valid certificate a total with tax, which the confirm then refused.
- Two sentences of one message ran together where the site has a `<br>`: `api_storefront_plain()` parts them.

## What read clean?
- The last piece, a price, a coupon's day or its last use, a market's rate or tax in the prices changed before the confirm: 409 with the new totals, then placed. Three or four confirms at once of the last piece, the last use or one gift card: one order has it.
- The same confirm twice: with its key the first answer, with another body 409 `idempotency_key_reused`, without a key 410 `cart_closed` with the order number.
- An order of zero, a gift card for a part and for all, store credit used and not, a pick-up, a set limited by its parts, a recurring product, JPY and other currencies in whole units.
- The site's express order total was the API's to the cent for three carts: plain, coupon, tax in the prices.
- Gift cards, products with a form, donations: 422 `unsupported_cart`.

## What was left?
- A Givex card's balance is asked by the site's submit, not by the API's confirm; no service was at hand to try it.
- An offer whose last use went to another order gives `total_changed` with no message of why.
- `order_number` is a string in a placed order and a number in 410 `cart_closed`.
- An event's ticket was run since: refused as `unsupported_cart` (`api-walks-left-untried-hunt.md`). Only read in code: return addresses. A variant is a product of its own and was not walked apart.

Related: docs/memory/api/api-storefront-overview.md, docs/memory/api/api-storefront-confirm.md
