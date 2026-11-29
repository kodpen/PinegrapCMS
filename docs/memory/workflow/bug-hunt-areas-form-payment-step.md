---
name: bug-hunt-areas-form-payment-step
description: The bug hunt in a designed form's payment step (area 2 of bug-hunt-areas-15, 2026-11-29): the gateway's cross-site return, a form sent twice, what was read clean, what is left
module: form_payment_step
---

## Which area was it?
- `includes/fn/form_payment_step.php` with its callers in `custom_form.php`: a designed form with a fee, its amount, the return from the gateway, a form sent twice, a refused payment (`designer/custom-form-payment-step.md`).

## What was fixed?
- A gateway that posts the visitor back (Pay With iyzico, a 3-D Secure page) sent a cross-site POST that the Lax session cookie did not follow: the return said "The payment could not be found." and the new session's cookie replaced the visitor's. `pg_form_payment_charge()` now calls `pg_session_cookie_allow_cross_site()` before `authorize()` when the driver has a return mode, as the checkout does (`core/cross-site-json-requests.md`).
- On plain http the cookie stays Lax and such a return still loses the session.
- The same drawn form sent twice (a double click, a click after the card's token was made, the page reloaded on its answer) saved a second record with its own order and charged it.
- Now `pg_form_payment_start()` keeps the posted `pg_form_issued` with the reference and the form's address in `$_SESSION['software']['form_payment_sent'][<page id>]`; `pg_form_payment_check()` sends a submission posting the same stamp (`pg_form_payment_resent()`) to the payment alone while it is open, else to the form's confirmation, before anything is stored.
- PHP's session lock runs the two requests one after the other. "Start a new submission" forgets the stamp.

## What was read and found clean?
- Amount: the field's figure is `round()`ed to minor units, bounds refuse, never move; the order's subtotal and total are the fee and the line's price is the same figure, so the completion's line check (`pg_order_lines_charged()`) matches.
- Offline: completed with `paid_at` 0 (no payment id), the record stays unpaid until staff record the payment.
- The return: only the session's own driver and mode; an order already completed by the service's message goes to the confirmation; `complete()` gets `$_POST` and the kept state, as in the checkout.
- A refusal keeps the order and shows the reason once; a retry charges the same order; a choice not offered is refused again on the server.

## What is left?
- The booking deposit (`includes/fn/booking_deposit_pay.php`) sends the visitor to the same gateways without `pg_session_cookie_allow_cross_site()`: a `bug` issue, outside this area.
- After a refused 3-D Secure return the order keeps the payment id the redirect wrote, so the payment alone also shows "If you have just paid…". Clearing the id could lose a late success the service's message would still complete, so it stays.
