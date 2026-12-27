---
name: price-changed-while-checkout-open
description: What a checkout page left open does when a price, a tax or an offer changes meanwhile: which change goes through at the amount shown and which sends the shopper back
---

## A product's price changes while the checkout page is open: what is charged?
- The price the shopper saw, up or down. The order line keeps its price from the last time the cart was priced; `submit_order()` does not price the lines again, on the express order and on the order preview alike. Architect (2026-12-27): left as it is.

## Which changes send the shopper back to see the new total?
- A total above the one the page posted ("the total has changed"): a tax rate raised, a gift card used up elsewhere. A lower total goes through.
- "Prices include tax" turned, or the shop's base currency moved: told by a notice, a lower total too.
- An offer that ended, was switched off or reached its limit: it is taken off and the total shown again.
- A line taken off or its quantity changed (product off, stock, places, limits): the cart is priced again before the page is shown.

## How was it found?
- Recorded checkouts on a sandbox (#22043), each change made between reading the page and Purchase Now.

Related: docs/memory/commerce/submit-order-checks-split.md, docs/memory/commerce/offer-use-at-submit.md
