---
name: offer-two-gifts-one-line
description: Two offers that give the same product, both taken from one paid cart line: which pieces they take and at what price they come off
module: ecommerce
---

## What does the second gift take from a line that is already partly discounted?
- Each piece of the line is given once: the pieces at full price first, then the ones already discounted, at what they are charged. The pieces are kept for the whole pass of `apply_offers_to_cart()`, so the second gift knows what the first one took.

Related: docs/memory/commerce/offer-discounted-units.md, docs/memory/commerce/offer-every-n-cheapest.md
