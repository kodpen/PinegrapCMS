---
name: payment-return-belongs-to-order
description: A return from a payment page belongs to a payment this visit started for this order: pg_payment_return_gate(), what counts as started, where any other request goes
module: payments
---

## When is a request taken as a return from a payment page?
- A return from a payment page belongs to a payment this visit started for this order. `pg_payment_return_started()` answers it, `pg_payment_return_gate()` sends any other request back to the checkout page ("The payment could not be verified. Please try again.") with one Site Log line, and writes nothing else.

## What counts as started?
- The mode's own driver keeps a state in the session (`ecommerce.payment_state.<key>`) whose `order_id` is the session's order. `pg_payment_return_state()` adds `order_id` to a redirect's state when the driver names none, so an add-on driver needs nothing for it.
- Pay With Iyzico: the session keys of releases before 2026.11.0 count too.
- iyzico's 3-D Secure: the `iyzipay_3ds_state` row of the posted `conversationId` belongs to the session's order; the session state is not asked, so the second of two bank pages opened for one order still returns after the first ended the wait.
- The service, the amount and whether it was paid stay the driver's `complete()` to check. The driver is the one the mode names, whatever gateway the store has now (`payment-provider-of-order.md`).

## Where is it asked?
- `pg_payment_return_receipt()`, which `express_order.php` and `order_preview.php` call before they open an order, and the top of `submit_order()`. A new screen that finishes an order's return calls the gate before it reads or writes the order.
- With the shop off and no order in the session `pg_shop_off_refuse_return()` refuses instead.
- A form's fee and a booking's deposit ask in their own way: the pending payment's driver, order and mode (`pg_form_payment_return()`, `pg_booking_pay_return()`).
- PayPal Express Checkout is no driver: the gate asks `pg_payment_express_return_started()`, by the token kept for the order (`paypal-express-return-query.md`).

## What happens to the same return sent once more?
- The session holds no order and the one it completed last is `complete` or `exported`: the receipt is shown again. Before, the visitor who had paid read that the billing info was incomplete.

## Tested?
- `tests/payment_return_started_test.php`; a sandbox with a local stand-in for Stripe, both screens.

Related: commerce/payment-drivers.md, commerce/payment-return-after-message.md, commerce/payment-iyzico-threeds-return.md
