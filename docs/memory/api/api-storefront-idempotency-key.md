---
name: api-storefront-idempotency-key
description: Whose Idempotency-Key it is on a storefront route: the customer's session, the guest's cart or the stated address; tokens are asked before a recorded answer; what a retried confirm (SF4) needs
---

## Whose is an Idempotency-Key on a storefront route?
- `api_storefront_key_shopper()` names the shopper the key is kept under: the customer's session, else the guest's cart, else (only `POST /storefront/cart`) the public address in `Pinegrap-Shopper-Address`.
- Architect (2026-12-26): a start with a key and neither a customer token nor one public address is 422 `validation_failed` on that header. The address is read by `api_storefront_stated_address()`, as the limits read it: a word, an inner address or a list counts as none.
- Two shoppers behind one public address need a key each; the API text says so.

## When are the tokens asked?
- Before a recorded answer is given back, so a record is no way round a token: a customer token that does not hold is 401, a cart token 401 or 410, as without a key.
- Only on routes that read one (`customer_token`, `cart_token`). A refresh or a sign-in may still be sent with the old token in the header.
- Signing out (`ended_token`) takes a token whose hour is over or whose session ended.
- A valid customer token beside a dead cart token is answered from the customer's own records: the retry of the call that joined the cart.

## What does the checkout have to add?
- A confirm closes the cart, so its retry comes with a token that answers 410. That one route needs its record given back to the holder of the right token of the ordered cart: a mark on its row, read where `api_storefront_cart_of_token()` is asked. No other route gets the mark.

## Tests?
- `tests/api_storefront_cart_test.php` (`test_storefront_key_*`), helper `tests/helpers/storefront_key_run.php`.

Related: docs/memory/api/api-idempotency-key.md, docs/memory/api/api-storefront-cart.md
