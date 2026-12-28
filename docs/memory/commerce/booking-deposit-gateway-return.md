---
name: booking-deposit-gateway-return
description: Which ways to pay a deposit and a form's fee offer, and a gateway's return: the session cookie as SameSite=None before authorize(), the return sent twice (#12588, #22186)
module: booking_deposit_pay
---

## Which ways to pay do a deposit and a form's fee offer?
- `pg_form_payment_methods()` decides for both: the hosted card, the redirect methods, offline payment.
- A way the checkout offers and this step does not is named with its reason in `pg_form_payment_left_out()`; a test fails for one named nowhere. Why the list is this step's own and what iyzico asks first: [[payment-step-payer-fields]].
- Pay with iyzico was missing until PR #22186 (issue #22181): the list came from `pg_payment_checkout_driver_methods()`, which leaves out the built-in methods.

## What did the visitor see?
- A booking deposit paid with Pay With iyzico (or any driver whose service posts the visitor back, as a 3-D Secure page does) ended on "The payment could not be found.", and the visitor's session (sign-in, cart) was replaced by a new one.
- The service's return to `booking_slots.php?mode=<return mode>` is a cross-site POST. The Lax session cookie does not follow it, so `pg_booking_pay_return()` found no `software.booking_pay` and PHP started a new session whose cookie replaced the visitor's.

## What does the charge do now?
- `pg_booking_pay_charge()` calls `pg_session_cookie_allow_cross_site()` before `authorize()` when `pg_payment_return_mode($key) !== ''`, as the checkout (`order_preview.php`, `express_order.php`) and the designed form's fee (`pg_form_payment_charge()`) do.
- It runs after the payment post's token check in `booking_slots.php` and after the hold is kept; a driver with no return mode (card token, offline) leaves the cookie Lax.
- On plain http the cookie stays Lax (SameSite=None needs Secure), so such a return still loses the session there.

## How does the visitor come back from PayTR?
- PayTR's own message completes the order, so its driver has no `complete()` and no return mode. The charges give it `?mode=payment_back` (`pg_form_payment_back_mode()`) on the same two doors, `booking_slots.php` and `custom_form.php`; the checkout does not know that mode.
- The return asks no driver. Order completed by the message → the booking's end or the form's confirmation. Still incomplete → the payment again with "If you have just paid…"; Pay pressed then asks PayTR first (`pg_form_payment_earlier()`), so nothing is charged twice.
- Before, a deposit had no way back ("This payment method is not available.") and a paid form led to the shop's order page.
- A plain GET, which a Lax cookie follows.

## What if the return comes twice, or with nothing open? (PR #22186)
- `pg_booking_pay_paid()` keeps the paid booking in session `software.booking_pay_back` with the return mode it was paid under. A second return in that mode (`pg_booking_pay_back()`) goes back to the widget's page, which says the end again without the manage link.
- Anything else gets the site's error page, "The payment could not be found.", with nothing about an order.

## What does the widget say over an open payment?
- The day and hour held (`when` of the `open` answer) in the booking summary.

## Why is the None cookie safe on booking_slots.php?
- Its JSON actions refuse a browser's cross-site request (`pg_request_cross_site()`, [[cross-site-json-requests]]); the deposit form post keeps its form token and the return only reads the session's own driver and mode.

## Tested?
- `tests/booking_deposit_pay_test.php`, `test_booking_deposit_pay_wiring()`: the call sits in `pg_booking_pay_charge()` before `pg_payment_call($key, 'authorize'`, guarded by the return mode; `test_booking_deposit_pay_return_sent_twice()`.
- Sandbox over https with a stand-in for iyzico on another host: refused, tried again, paid, returned twice. A sandbox on plain http loses the session at the return: put https before it.

Related: docs/memory/commerce/booking-deposit-payment.md, docs/memory/core/cross-site-json-requests.md
