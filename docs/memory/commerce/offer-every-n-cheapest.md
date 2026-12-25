---
name: offer-every-n-cheapest
description: The "cheapest item" result of an offer can repeat for every N pieces and look only at the products the offer's rule counts: the stored target values, how the free pieces are picked and charged
---

## What will this file say?
- A "cheapest item" result gets two switches, both off by default: once for every N pieces the rule asks, and the cheapest among the products the rule counts instead of the whole cart. They are stored as values of `offer_actions.discount_product_target`; no column is added.

Related: docs/memory/commerce/offer-discounted-units.md
