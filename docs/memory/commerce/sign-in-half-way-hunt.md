---
name: sign-in-half-way-hunt
description: Bug hunt of a visitor who starts as a guest and signs in or registers half way (2026-12-22, #18191): cart, wish list, codes, checkout, forms, booking, comments, the way back; four fixes, two issues
module: cart_sign_in
---

## What was the area?
- A guest's cart, wish list, gift card and offer code, checkout, form in steps, booking time and comment when the visitor signs in, registers, signs in as somebody else or signs out half way; the page a sign-in brings the visitor back to. PR #18191.

## What does a session keep when another account signs in to it?
- The sign-in screens send a signed-in visitor on, but a password reset link or a provider's address opens a second account without a sign-out. `pg_session_sign_in()` then keeps only what `pg_session_leave_account()` (`includes/authentication.php`) names: the visit (visitor id, utm, currency), the device token, the sign-in screens' own forms and marks.
- A new session key that a sign-in path sets before `pg_session_sign_in()` and reads after it belongs in that list.
- Before, the second person saw the first one's cart, billing name, address, phone and e-mail in the checkout, their last receipt and their waiting comments.
- A guest's session and the same account's go on whole.

## When does a guest's cart join the account?
- At every sign-in, when the order has no account (`pg_order_joins_at_sign_in()`, `includes/fn/cart_sign_in.php`), whatever contact it has. The billing step makes a contact for a guest; until this fix such an order stayed out of the account's order history and was lost with the session.

## When is the cart priced for the account?
- On the first cart or checkout page after the sign-in: `connect_user_to_order()` leaves `$_SESSION['ecommerce']['signed_in_order_id']`, `pg_cart_follow_sign_in()` (`includes/fn/market_cart.php`, from `pg_market_cart_display_begin()`) works out prices, shipping and offers once.
- The order preview works out no prices or offers itself. A member who signed in there paid without the contact group's offer.

## Whose is the draft of a form in steps?
- The page names the account in `data-pg-draft-person` (0 for a guest). A guest's draft follows them through the sign-in and becomes the account's when the form is next opened; an account's is shown to that account only. Before, it filled the form for the next person in the same tab after a sign-out.

## What was opened and found clean?
- The way back with its query, Turkish letters and a nested `send_to`: guest, registration and membership folders, a wrong password first, a sign-up, "continue as guest", the login region's own form, the sign-in pages opened while signed in.
- The wish list: joined without doubles, the cookie gone, empty after the sign-out. A gift card typed as a guest stays, the member's store credit is added, the order completes at the total shown. A comment waiting for approval: seen by its writer after the sign-in, by nobody after the sign-out.

## What was only read?
- The booking widget (the hold is in the session and survives the sign-in; the details form fills from the account), offer codes left by a link, protected shipping methods, the password reset's way back.

## What was left?
- The shipping address a guest typed gives way to the address book's of the same name after the sign-in: bug #18208.
- "Sign Up" on a designed sign-in page drops `send_to`: bug #18209.

Related: docs/memory/commerce/cart-link-order-owner.md, docs/memory/core/session-token-binding.md, docs/memory/designer/custom-form-steps.md
