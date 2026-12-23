---
name: offer-same-customer
description: Which earlier orders count as this customer's for an offer: the "at most N time(s) per customer" limit and the "new customer" condition, for a member and for a guest (#18651, #18652)
module: ecommerce
---

## Which earlier orders are this customer's?
- Both conditions of Edit Offer ask the same question: "at most N time(s) per customer" (`pg_offer_usage_counts()`) and "new customer" (`pg_offer_customer_conditions_met()`). Only finished orders count (`complete`, `exported`).
- Member: the orders of the account, and the guest orders given with the account's e-mail address.
- For a guest, only guest orders given with the same address count. The address is the cart's billing e-mail address.
- A member who signs out and buys as a guest is left as it is.

## What happens before an address is written?
- The offer shows. It is asked again once the cart has the address, and at submit (`pg_order_offer_use_check()`, [[offer-use-at-submit]]).
- An offer that drops because of one of these conditions is taken off without a sentence about the reason.
- The guest view for feeds and the price history (`pg_offer_guest_view()`) has no address, so every customer there is new ([[product-price-history-offers]]).

Related: docs/memory/commerce/offer-use-at-submit.md, docs/memory/commerce/offer-group-condition.md
