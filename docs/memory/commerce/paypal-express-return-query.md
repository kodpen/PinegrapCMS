---
name: paypal-express-return-query
description: The classic PayPal Express Checkout return in submit_order.php: the token the session kept for the order, an amount due today, how token and PayerID are read (#5270, #19518)
module: payments
---

## How does the PayPal Express return read its query string?
- `submit_order.php`, `mode=paypal_express_checkout_return`, before `DoExpressCheckoutPayment`: `token` and `PayerID` are read as one string each; an array or a missing value is `''`, like `page_id` at the top of `submit_order()`.
- What PayPal refuses shows on the checkout page through the usual `paypal_express_checkout` error.

## What was the symptom before #5270?
- Both went straight into `urlencode()`: `token[]=` threw a TypeError on PHP 8 (a blank error page), a missing one passed `null` (deprecated from PHP 8.1).
- Test: `tests/submit_order_paypal_return_test.php`.

## When is a PayPal Express return taken?
- A return from a payment page belongs to a payment this visit started for this order (`payment-return-belongs-to-order.md`). `pg_payment_return_gate()` asks `pg_payment_express_return_started()`; any other return goes back to the checkout page.
- `SetExpressCheckout` answered with a TOKEN: `$_SESSION['ecommerce']['paypal_express']` keeps `order_id` and the order's last five tokens (`pg_payment_express_kept()`), of which only the one the order holds now is charged (`paypal-express-current-token.md`). Another order starts its own list.
- An empty or missing token is not taken and PayPal is not asked.

## What when nothing is due today?
- PayPal is only asked about an amount due today, so no return is waited for and the visitor goes back to the checkout page.
- Asked twice: before anything is written, from the order's lines and shipping (`pg_payment_express_order_due()`), and in `submit_order()` once the total with its discounts and gift cards is known.

## Which cart does it pay?
- What is paid is the cart the payment was started for: `pg_payment_express_refusal()` asks `pg_payment_checkout_methods()`, which decides it for the checkout page too, and compares the total kept with the token (`paypal_express_totals`). Otherwise nothing is charged and the visitor is told.

## A visitor who was at PayPal while the shop updated to 2026.11.0?
- The session holds no `paypal_express` key at all. The return goes on only with an amount due and a token: PayPal is asked about that token. Once the key is there, for whichever order, only a kept token counts.

## Tested?
- `tests/paypal_express_return_started_test.php`; a sandbox with a local stand-in for the NVP address, both screens: the return once and twice, a changed cart.

Related: docs/memory/commerce/payment-driver-paypal.md, docs/memory/commerce/payment-return-belongs-to-order.md
