---
name: staff-filled-cart
description: A cart or order staff take in a "Log in as User" session (#20752): the customer gets no abandoned-order e-mail for it, and its ad conversion row goes without the person
module: cart_recovery, ad_conversions
---

## Is the customer reminded of a cart staff filled?
- No. `pg_cart_staff_unreminded()` (`includes/fn/cart_recovery.php`) cancels the reminder when staff who act as the customer (`pg_consent_staff_session()`: "Log in as User" or a ghost session) start or change a cart. Before, the customer got the e-mail for a cart they never filled.
- Architect (2026-12-25): no column; the cancel is a row the job already reads. A cart the customer goes on with later stays unreminded; a new cart of theirs is reminded as any other. Staff who shop for themselves are customers and are reminded.

## Which row says so?
- An `email_campaigns` row of the order: `action = 'order_abandoned'`, `status = 'cancelled'`. The pass of `job.php` skips every order that has a campaign (`platform/job-abandoned-orders-lock.md`), and its week rule for the contact leaves cancelled ones out, so no other cart is held back (confirmed 1, 2026-12-25).
- A reminder that waits (ready, paused) is cancelled. An order without a campaign gets one that is born cancelled: `email_campaign_profile_id` 0, so no profile counts it as made; the subject and sender of the shop's profile; the contact as its recipient; no text, and a plain text without a body cannot be saved as Scheduled.
- A shop with no Order Abandoned profile gets the row only while an active flow starts on "A cart is left", without a sender; a flow reads it too ([[workspace-flows-cart-credit-starts]]). With neither, a first one made within the week after would still remind such a cart.
- Deleting the row in Communication › Sends brings the reminder back within the cart's week, as for any cancelled one.

## Who calls it?
- `initialize_order()`, through which every script that fills or changes a cart goes, and `order_history_reorder.php`, which writes its own order. The designed cart and express order pages call `initialize_order(true)`: showing a cart (the customer's own, opened by its `?r=` link) cancels nothing. The counter's sale is left out.
- A cart quote staff sent stays reminded: the customer opens it in their own visit. One staff put into the cart themselves in such a session is a cart staff filled.
- An ordinary customer's request asks the database nothing more; a staff session's first change three statements.

## What else reads the row?
- Communication › Sends, Edit Campaign, the dashboard's campaigns and `GET /campaigns` show it as Cancelled with the contact's address. "Left a cart", Recovered carts and its weak spots read carts and touches, not campaigns: the cart is still a left cart.

## What do the ad services get of such an order?
- The purchase row without the person (`person` 0, no `ids`): no click id, IP address, browser name, hashed e-mail or phone. A person goes to an ad service only on their own yes, and the cookie answer at hand is the staff member's: it counts for nobody. GA4 and TikTok get the purchase only where the shop sends purchases without the person, Meta never.
- `pg_ad_conversion_payment_step()` writes it so, as a payment completed by the service's message has no session to tell.
- A row the customer's own visit wrote for the order on their own yes stays as it was, with no second row beside it; a refusal in the staff browser takes nothing off it (`pg_ad_conversion_consent_changed()`).
- The other events (add to cart, begin checkout, Lead, registration) go on the consent of the browser alone: a staff session writes none.

Test: `tests/staff_filled_cart_test.php`. Related: docs/memory/commerce/phone-order-hunt.md, docs/memory/api/ad-conversions-queue.md, docs/memory/commerce/cart-comes-back.md
