---
name: api-storefront-cart
description: The cart over the storefront API (/storefront/cart, lines, coupon): the guest's cart token, whose cart a call opens, a guest's cart joined to a customer, refusals, totals
---

## What is a cart token? (`includes/api/storefront_cart.php`)
- `ct1.<order id>.<issued>.<mac>`, 30 days, stored nowhere. The MAC covers application, order, the order's `reference_code` and the time. `POST /storefront/cart` tells it once; its record under an Idempotency-Key (`api-storefront-idempotency-key.md`) holds null and a retry gets it back.
- No answer tells the reference code: the website's `?r=` link opens the cart by it.
- A cart with an account is never opened by a cart token, right MAC or not: 401 `cart_token_invalid`, the answer of every wrong token.
- Ordered, cancelled or a counter sale: 410 `cart_closed`, with `order_number`. The status says so; the reference code stays, since a new one at the order would make the token invalid instead and break the order's own links.

## Whose cart does a call open? (`api_storefront_cart_open()`)
- The token's, or the customer's: `pg_cart_saved_of_account()`, the cart the website opens for the account, else their empty one. No parameter names a cart or a person.
- Both headers: the guest's cart becomes the customer's, with a new reference code, which ends the token. The customer's other cart stays open, as on the website. A guest's cart without a line gives way to the customer's own. A rehearsed change joins nothing; a read ignores `X-Dry-Run`, as every read of the API.
- The call holds the order's payment lock (`pg_payment_order_lock_name()`), so two changes follow each other; `pg_order_under_payment()` is asked before any read or write: 409 `cart_being_paid`. A payment it finds taken completes no order here (`api_storefront_cart_payment_look()`): that makes gift cards, which no application may (`api-sign-in-app-makes-no-gift-card.md`). No lock in ten seconds: 409 `cart_busy`.
- 120 changes in ten minutes a cart (`sfc`); a rehearsal counts none.

## How does the shop's cart code know the buyer?
- `pg_storefront_with_cart()` sets the session's order, `pg_buyer()` and `pg_market_cart_place()` for the call and puts all back.
- `pg_buyer()` (`includes/authentication.php`) is who shops: the `USER_` constants, or the named shopper, always a customer. A rule of one customer (price, offer, limit, closed page) asks it and never the constants, or an API cart gets the guest's answer.
- The market is the cart's own, from `country` at its start: the calling address is a server's.
- What a visit keeps in the session is gone at the next call. So an offer's gift cannot be removed (409 `offer_gift`), its refusal would be forgotten.

## What is refused?
- `pg_add_to_cart_refusal()` (`add_to_cart.php`) for the site's button and the API: closed page, form pieces, stock, pre-order, open amount. A raised line is asked as an add of its new units; a line may always be lowered.
- Minimum, maximum, the customer's maximum and stock sold meanwhile are not refused: the cart page's checks set the line, and `messages[]` says it once.
- 422 `unsupported_cart`: a gift card, a product with form fields, a set of one, a donation without a price, an event's ticket.

## Where do the amounts come from?
- `pg_cart_totals()` (`includes/fn/widgets_cart.php`), which the cart page prints too. No gift card and no surcharge: the checkout takes them.
- `GET /storefront/cart` runs the page's steps first, so it writes prices and offers as a page view does. `api_storefront_cart_refresh()` refuses a cart whose account is not the buyer: one shopper's prices never land on another's lines.

## Why is it no MCP tool?
- The shopper's token travels in a header, which an MCP client cannot set, and a customer's consent for one does not exist yet.

## Tests?
- `tests/api_storefront_cart_test.php`, `api_storefront_cart_lines_test.php`, `storefront_cart_totals_test.php`.

Related: docs/memory/api/api-storefront-cart-shipping.md, docs/memory/api/api-storefront-customer-token.md, docs/memory/commerce/cart-comes-back.md
