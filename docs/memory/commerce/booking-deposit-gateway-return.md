---
name: booking-deposit-gateway-return
description: A booking deposit paid with a gateway that posts the visitor back keeps the session: the cookie is re-issued as SameSite=None before authorize() (issue #12570, PR #12588)
module: booking_deposit_pay
---

## Which ways to pay do a deposit and a form's fee offer?
- `pg_form_payment_methods()` decides for both: the hosted card, the redirect methods, offline payment.
- Pay with iyzico was missing from it (issue #22181): the list came from `pg_payment_checkout_driver_methods()`, which leaves the built-in methods to the classic checkout pages that draw them themselves. A store with iyzico alone got no deposit and no form fee.

## What did the visitor see?
- A booking deposit paid with Pay With iyzico (or any driver whose service posts the visitor back, as a 3-D Secure page does) ended on "The payment could not be found.", and the visitor's session (sign-in, cart) was replaced by a new one.
- The service's return to `booking_slots.php?mode=<return mode>` is a cross-site POST. The Lax session cookie does not follow it, so `pg_booking_pay_return()` found no `software.booking_pay` and PHP started a new session whose cookie replaced the visitor's.

## What does the charge do now?
- `pg_booking_pay_charge()` calls `pg_session_cookie_allow_cross_site()` before `authorize()` when `pg_payment_return_mode($key) !== ''`, as the checkout (`order_preview.php`, `express_order.php`) and the designed form's fee (`pg_form_payment_charge()`) do.
- It runs after the payment post's token check in `booking_slots.php` and after the hold is kept; a driver with no return mode (card token, offline) leaves the cookie Lax.
- On plain http the cookie stays Lax (SameSite=None needs Secure), so such a return still loses the session there.

## Why is the None cookie safe on booking_slots.php?
- Its JSON actions refuse a browser's cross-site request (`pg_request_cross_site()`, [[cross-site-json-requests]]); the deposit form post keeps its form token and the return only reads the session's own driver and mode.

## Tested?
- `tests/booking_deposit_pay_test.php`, `test_booking_deposit_pay_wiring()`: the call sits in `pg_booking_pay_charge()` before `pg_payment_call($key, 'authorize'`, guarded by the return mode. No gateway or browser run.

Related: docs/memory/commerce/booking-deposit-payment.md, docs/memory/core/cross-site-json-requests.md
