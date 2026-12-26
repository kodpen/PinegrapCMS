---
name: api-storefront-coupon-limit
description: How often codes that open nothing may be tried at a storefront API cart's coupon: by application and address, and a ceiling of the application alone; what counts, how the ceiling was measured
---

## What is counted?
- Architect (2026-12-26): every code that opens nothing at `POST /storefront/cart/coupon`, rehearsed or not. A right one is not counted, nor one whose conditions the cart does not meet yet.
- Two counters (`sfg`, `api_storefront_coupon_limits()`), neither the cart's, so a new cart begins no new count:
  - the application with the shopper's address: the website's own limit, "Sign-in, Forms and Checkout" of the firewall settings (30 a minute). Without one public address in `Pinegrap-Shopper-Address` the calling address counts;
  - the application alone, since the address is its own word: 600 an hour, or five times the calls a minute it may make where that is more.

## What is answered past the limit?
- 429 with Retry-After for every code, asked before the code is looked at: it says nothing of the code.

## Why 600?
- A finding, measured on a sandbox (confirmed 1, 2026-12-26): 349 shoppers, three to an address, 5.6 calls each, every fifth with one or two wrong codes: 96 wrong codes, nobody refused. At the default 120 calls a minute that is about 1,280 shoppers and 350 wrong codes an hour. The share of wrong codes is an assumption, not a shop's figure.

## Tests?
- `test_storefront_coupon_codes_are_limited`, `test_storefront_cart_line_delete_and_coupon`.

Related: docs/memory/api/api-storefront-cart.md, docs/memory/api/api-storefront-idempotency-key.md
