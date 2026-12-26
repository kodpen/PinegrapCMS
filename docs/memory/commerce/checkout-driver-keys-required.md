---
name: checkout-driver-keys-required
description: The checkout offers a payment method that pays through a service (PayPal Express Checkout, Pay with iyzico, PayTR, PayPal Checkout) only switched on with its keys stored (#13893, #21181)
module: payments
---

## When does the checkout offer a payment method?
- PayPal Express Checkout and Pay with iyzico: switched on with every key stored, `pg_payment_builtin_offered($method)`. `pg_payment_builtin_switches()` answers with it, so the express order widget, the submit, the product page's payment table and the automatic receipts agree; `get_order_preview.php` and `get_express_order.php` ask it too.
- Their keys: `pg_payment_builtin_key_constants()`. PayPal Express: API username, password, signature. Pay with iyzico: iyzico's API key and secret key. One set each: Mode changes only the address asked. A sealed secret the site's key cannot open reads as missing.
- The card and Offline Payment go by their switch alone: iyzico as the card gateway is not judged here.
- A redirect driver: switched on with every required key stored: `pg_payment_driver_offered($fields, $settings)` (pure), listed by `pg_payment_checkout_driver_keys()` (method => key).
- `pg_payment_checkout_methods()`, `pg_payment_checkout_driver_methods()` and submit_order.php's "nothing to prepare" switch read those, so every checkout screen agrees.

## Why?
- Disconnect on a page of Connections empties the keys and keeps the switch. Symptom before (#13893 drivers, #21181 the two built-in ones): the checkout went on offering the method and the payment failed at the provider.

## What about a visitor already on the way back?
- Judged by the switch alone (`'returned' => true` of `pg_payment_checkout_methods()`, asked by `pg_payment_express_refusal()`); an iyzico return never asks the list.

## What does the customer read when nothing is left?
- What a shop without a method says: "there is not an available payment method" on the classic pages, "No payment methods are configured." in the Express Order widget. The purchase button goes; with gift cards on the gift card box stays (`pay-with-iyzico-pages.md`).
- Pay with iyzico alone opens the payment part of both pages, beside a PayPal without keys too. A page's own layout file that does not draw it opens for it only beside a PayPal switched on, as before: `pg_checkout_preview_redirect_open()`.

## What does Site Settings › Ecommerce say?
- The closed row: "Connect PayPal Express Checkout in Connections", amber (`ui/settings-ecommerce-row-lines.md`).
- Under the switch of each of the two: its connection, and while it is on without keys, that the checkout does not offer it and why (`pg_payment_method_connection_line()`).

## What still reads the switch alone?
- `pg_payment_driver_methods(true)`: Launch journey's facts of the redirect drivers. Lists of stored values (order filter, report, legal documents) use `pg_payment_driver_methods()` with every driver.

Tests: `tests/payment_methods_test.php`, `tests/payment_builtin_keys_test.php`.

Related: docs/memory/commerce/payment-method-lists.md
