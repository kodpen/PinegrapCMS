---
name: phone-order-hunt
description: Bug hunt of an order taken on the phone (2026-12-25, #20728): staff acting as the caller; consent, site log and session faults fixed, what read clean, what was left
module: privacy, session_install
---

## How does staff take an order for a caller today?
- "Log in as User" (Edit User, manager or above) and the site's own checkout; Create Order for a pickup sale (`local`, no delivery); a cart quote or a cart link (`?r=`) the caller opens; `POST /orders`. `pg_consent_staff_session()` (`includes/fn/privacy.php`) says that staff act as a customer (log in as, or a ghost session).

## What was fixed?
- The checkout's marketing box stood ticked for the clerk, and the caller was subscribed, with a consent row carrying the clerk's address. In a staff session no checkout draws the box or its SMS twin (`pg_consent_checkout_box()`), and a posted answer is dropped (`pg_consent_checkout_staff_quiet()`); the contact's own answer stays.
- A preference answered in such a session is a `panel` row without IP and browser (`pg_consent_answer_origin()`). A cookie answer is not tied to the customer, and a browser used in a "Log in as User" session is tied to nobody's notices, the site's or the panel's.
- The site log named the customer alone. `log_activity()` adds "(done by carl, logged in as this user)" (`pg_log_operator_line()`).
- "Log in as User" keeps the staff person's own session as it is (`pg_session_install_open_fresh()`). It ends with its sign-in token: sign-out, new password, sign out everywhere, account disabled, session time. One bound to no token is emptied.
- Such a session is no visit of the account: it moves neither its last seen time (`who_is_online()`, `ws_touch_seen()`; the passive contacts rule reads it) nor its last sign-in.

## What read clean?
- On a sandbox: the total shown is the total written, with a recipient at another address, a back-ordered product, an engraving taken out and a quantity changed by a second clerk through the cart link; stock falls once. A sold-out product offers no button. An offer code that does not apply says so.
- The order made as the customer carries the customer's account, contact and address, nothing of the clerk's. A page of customer A sent after the browser went on as customer B changes neither order.
- A cart opened by its link: billing details cleared, delivery address kept, the new owner's account (`cart-link-order-owner.md`). Staff's sessions keep and open no saved cart (`cart-comes-back.md`): the second clerk needs the link.
- The Orders list finds an order by phone, billing address and parcel number. A return, a payment at the counter and a change after the order were not walked again: `order-changed-by-shop-hunt.md`, `offline-payment-hunt.md`.

## What was left?
- Contract and pre-information accepted by staff are kept as the buyer's acceptance with the clerk's IP and browser: issue #20751.
- A cart left by staff gets the abandoned-cart e-mail: the customer for a cart of a "log in as" session, the clerk for a test cart of their own. The ad conversion row of such an order takes the ids of the clerk's browser: issue #20752.
- An order typed without "Log in as User" is the clerk's own: with "Update my contact info" ticked it renames the clerk's contact.

## What is missing for telephone orders?
- No screen takes a delivery order for a contact: Create Order has no delivery, and a caller without an account can only be typed into a guest checkout, which asks for an e-mail address. No payment link exists for a placed order; a cart link or a quote is the nearest. Address, lines, ordered quantity, shipping and payment method of a placed order cannot be edited: it is cancelled and taken again. Nothing on the order says which clerk took it; the site log does.

Tests: `tests/checkout_staff_session_test.php`, `tests/session_install_test.php`.

Related: docs/memory/commerce/phone-customer-hunt.md, docs/memory/commerce/counter-sale-overview.md, docs/memory/commerce/sales-reps-hunt.md, docs/memory/core/login-as-sign-out.md
