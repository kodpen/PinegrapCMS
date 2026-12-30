---
name: api-storefront-cart-account-hunt
description: Bug hunt of the storefront API's cart (token, lines, codes, shipping choice) and customer side (sign-in, profile, addresses, orders, returns): what was looked at, fixed and left
module: address_book, member_profile, ship_to_choice
---

## What was looked at?
- On a sandbox, by calls to `/storefront/*`, 2026-12-28; the checkout and the placing of the order have a hunt of their own.
- Quantities: zero, minus, text, fraction, huge; stock, minimum and maximum; a bundle beside its own part; a donation, a gift card, a subscription product.
- A cart whose product went off sale, changed price or sold out between two calls; a coupon not met, unknown, or over between two calls.
- A guest's cart joined to a customer who has one; a cart priced for a market in another currency; `POST /storefront/cart` sent again.
- Sign-in, refresh, sign-out, a disabled account; profile and address book changes; the orders list and its cursor.
- Returns: part of a line, too many, the same twice, another's order, withdrawn twice, past the deadline.
- `Idempotency-Key`: same body, another body, two calls at the same moment.

## What was fixed?
- The address book and the profile stored any text as a state ("Narnia", "Alabama") where the store lists the country's states. The code is kept now, and an unknown state is 422 `state` (`api_storefront_state_kept()`, #22535).
- A new address for a cart filled in on the website kept the old address's district and address type, and another person kept the salutation. Each stays now only while it is still true (`api_storefront_cart_address_kept()`, #22535).

## What was left?
- States stored before #22535 stay as they are until the shopper changes them; nothing rewrites them.
- A donation past the most one line takes is refused (`pg_donation_amount_max()`, `commerce/supporter-gives-hunt.md`), on the website too.
- `pg_state_code_among()` (`includes/fn/country_states.php`) and `api_storefront_cart_state()` (`storefront_cart_shipping.php`, #22444) answer the same question; the second can call the first once both are in.

## What was not tried?
- A live carrier rate: read in the code only. Prices agreed with a customer's account, a dated ticket and a product with a form were run since and read clean (`api-walks-left-untried-hunt.md`).

Related: docs/memory/api/api-storefront-cart.md, docs/memory/api/api-storefront-cart-shipping.md, docs/memory/api/api-storefront-customer-addresses-returns.md, docs/memory/api/api-storefront-customer-account.md
