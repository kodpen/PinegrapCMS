---
name: sign-in-half-way-hunt
description: A guest who signs in or registers half way: what the session keeps, when the cart joins the account and is priced for it, whose draft a form in steps shows
module: cart_sign_in
---

## What does a session keep when another account signs in to it?
- Only what `pg_session_leave_account()` (`includes/authentication.php`) names: the visit (visitor id, utm, currency), the device token, the sign-in screens' own forms and marks. `pg_session_sign_in()` calls it.
- A new session key that a sign-in path sets before `pg_session_sign_in()` and reads after it belongs in that list.
- A guest's session and the same account's go on whole, except the personal fields of the express order form when the order's e-mail is not the account's (`guest-typed-address.md`).

## When does a guest's cart join the account?
- At every sign-in, when the order has no account (`pg_order_joins_at_sign_in()`, `includes/fn/cart_sign_in.php`), whatever contact it has: the billing step makes a contact for a guest.

## When is the cart priced for the account?
- On the first cart or checkout page after the sign-in: `connect_user_to_order()` leaves `$_SESSION['ecommerce']['signed_in_order_id']`, `pg_cart_follow_sign_in()` (`includes/fn/market_cart.php`, from `pg_market_cart_display_begin()`) works out prices, shipping and offers once.
- The order preview works out no prices or offers itself, so a page that shows a cart calls `pg_market_cart_display_begin()` before it draws.

## Whose is the draft of a form in steps?
- The page names the account in `data-pg-draft-person` (0 for a guest). A guest's draft follows them through the sign-in and becomes the account's when the form is next opened; an account's is shown to that account only.

Test: `tests/sign_in_half_way_test.php`.

Related: docs/memory/commerce/cart-link-order-owner.md, docs/memory/core/session-token-binding.md, docs/memory/designer/custom-form-steps.md
